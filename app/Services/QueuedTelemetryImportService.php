<?php

namespace App\Services;

use App\Jobs\ProcessTelemetryImport;
use App\Models\Driver;
use App\Models\Session;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class QueuedTelemetryImportService
{
    public function enqueue(UploadedFile $file, Session $session, ?Driver $driver, User $user, string $vendor): void
    {
        if ((int) config('queue.connections.database.retry_after') <= 60) {
            throw new RuntimeException('The telemetry queue retry interval must exceed 60 seconds.');
        }

        $id = (string) Str::uuid();
        $workspaceId = (int) $session->workspace_id;
        $path = ProcessTelemetryImport::sourcePath($workspaceId, $id);

        if ($file->storeAs(dirname($path), basename($path), 'local') === false) {
            throw new RuntimeException('Unable to stage the telemetry source file.');
        }

        try {
            DB::table('telemetry_import_requests')->insert([
                'id' => $id,
                'workspace_id' => $workspaceId,
                'session_id' => $session->getKey(),
                'driver_id' => $driver?->getKey(),
                'user_id' => $user->getKey(),
                'source_vendor' => $vendor,
                'original_filename' => $file->getClientOriginalName(),
                'status' => 'queued',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            app(AuditTrailService::class)->custom(
                $workspaceId,
                'telemetry_import_queued',
                subjectLabel: $file->getClientOriginalName(),
                after: ['request_id' => $id, 'session_id' => $session->getKey()],
            );
            ProcessTelemetryImport::dispatch($workspaceId, $id);
        } catch (Throwable $exception) {
            DB::table('telemetry_import_requests')->where('id', $id)->where('workspace_id', $workspaceId)->delete();
            Storage::disk('local')->delete($path);
            report($exception);

            throw new RuntimeException('Unable to queue the telemetry import.');
        }
    }
}
