<?php

namespace App\Services;

use App\Models\Championship;
use App\Models\ComponentInstallation;
use App\Models\Driver;
use App\Models\SeasonContract;
use App\Models\Vehicle;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class DriverCockpitService
{
    public function __construct(private readonly ConfigurationPhysicalStateService $physicalState) {}

    /** @return array<string, mixed> */
    public function page(Workspace $workspace, string $search, ?int $driverId, ?int $contractId): array
    {
        $driver = $driverId === null ? null : Driver::withTrashed()
            ->where('workspace_id', $workspace->id)->findOrFail($driverId);
        if ($driver !== null) {
            Gate::authorize('view', $driver);
        }
        abort_if($contractId !== null && $driver === null, 404);

        $pattern = '%'.strtr(Str::lower($search), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
        $drivers = $driver === null ? Driver::withTrashed()->where('workspace_id', $workspace->id)
            ->when($search !== '', fn ($query) => $query->where(fn ($matches) => $matches
                ->whereRaw("LOWER(display_name) LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereRaw("LOWER(racing_number) LIKE ? ESCAPE '!'", [$pattern])))
            ->orderByRaw('CASE WHEN deleted_at IS NULL THEN 0 ELSE 1 END')
            ->orderBy('display_name')->orderBy('id')->paginate(12)->withQueryString() : null;

        $today = now('Europe/Rome')->toDateString();
        $contracts = null;
        $contract = null;
        $vehicle = null;
        $installations = null;
        $configuration = null;
        $partsHaveIssues = false;
        $participations = collect();
        $vehicles = collect();
        $championships = collect();
        $occupied = [];
        $canCreateContract = false;
        $next = 'select_driver';
        $period = null;

        if ($driver !== null) {
            $query = $this->contracts($workspace, $driver);
            $contracts = (clone $query)->orderByDesc('starts_on')->orderByDesc('id')
                ->paginate(6, ['*'], 'contracts_page')->withQueryString();
            $contract = $contractId !== null
                ? (clone $query)->findOrFail($contractId)
                : ((clone $query)->whereIn('status', ['active', 'suspended'])
                    ->whereDate('starts_on', '<=', $today)->whereDate('ends_on', '>=', $today)
                    ->orderByDesc('starts_on')->orderByDesc('id')->first()
                    ?? (clone $query)->orderByDesc('starts_on')->orderByDesc('id')->first());

            $canCreateContract = ! $driver->trashed() && $driver->status === 'active' && Gate::allows('create', SeasonContract::class);
            if ($canCreateContract) {
                $vehicles = Vehicle::query()->where('workspace_id', $workspace->id)
                    ->where('category', 'kart')->where('status', 'active')->orderBy('name')->orderBy('id')->get();
                $championships = Championship::query()->where('workspace_id', $workspace->id)->orderByDesc('season')->orderBy('name')->get();
                $occupied = SeasonContract::query()->where('workspace_id', $workspace->id)
                    ->whereIn('status', ['active', 'suspended'])->whereDate('starts_on', '<=', $today)
                    ->whereDate('ends_on', '>=', $today)->pluck('vehicle_id')->all();
            }

            $next = $driver->trashed() || $driver->status !== 'active' ? 'inactive_driver' : 'new_contract';
            if ($contract !== null) {
                Gate::authorize('view', $contract);
                $period = Carbon::parse($contract->ends_on)->toDateString() < $today ? 'expired'
                    : (Carbon::parse($contract->starts_on)->toDateString() > $today ? 'upcoming' : 'current');
                $vehicle = $contract->vehicle;
                $participations = $contract->participations()->where('workspace_id', $workspace->id)
                    ->with(['raceEvent', 'vehicle'])->orderByDesc('id')->limit(5)->get();

                if ($vehicle !== null) {
                    Gate::authorize('view', $vehicle);
                    $installed = ComponentInstallation::query()->where('workspace_id', $workspace->id)
                        ->where('vehicle_id', $vehicle->id)->whereNull('removed_at');
                    $partsHaveIssues = (clone $installed)->whereDoesntHave('component', fn ($query) => $query
                        ->whereNull('components.deleted_at')->where('status', 'active'))->exists();
                    $installations = $installed->with('component.type')->orderByDesc('installed_at')->orderByDesc('id')
                        ->paginate(10, ['*'], 'parts_page')->withQueryString();

                    if (! $vehicle->trashed() && $vehicle->status === 'active') {
                        $configuration = $this->physicalState->alignedVersions($workspace, [$vehicle->id])->first();
                    }
                }

                if ($next !== 'inactive_driver') {
                    $next = match (true) {
                        $contract->status !== 'active' || $period !== 'current' || (int) $contract->getAttribute('consumed') >= $contract->initial_races + (int) $contract->getAttribute('extra_races') => 'review_contract',
                        $vehicle === null || $vehicle->trashed() || $vehicle->status !== 'active' || $vehicle->category !== 'kart' => 'review_kart',
                        $installations->total() === 0 || $partsHaveIssues => 'review_parts',
                        $configuration === null => 'review_configuration',
                        default => 'linked',
                    };
                }
            }
        }

        return compact('search', 'drivers', 'driver', 'contracts', 'contract', 'vehicle', 'installations', 'configuration',
            'participations', 'vehicles', 'championships', 'occupied', 'canCreateContract', 'next', 'period', 'partsHaveIssues');
    }

    /** @return Builder<SeasonContract> */
    private function contracts(Workspace $workspace, Driver $driver): Builder
    {
        return SeasonContract::query()->where('workspace_id', $workspace->id)->where('driver_id', $driver->id)
            ->with(['vehicle', 'championship'])
            ->withCount(['participations as consumed' => fn ($query) => $query->where('status', 'confirmed')])
            ->withSum('extensions as extra_races', 'added_races');
    }
}
