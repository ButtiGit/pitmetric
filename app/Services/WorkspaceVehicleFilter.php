<?php

namespace App\Services;

use App\Models\Vehicle;
use App\Models\Workspace;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class WorkspaceVehicleFilter
{
    public function resolve(Request $request, Workspace $workspace): ?Vehicle
    {
        $validated = $request->validate(['vehicle_id' => ['nullable', 'integer', 'min:1']]);

        if (! isset($validated['vehicle_id'])) {
            return null;
        }

        $vehicle = Vehicle::query()->where('workspace_id', $workspace->getKey())->findOrFail((int) $validated['vehicle_id']);
        Gate::authorize('view', $vehicle);

        return $vehicle;
    }
}
