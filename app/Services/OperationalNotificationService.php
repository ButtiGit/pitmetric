<?php

namespace App\Services;

use App\Models\EventTask;
use App\Models\MaintenanceWorkOrder;
use App\Models\RaceEvent;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMembership;
use App\Notifications\OperationalAlertNotification;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class OperationalNotificationService
{
    private bool $ready = false;

    public function isReady(): bool
    {
        if ($this->ready) {
            return true;
        }

        return $this->ready = Schema::hasTable('workspaces')
            && Schema::hasTable('workspace_user')
            && Schema::hasColumns('workspace_user', ['role', 'status', 'joined_at'])
            && Schema::hasTable('notifications')
            && Schema::hasTable('maintenance_work_orders')
            && Schema::hasTable('event_tasks')
            && Schema::hasTable('events');
    }

    public function generate(Workspace $workspace): int
    {
        if (! $this->isReady()) {
            return 0;
        }

        // Serialize generation for this workspace, including manual command runs.
        // Notification delivery is database-only and commits together with this transaction.
        return DB::transaction(function () use ($workspace): int {
            $locked = Workspace::query()->whereKey($workspace->getKey())->lockForUpdate()->first();

            return $locked === null ? 0 : $this->generateForWorkspace($locked);
        }, 3);
    }

    private function generateForWorkspace(Workspace $workspace): int
    {
        $workspaceId = (int) $workspace->getKey();
        $members = $workspace->users()
            ->wherePivot('status', 'active')
            ->wherePivotIn('role', WorkspaceMembership::ROLES)
            ->get();

        if ($members->isEmpty()) {
            return 0;
        }

        $created = 0;

        $workOrders = MaintenanceWorkOrder::query()
            ->withoutGlobalScope('workspace')
            ->where('workspace_id', $workspaceId)
            ->whereIn('status', MaintenanceWorkOrder::OPEN_STATUSES)
            ->whereNotNull('due_at')
            ->where('due_at', '<=', now()->addHours(48))
            ->lazyById(100);

        foreach ($workOrders as $workOrder) {
            $recipients = $workOrder->assigned_to === null
                ? $members
                : $members->where('id', $workOrder->assigned_to)->values();

            if ($recipients->isEmpty()) {
                $recipients = $members;
            }

            $dueAt = Carbon::parse($workOrder->due_at);
            $isOverdue = $dueAt->isPast();
            $created += $this->notify(
                $recipients,
                [
                    'workspace_id' => $workspaceId,
                    'alert_key' => 'work-order:'.$workOrder->getKey().':'.$dueAt->toIso8601String(),
                    'category' => 'maintenance',
                    'severity' => $isOverdue ? 'critical' : 'warning',
                    'title' => $isOverdue ? 'Maintenance overdue' : 'Maintenance due soon',
                    'message' => $workOrder->title,
                    'route_name' => 'maintenance.index',
                    'route_params' => [],
                ],
            );
        }

        $eventTasks = EventTask::query()
            ->withoutGlobalScope('workspace')
            ->where('workspace_id', $workspaceId)
            ->with(['raceEvent' => fn ($query) => $query->withoutGlobalScope('workspace')->where('workspace_id', $workspaceId)])
            ->whereNotIn('status', ['done', 'completed', 'cancelled'])
            ->whereNotNull('due_at')
            ->where('due_at', '<=', now()->addHours(24))
            ->lazyById(100);

        foreach ($eventTasks as $task) {
            if ($task->raceEvent === null) {
                continue;
            }

            $dueAt = Carbon::parse($task->due_at);
            $isOverdue = $dueAt->isPast();
            $created += $this->notify(
                $members,
                [
                    'workspace_id' => $workspaceId,
                    'alert_key' => 'event-task:'.$task->getKey().':'.$dueAt->toIso8601String(),
                    'category' => 'event',
                    'severity' => $isOverdue ? 'critical' : 'warning',
                    'title' => $isOverdue ? 'Event task overdue' : 'Event task due soon',
                    'message' => ($task->raceEvent->name ? $task->raceEvent->name.' · ' : '').$task->title,
                    'route_name' => 'events.show',
                    'route_params' => ['raceEvent' => $task->event_id],
                ],
            );
        }

        $upcomingEvents = RaceEvent::query()
            ->withoutGlobalScope('workspace')
            ->where('workspace_id', $workspaceId)
            ->whereIn('status', ['planned', 'active'])
            ->where('start_date', '>=', today()->toDateString())
            ->where('start_date', '<', today()->addDays(4)->toDateString())
            ->lazyById(100);

        foreach ($upcomingEvents as $event) {
            $startDate = Carbon::parse($event->start_date);
            $created += $this->notify(
                $members,
                [
                    'workspace_id' => $workspaceId,
                    'alert_key' => 'event-start:'.$event->getKey().':'.$startDate->toDateString(),
                    'category' => 'event',
                    'severity' => 'info',
                    'title' => 'Race weekend approaching',
                    'message' => $event->name.' starts '.$startDate->format('d M Y'),
                    'route_name' => 'events.show',
                    'route_params' => ['raceEvent' => $event->getKey()],
                ],
            );
        }

        return $created;
    }

    /**
     * @param  Collection<int, User>  $recipients
     * @param  array<string, mixed>  $payload
     */
    private function notify(Collection $recipients, array $payload): int
    {
        // A single lookup for all recipients, including older and already-read alerts.
        $notifiedIds = DatabaseNotification::query()
            ->where('type', OperationalAlertNotification::class)
            ->where('notifiable_type', (new User)->getMorphClass())
            ->whereIn('notifiable_id', $recipients->pluck('id'))
            ->where('data->workspace_id', (int) $payload['workspace_id'])
            ->where('data->alert_key', (string) $payload['alert_key'])
            ->pluck('notifiable_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $created = 0;

        foreach ($recipients as $user) {
            if (in_array((int) $user->getKey(), $notifiedIds, true)) {
                continue;
            }

            $user->notify(new OperationalAlertNotification($payload));
            $created++;
        }

        return $created;
    }
}
