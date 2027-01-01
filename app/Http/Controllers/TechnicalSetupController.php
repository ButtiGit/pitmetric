<?php

namespace App\Http\Controllers;

use App\Models\TechnicalSetup;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\OperationCostService;
use App\Services\WorkspaceContext;
use App\Services\WorkspaceListFilters;
use App\Services\WorkspaceVehicleFilter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class TechnicalSetupController extends Controller
{
    public function index(Request $request, WorkspaceContext $workspaceContext, WorkspaceVehicleFilter $filter): View
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401);
        }

        if (! $this->hasDatabaseAccess($user)) {
            return view('demo.workspace', ['initialSection' => 'configurations']);
        }

        if (! $workspaceContext->isTechnicalSetupReady()) {
            return view('garage.unavailable');
        }

        $workspace = $workspaceContext->personal($user);
        $relatedVehicle = $filter->resolve($request, $workspace);

        $listFilters = new WorkspaceListFilters($request, ['active', 'inactive'], [
            'vehicle' => ['vehicle_id' => 'asc', 'name' => 'asc'],
            'name_asc' => ['name' => 'asc'],
            'name_desc' => ['name' => 'desc'],
            'newest' => ['id' => 'desc'],
            'oldest' => ['id' => 'asc'],
        ], 'vehicle');
        $setupQuery = TechnicalSetup::query()
            ->when($relatedVehicle?->id, fn ($query, $id) => $query->where('vehicle_id', $id))
            ->with('vehicle')
            ->withCount('snapshots');
        $setups = $listFilters->apply(clone $setupQuery, ['name', 'description', 'vehicle.name'], 'status')->get();

        return view('setups.index', [
            'relatedVehicle' => $relatedVehicle,
            'vehicles' => Vehicle::query()->where('status', 'active')->when($relatedVehicle?->id, fn ($query, $id) => $query->whereKey($id))->orderBy('name')->get(),
            'setups' => $setups,
            'comparisonProfiles' => $listFilters->isFiltered() ? $setupQuery->orderBy('vehicle_id')->orderBy('name')->get() : $setups,
            'filterVehicles' => Vehicle::query()->orderBy('name')->get(['id', 'name']),
            'listFilters' => $listFilters,
        ]);
    }

    public function store(
        Request $request,
        WorkspaceContext $workspaceContext,
        OperationCostService $costService,
    ): RedirectResponse {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401);
        }

        $workspace = $workspaceContext->personal($user);
        $validated = $request->validate($this->rules(includeVehicle: true));
        $vehicle = Vehicle::query()
            ->where('workspace_id', $workspace->getKey())
            ->findOrFail((int) $validated['vehicle_id']);

        DB::transaction(function () use ($vehicle, $validated, $user, $costService): void {
            $setup = TechnicalSetup::create([
                'vehicle_id' => $vehicle->getKey(),
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'values' => $this->valuesFrom($validated),
                'status' => 'active',
                'created_by' => $user->getKey(),
            ]);

            $costService->record(
                $user,
                isset($validated['operation_cost']) ? (float) $validated['operation_cost'] : null,
                'setup',
                __('Technical setup preparation').': '.$vehicle->name.' · '.$setup->name,
                'technical_setup',
                (int) $setup->getKey(),
                now(),
            );
        });

        return to_route('setups.index')->with('status', __('Technical setup created.'));
    }

    public function update(
        Request $request,
        TechnicalSetup $technicalSetup,
        OperationCostService $costService,
    ): RedirectResponse {
        Gate::authorize('update', $technicalSetup);

        $user = $request->user();

        if (! $user instanceof User) {
            abort(401);
        }

        $validated = $request->validate($this->rules(includeVehicle: false));
        DB::transaction(function () use ($technicalSetup, $validated, $user, $costService): void {
            $technicalSetup->update([
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'values' => $this->valuesFrom($validated),
            ]);

            $costService->record(
                $user,
                isset($validated['operation_cost']) ? (float) $validated['operation_cost'] : null,
                'setup',
                __('Technical setup adjustment').': '.$technicalSetup->vehicle->name.' · '.$technicalSetup->name,
                'technical_setup',
                (int) $technicalSetup->getKey(),
                now(),
                append: true,
            );
        });

        return to_route('setups.index')->with('status', __('Technical setup updated. Existing session snapshots were not changed.'));
    }

    public function duplicate(Request $request, TechnicalSetup $technicalSetup): RedirectResponse
    {
        Gate::authorize('update', $technicalSetup);
        Gate::authorize('create', TechnicalSetup::class);
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $validated = $request->validate(['name' => ['required', 'string', 'max:120']]);

        $copy = DB::transaction(function () use ($technicalSetup, $validated, $user): TechnicalSetup {
            $source = TechnicalSetup::query()->whereKey($technicalSetup->getKey())->where('status', 'active')->lockForUpdate()->firstOrFail();
            Vehicle::query()->whereKey($source->vehicle_id)
                ->where('workspace_id', $source->workspace_id)->where('status', 'active')->lockForUpdate()->firstOrFail();
            $sourceValues = $source->values;

            return TechnicalSetup::create([
                'vehicle_id' => $source->vehicle_id,
                'name' => $validated['name'],
                'description' => $source->description,
                'values' => Arr::only(is_array($sourceValues) ? $sourceValues : [], array_keys(TechnicalSetup::FIELD_DEFINITIONS)),
                'status' => 'active',
                'created_by' => $user->getKey(),
            ]);
        });

        return to_route('setups.index', ['vehicle_id' => $copy->vehicle_id])->with('status', __('record-duplicate.setup_created'));
    }

    public function destroy(TechnicalSetup $technicalSetup): RedirectResponse
    {
        Gate::authorize('delete', $technicalSetup);
        $technicalSetup->delete();

        return to_route('setups.index')->with('status', __('Technical setup archived. Existing session snapshots remain available.'));
    }

    /** @return array<string, array<int, string>> */
    private function rules(bool $includeVehicle): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'tyre_pressure_fl' => ['nullable', 'numeric', 'min:0', 'max:10'],
            'tyre_pressure_fr' => ['nullable', 'numeric', 'min:0', 'max:10'],
            'tyre_pressure_rl' => ['nullable', 'numeric', 'min:0', 'max:10'],
            'tyre_pressure_rr' => ['nullable', 'numeric', 'min:0', 'max:10'],
            'ride_height_front_mm' => ['nullable', 'numeric', 'min:0', 'max:500'],
            'ride_height_rear_mm' => ['nullable', 'numeric', 'min:0', 'max:500'],
            ...TechnicalSetup::kartGeometryRules(),
            'camber_rear_deg' => ['nullable', 'numeric', 'min:-15', 'max:15'],
            'toe_front_mm' => ['nullable', 'numeric', 'min:-20', 'max:20'],
            'toe_rear_mm' => ['nullable', 'numeric', 'min:-20', 'max:20'],
            'anti_roll_front' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'anti_roll_rear' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'brake_bias_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'differential_entry_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'differential_exit_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'aero_front' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'aero_rear' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'pinion_teeth' => ['nullable', 'required_with:crown_teeth', 'integer', 'min:1', 'max:200'],
            'crown_teeth' => ['nullable', 'required_with:pinion_teeth', 'integer', 'min:1', 'max:200'],
            'final_drive' => ['nullable', 'string', 'max:30'],
            'fuel_target_l' => ['nullable', 'numeric', 'min:0', 'max:500'],
            'operation_cost' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
        ];

        if ($includeVehicle) {
            $rules = ['vehicle_id' => ['required', 'integer'], ...$rules];
        }

        return $rules;
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, int|float|string>
     */
    private function valuesFrom(array $validated): array
    {
        $values = [];
        $geometryFields = array_keys(TechnicalSetup::kartGeometryRules());

        foreach (array_keys(TechnicalSetup::FIELD_DEFINITIONS) as $key) {
            if (in_array($key, $geometryFields, true) || ! array_key_exists($key, $validated) || $validated[$key] === null || $validated[$key] === '') {
                continue;
            }

            $values[$key] = $validated[$key];
        }

        if (isset($validated['pinion_teeth'], $validated['crown_teeth'])) {
            $pinionTeeth = (int) $validated['pinion_teeth'];
            $crownTeeth = (int) $validated['crown_teeth'];
            $values['final_drive'] = $pinionTeeth.'/'.$crownTeeth;
            $values['gear_ratio'] = round($crownTeeth / $pinionTeeth, 3);
        }

        return [...$values, ...TechnicalSetup::selectedKartGeometry($validated)];
    }

    private function hasDatabaseAccess(User $user): bool
    {
        return Gate::forUser($user)->allows('manage-updates') || $user->hasDatabaseAccess();
    }
}
