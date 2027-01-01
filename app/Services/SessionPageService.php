<?php

namespace App\Services;

use App\Models\CircuitLayout;
use App\Models\ConfigurationVersion;
use App\Models\MaintenanceSchedule;
use App\Models\Session;
use App\Models\TechnicalSetup;
use App\Models\Vehicle;
use App\Models\Workspace;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

class SessionPageService
{
    public function __construct(
        private readonly ConfigurationPhysicalStateService $physicalState,
        private readonly MaintenanceHealthService $healthService,
        private readonly WorkspaceVehicleFilter $vehicleFilter,
    ) {}

    /** @return array<string, mixed> */
    public function data(Request $request, Workspace $workspace): array
    {
        $relatedVehicle = $this->vehicleFilter->resolve($request, $workspace);
        $tyreReadingsReady = Schema::hasTable('session_tyre_readings');
        $weatherReady = Schema::hasColumn('track_sessions', 'weather_snapshot');
        $historicalWeatherReady = Schema::hasColumn('track_sessions', 'historical_weather_snapshot');
        $weatherObservationsReady = Schema::hasTable('session_weather_observations');
        $relations = [
            'vehicle',
            'configurationVersion.configuration',
            'circuitLayout.circuit',
            'usageValues.metric',
            'raceEvent.circuitLayout.circuit',
            'eventEntry.driver',
            'setupSnapshot.technicalSetup',
        ];

        if ($tyreReadingsReady) {
            $relations[] = 'tyreReadings';
        }

        $listFilters = new WorkspaceListFilters($request, ['practice', 'qualifying', 'heat', 'prefinal', 'final', 'race', 'test'], [
            'newest' => ['started_at' => 'desc', 'id' => 'desc'],
            'oldest' => ['started_at' => 'asc'],
            'laps_desc' => ['completed_laps' => 'desc', 'id' => 'desc'],
        ], 'newest');
        $sessionQuery = Session::query()
            ->when($relatedVehicle?->id, fn ($query, $id) => $query->where('vehicle_id', $id))
            ->when($request->integer('record') > 0, fn ($query) => $query->whereKey($request->integer('record')))
            ->with($relations);
        $sessions = $listFilters->apply($sessionQuery, ['notes', 'vehicle.name', 'circuitLayout.circuit.name', 'raceEvent.name'], 'session_type')
            ->paginate(25)
            ->withQueryString();

        $versions = $this->physicalState->alignedVersions($workspace, $relatedVehicle === null ? null : [$relatedVehicle->id]);

        $schedules = MaintenanceSchedule::query()
            ->with(['tracker.component', 'tracker.metric'])
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
        $health = $this->healthService->snapshot($schedules);
        $attentionSchedules = $schedules->filter(function (MaintenanceSchedule $schedule) use ($health): bool {
            $status = $health['states'][$schedule->getKey()]['status'] ?? 'untracked';

            return in_array($status, ['due_soon', 'overdue'], true);
        });

        $lastSession = $sessions->first();
        $weatherSession = $sessions->getCollection()->first(
            fn (Session $session): bool => (string) $session->getKey() === (string) $request->query('weather_session')
        ) ?? $lastSession;
        $weatherObservationHistory = $weatherObservationsReady && $weatherSession
            ? $weatherSession->weatherObservations()->with('creator')->limit(8)->get()
            : collect();
        $setups = TechnicalSetup::query()
            ->when($relatedVehicle?->id, fn ($query, $id) => $query->where('vehicle_id', $id))
            ->with('vehicle')
            ->whereHas('vehicle', fn ($query) => $query->whereNull('vehicles.deleted_at')->where('status', 'active'))
            ->where('status', 'active')
            ->orderBy('vehicle_id')
            ->orderBy('name')
            ->get();
        $layouts = CircuitLayout::query()
            ->whereHas('circuit', fn ($query) => $query->whereNull('circuits.deleted_at')->where('workspace_id', $workspace->getKey()))
            ->with('circuit')
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        // Read one finalized, chronological session per eligible vehicle, independently of the visible history.
        $vehicleIds = $versions->map(fn (ConfigurationVersion $version): int => (int) $version->configuration->vehicle_id)->unique()->values();
        $recentSessionIds = Vehicle::query()
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('id', $vehicleIds)
            ->selectSub(Session::query()
                ->select('track_sessions.id')
                ->whereColumn('track_sessions.vehicle_id', 'vehicles.id')
                ->where('track_sessions.workspace_id', $workspace->getKey())
                ->where('track_sessions.status', 'finalized')
                ->where('track_sessions.started_at', '<=', now())
                ->latest('track_sessions.started_at')
                ->latest('track_sessions.id')
                ->limit(1), 'previous_session_id');
        $recentSessions = Session::query()
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('id', $recentSessionIds)
            ->with('setupSnapshot:id,session_id,technical_setup_id')
            ->latest('started_at')
            ->latest('id')
            ->get(['id', 'workspace_id', 'vehicle_id', 'configuration_version_id', 'circuit_layout_id', 'session_type', 'started_at']);
        $previousValues = [];
        foreach ($recentSessions as $previous) {
            $setupId = $previous->setupSnapshot?->technical_setup_id;
            $layoutId = $previous->circuit_layout_id;
            $previousValues[$previous->vehicle_id] = [
                'label' => '#'.$previous->getKey().' · '.Carbon::parse($previous->started_at)->format('d/m/Y H:i'),
                'values' => [
                    'technical_setup_id' => $setups->contains(fn (TechnicalSetup $setup): bool => (int) $setup->getKey() === (int) $setupId && (int) $setup->vehicle_id === (int) $previous->vehicle_id) ? $setupId : null,
                    'circuit_layout_id' => $layouts->contains(fn (CircuitLayout $layout): bool => (int) $layout->getKey() === (int) $layoutId) ? $layoutId : null,
                    'session_type' => in_array($previous->session_type, ['practice', 'qualifying', 'heat', 'prefinal', 'final', 'race', 'test'], true) ? $previous->session_type : 'practice',
                ],
            ];
        }

        $latest = $recentSessions->first();
        $defaultVersion = $versions->firstWhere('id', $request->integer('configuration_version_id'))
            ?? $versions->firstWhere('id', $latest?->configuration_version_id)
            ?? $versions->first(fn (ConfigurationVersion $version): bool => (int) $version->configuration->vehicle_id === (int) $latest?->vehicle_id)
            ?? $versions->first();
        $previousDefaults = $defaultVersion ? ($previousValues[$defaultVersion->configuration->vehicle_id]['values'] ?? []) : [];

        return [
            'relatedVehicle' => $relatedVehicle,
            'listFilters' => $listFilters,
            'filterVehicles' => Vehicle::query()->orderBy('name')->get(['id', 'name']),
            'versions' => $versions,
            'setups' => $setups,
            'layouts' => $layouts,
            'previousValues' => $previousValues,
            'sessions' => $sessions,
            'tyreReadingsReady' => $tyreReadingsReady,
            'weatherReady' => $weatherReady,
            'historicalWeatherReady' => $historicalWeatherReady,
            'weatherSession' => $weatherSession,
            'weatherObservationsReady' => $weatherObservationsReady,
            'weatherObservationHistory' => $weatherObservationHistory,
            'defaults' => [
                'configuration_version_id' => $defaultVersion?->getKey(),
                'technical_setup_id' => $previousDefaults['technical_setup_id'] ?? null,
                'circuit_layout_id' => $previousDefaults['circuit_layout_id'] ?? null,
                'session_type' => $previousDefaults['session_type'] ?? 'practice',
                'started_at' => now()->format('Y-m-d\TH:i'),
            ],
            'maintenanceSummary' => $health['summary'],
            'maintenanceStates' => $health['states'],
            'attentionSchedules' => $attentionSchedules,
        ];
    }
}
