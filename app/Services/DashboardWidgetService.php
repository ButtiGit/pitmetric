<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Component;
use App\Models\Configuration;
use App\Models\Expense;
use App\Models\MaintenanceRecord;
use App\Models\RaceEvent;
use App\Models\Session;
use App\Models\TechnicalSetup;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;

final class DashboardWidgetService
{
    public function __construct(private readonly WorkspaceContext $workspaceContext) {}

    public function activeWorkspaceId(): int
    {
        $user = Auth::user();

        abort_unless($user instanceof User && $user->hasVerifiedEmail(), 403);
        abort_unless($user->hasDatabaseAccess() || Gate::forUser($user)->allows('manage-updates'), 403);
        abort_unless($this->workspaceContext->isCoreReady(), 503);

        $workspaceId = $this->workspaceContext->currentId($user);

        abort_unless($workspaceId !== null && $this->workspaceContext->role($user, $workspaceId) !== null, 403);

        return $workspaceId;
    }

    public function monthlyExpenseCents(int $workspaceId): int
    {
        $month = now();

        return (int) Expense::query()
            ->where('workspace_id', $workspaceId)
            ->whereBetween('occurred_at', [$month->startOfMonth(), $month->endOfMonth()])
            ->sum('amount_cents');
    }

    public function latestSession(int $workspaceId): ?Session
    {
        return Session::query()
            ->where('workspace_id', $workspaceId)
            ->with(['vehicle', 'configurationVersion.configuration', 'circuitLayout.circuit', 'raceEvent'])
            ->latest('started_at')
            ->latest('id')
            ->first();
    }

    /**
     * Only operational record changes are exposed, never security events or audit payloads.
     *
     * @return list<array{id: int, type: string, action: string, label: string, route: string, area: string, date: string, datetime: string}>|null
     */
    public function recentActivity(): ?array
    {
        $workspaceId = $this->activeWorkspaceId();

        if (! Schema::hasTable('audit_logs')) {
            return null;
        }

        $types = [
            Vehicle::class => ['vehicle', 'garage.index', 'garage'],
            Component::class => ['component', 'components.index', 'components'],
            Configuration::class => ['configuration', 'configurations.index', 'configurations'],
            Session::class => ['session', 'sessions.index', 'sessions'],
            MaintenanceRecord::class => ['maintenance', 'maintenance.index', 'maintenance'],
        ];

        if ($this->workspaceContext->isTechnicalSetupReady()) {
            $types[TechnicalSetup::class] = ['setup', 'setups.index', 'setups'];
        }

        if ($this->workspaceContext->isEventsReady()) {
            $types[RaceEvent::class] = ['event', 'events.index', 'events'];
        }

        $logs = AuditLog::query()
            ->where('workspace_id', $workspaceId)
            ->whereIn('subject_type', array_keys($types))
            ->whereIn('action', ['created', 'updated', 'archived', 'restored', 'deleted'])
            ->whereNotNull('subject_id')
            ->latest('created_at')
            ->latest('id')
            ->limit(6)
            ->get(['id', 'subject_type', 'subject_id', 'subject_label', 'action', 'created_at']);

        $activity = [];
        foreach ($logs as $log) {
            if ($log->subject_type === null || ! isset($types[$log->subject_type])) {
                continue;
            }

            [$type, $route, $area] = $types[$log->subject_type];
            // Session and maintenance audit labels can be free-text descriptions.
            // Keep those records identifiable without exposing their contents.
            $label = in_array($type, ['session', 'maintenance'], true)
                ? null
                : $log->subject_label;

            $activity[] = [
                'id' => (int) $log->id,
                'type' => $type,
                'action' => $log->action,
                'label' => filled($label) ? $label : '#'.$log->subject_id,
                'route' => $route,
                'area' => $area,
                'date' => $log->created_at->format('d/m/Y H:i'),
                'datetime' => $log->created_at->toIso8601String(),
            ];
        }

        return $activity;
    }
}
