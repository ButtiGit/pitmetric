<?php

namespace App\Console\Commands;

use App\Models\Workspace;
use App\Models\WorkspaceMembership;
use App\Services\OperationalNotificationService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

#[Signature('pitmetric:generate-operational-alerts')]
#[Description('Generate due operational alerts for active workspace members')]
final class GenerateOperationalAlertsCommand extends Command
{
    public function handle(OperationalNotificationService $notifications): int
    {
        if (! $notifications->isReady()) {
            $this->error('Operational alert tables are missing. Run the deployment migrations.');

            return self::FAILURE;
        }

        $created = 0;
        $processed = 0;
        $failed = 0;

        $workspaces = Workspace::query()
            ->whereHas('users', fn ($query) => $query
                ->where('workspace_user.status', 'active')
                ->whereIn('workspace_user.role', WorkspaceMembership::ROLES))
            ->lazyById(100);

        foreach ($workspaces as $workspace) {
            try {
                $created += $notifications->generate($workspace);
                $processed++;
            } catch (Throwable $exception) {
                $failed++;
                Log::warning('Operational alert generation failed for a workspace.', [
                    'workspace_id' => $workspace->id,
                    'exception_type' => $exception::class,
                ]);
            }
        }

        $this->info("Operational alerts created: {$created}; workspaces processed: {$processed}; failed: {$failed}.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
