<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreVehicleRequest;
use App\Http\Requests\UpdateVehicleRequest;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\OperationCostService;
use App\Services\WorkspaceContext;
use App\Services\WorkspaceListFilters;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class VehicleController extends Controller
{
    public function index(Request $request, WorkspaceContext $workspaceContext): View
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401);
        }

        $hasDatabaseAccess = Gate::forUser($user)->allows('manage-updates') || $user->hasDatabaseAccess();

        if (! $hasDatabaseAccess) {
            return view('demo.workspace', ['initialSection' => 'garage']);
        }

        if (! $workspaceContext->isReady()) {
            return view('garage.unavailable');
        }

        $workspace = $workspaceContext->personal($user);

        Gate::authorize('viewAny', Vehicle::class);

        $listFilters = new WorkspaceListFilters($request, Vehicle::STATUSES, [
            'name_asc' => ['name' => 'asc'],
            'name_desc' => ['name' => 'desc'],
            'newest' => ['id' => 'desc'],
            'oldest' => ['id' => 'asc'],
        ], 'name_asc');
        $query = Vehicle::query()
            ->with([
                'componentInstallations' => fn ($query) => $query
                    ->whereNull('removed_at')
                    ->with('component.type')
                    ->orderBy('position_or_role')
                    ->orderByDesc('installed_at'),
            ]);
        $vehicles = $listFilters->apply($query, ['name', 'manufacturer', 'model', 'identifier'], 'status')->get();
        $totalVehicles = $listFilters->isFiltered() ? Vehicle::query()->count() : $vehicles->count();

        return view('garage.index', compact('workspace', 'vehicles', 'listFilters', 'totalVehicles'));
    }

    public function store(
        StoreVehicleRequest $request,
        WorkspaceContext $workspaceContext,
        OperationCostService $costService,
    ): RedirectResponse {
        if (! $workspaceContext->isReady()) {
            return to_route('garage.index')->with('error', __('garage.messages.unavailable'));
        }

        $user = $request->user();

        if (! $user instanceof User) {
            abort(401);
        }

        $workspaceContext->personal($user);
        $validated = $request->validated();
        $purchaseCost = isset($validated['purchase_cost']) ? (float) $validated['purchase_cost'] : null;
        unset($validated['purchase_cost']);

        DB::transaction(function () use ($validated, $costService, $user, $purchaseCost): void {
            $vehicle = Vehicle::create($validated);

            $costService->record(
                $user,
                $purchaseCost,
                'vehicle',
                __('Vehicle acquisition').': '.$vehicle->name,
                'vehicle',
                (int) $vehicle->getKey(),
                now(),
            );
        });

        return to_route('garage.index')->with('status', __('garage.messages.created'));
    }

    public function update(UpdateVehicleRequest $request, Vehicle $vehicle): RedirectResponse
    {
        $vehicle->update($request->validated());

        return to_route('garage.index')->with('status', __('garage.messages.updated'));
    }

    public function destroy(Vehicle $vehicle): RedirectResponse
    {
        Gate::authorize('delete', $vehicle);
        if ($vehicle->componentInstallations()->whereNull('removed_at')->exists()) {
            throw ValidationException::withMessages([
                'vehicle' => __('Remove the installed components before archiving this vehicle.'),
            ]);
        }

        $vehicle->delete();

        return to_route('garage.index')->with('status', __('garage.messages.deleted'));
    }
}
