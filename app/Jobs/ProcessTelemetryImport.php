<?php

namespace App\Jobs;

use App\Models\Driver;
use App\Models\Session;
use App\Models\TelemetryImport;
use App\Models\User;
use App\Models\WorkspaceMembership;
use App\Services\TelemetryImportService;
use App\Services\WorkspaceContext;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

final class ProcessTelemetryImport implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 60;

    public int $backoff = 15;

    public int $uniqueFor = 3600;

    public function __construct(public int $workspaceId, public string $requestId) {}

    public function uniqueId(): string
    {
        return $this->requestId;
    }

    public static function sourcePath(int $workspaceId, string $requestId): string
    {
        return 'telemetry/'.$workspaceId.'/queued-'.$requestId;
    }

    public function handle(TelemetryImportService $importService, WorkspaceContext $workspaceContext): void
    {
        $path = self::sourcePath($this->workspaceId, $this->requestId);
        $request = $this->requestQuery()->first();

        if ($request === null) {
            $this->removeUnclaimedSource($path);

            return;
        }

        if (in_array($request->status, ['completed', 'failed'], true)) {
            $this->removeUnclaimedSource($path);

            return;
        }

        // If a worker stopped after committing the import, recover the existing
        // result instead of parsing again or deleting its retained source.
        $existing = $this->importForPath($path);
        if ($existing instanceof TelemetryImport) {
            $this->complete($existing);

            return;
        }

        $user = User::query()->find($request->user_id);
        $session = Session::withoutGlobalScope('workspace')
            ->where('workspace_id', $this->workspaceId)
            ->find($request->session_id);
        $driver = $request->driver_id === null ? null : Driver::withoutGlobalScope('workspace')
            ->where('workspace_id', $this->workspaceId)
            ->find((int) $request->driver_id);

        if (! $user instanceof User
            || (! $user->hasDatabaseAccess() && Gate::forUser($user)->denies('manage-updates'))
            || ! in_array($workspaceContext->role($user, $this->workspaceId), WorkspaceMembership::WRITABLE_ROLES, true)
            || ! $session instanceof Session
            || ($request->driver_id !== null && ! $driver instanceof Driver)
            || ! Storage::disk('local')->exists($path)) {
            $this->markFailed($path);

            return;
        }

        $this->requestQuery()->update(['status' => 'processing', 'updated_at' => now()]);

        try {
            $file = new UploadedFile(
                Storage::disk('local')->path($path),
                (string) $request->original_filename,
                null,
                null,
                true,
            );
            $import = $importService->import($file, $session, $driver, $user, (string) $request->source_vendor, $path);
            $this->complete($import);
            $this->removeUnclaimedSource($path);
        } catch (RuntimeException $exception) {
            // Invalid or unsupported source files must be uploaded again, rather
            // than retried indefinitely. Never expose parser internals in the UI.
            report($exception);
            $this->markFailed($path);
        }
    }

    public function failed(?Throwable $exception): void
    {
        $path = self::sourcePath($this->workspaceId, $this->requestId);
        $existing = $this->importForPath($path);

        if ($existing instanceof TelemetryImport) {
            $this->complete($existing);

            return;
        }

        $this->markFailed($path);
    }

    private function requestQuery(): Builder
    {
        return DB::table('telemetry_import_requests')
            ->where('workspace_id', $this->workspaceId)
            ->where('id', $this->requestId);
    }

    private function importForPath(string $path): ?TelemetryImport
    {
        return TelemetryImport::withoutGlobalScope('workspace')
            ->where('workspace_id', $this->workspaceId)
            ->where('storage_path', $path)
            ->first();
    }

    private function complete(TelemetryImport $import): void
    {
        $this->requestQuery()->update([
            'status' => 'completed',
            'telemetry_import_id' => $import->getKey(),
            'updated_at' => now(),
        ]);
    }

    private function markFailed(string $path): void
    {
        $this->requestQuery()->where('status', '!=', 'completed')->update(['status' => 'failed', 'updated_at' => now()]);
        $this->removeUnclaimedSource($path);
    }

    private function removeUnclaimedSource(string $path): void
    {
        if ($this->importForPath($path) === null) {
            Storage::disk('local')->delete($path);
        }
    }
}
