<?php

namespace App\Http\Controllers;

use App\Models\Component;
use App\Models\Configuration;
use App\Models\MaintenanceRecord;
use App\Models\MaintenanceSchedule;
use App\Models\RaceEvent;
use App\Models\Session;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WorkspaceMembership;
use App\Services\CoreWorkflowService;
use App\Services\MaintenanceHealthService;
use App\Services\WorkspaceContext;
use App\Services\WorkspaceRoleGuide;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(
        Request $request,
        WorkspaceContext $workspaceContext,
        CoreWorkflowService $coreWorkflow,
        MaintenanceHealthService $healthService,
        WorkspaceRoleGuide $roleGuide,
    ): View {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401);
        }

        $databaseAccessEnabled = Gate::forUser($user)->allows('manage-updates') || $user->hasDatabaseAccess();
        $baseReady = $databaseAccessEnabled && $workspaceContext->isReady();
        $domainReady = $databaseAccessEnabled && $workspaceContext->isCoreReady();
        $eventsReady = $domainReady && $workspaceContext->isEventsReady();

        if ($baseReady) {
            $workspaceContext->personal($user);
        }

        $vehicleCount = $baseReady ? Vehicle::query()->where('status', 'active')->count() : 0;
        $componentCount = $domainReady ? Component::query()->where('status', 'active')->count() : 0;
        $configurationCount = $domainReady ? Configuration::query()->where('status', 'active')->count() : 0;
        $sessionCount = $domainReady ? Session::query()->count() : 0;
        $maintenanceCount = $domainReady ? MaintenanceRecord::query()->count() : 0;
        $eventCount = $eventsReady ? RaceEvent::query()->count() : 0;
        $workflowSnapshot = $domainReady ? $coreWorkflow->snapshot($eventsReady, $vehicleCount > 0, $eventCount > 0) : null;
        $onboardingTotal = $eventsReady ? 7 : 6;
        $onboardingCompleted = $workflowSnapshot === null ? 0 : count(array_filter(
            $workflowSnapshot['steps'],
            fn (array $step): bool => $step['complete'],
        ));
        $onboardingActive = $domainReady && $onboardingCompleted < $onboardingTotal;
        $role = $domainReady ? $workspaceContext->role($user) : null;
        $canWrite = in_array($role, WorkspaceMembership::WRITABLE_ROLES, true);
        $guidedPath = $role === null ? null : $roleGuide->forRole(
            $role,
            $workspaceContext->isTechnicalSetupReady(),
            $eventsReady,
            in_array($role, WorkspaceMembership::MANAGER_ROLES, true) && $workspaceContext->isTeamReady(),
        );
        $maintenanceSummary = [
            'ok' => 0,
            'due_soon' => 0,
            'overdue' => 0,
            'untracked' => 0,
            'attention' => 0,
        ];
        $focusEvent = null;

        if ($domainReady) {
            $schedules = MaintenanceSchedule::query()
                ->with('tracker')
                ->where('is_active', true)
                ->get();
            $maintenanceSummary = $healthService->snapshot($schedules)['summary'];
        }

        if ($eventsReady) {
            $focusEvent = RaceEvent::query()
                ->with(['circuitLayout.circuit'])
                ->withCount(['entries', 'sessions', 'tasks'])
                ->where(fn (Builder $query) => $query->where('status', 'active')
                    ->orWhere(fn (Builder $planned) => $planned->where('status', 'planned')
                        ->where('end_date', '>=', today()->toDateString())))
                ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', ['active'])
                ->orderBy('start_date')
                ->orderBy('id')
                ->first();
        }

        return view('dashboard', [
            'databaseAccessEnabled' => $databaseAccessEnabled,
            'domainReady' => $domainReady,
            'eventsReady' => $eventsReady,
            'vehicleCount' => $vehicleCount,
            'componentCount' => $componentCount,
            'configurationCount' => $configurationCount,
            'sessionCount' => $sessionCount,
            'maintenanceCount' => $maintenanceCount,
            'workflowSnapshot' => $workflowSnapshot,
            'onboardingTotal' => $onboardingTotal,
            'onboardingCompleted' => $onboardingCompleted,
            'onboardingActive' => $onboardingActive,
            'canWrite' => $canWrite,
            'guidedPath' => $guidedPath,
            'dashboardScope' => $role === null ? 'demo' : (string) $workspaceContext->currentId($user),
            'maintenanceSummary' => $maintenanceSummary,
            'focusEvent' => $focusEvent,
            'eventCount' => $eventCount,
        ]);
    }
}
