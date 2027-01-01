<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\User;
use App\Services\WorkspaceContext;
use App\Services\WorkspaceListFilters;
use App\Services\WorkspaceListPreferences;
use App\Services\WorkspaceVehicleFilter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class WorkspaceListPreferenceController extends Controller
{
    public function store(Request $request, string $list, WorkspaceContext $context, WorkspaceListPreferences $preferences, WorkspaceVehicleFilter $vehicleFilter): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        abort_unless(in_array($list, WorkspaceListFilters::LISTS, true), 404);
        abort_unless($preferences->ready(), 503);
        abort_if($list === 'expenses.index' && ! $context->isCoreReady(), 503);
        $validated = $request->validate([
            'preset_name' => ['required', 'string', 'max:50'],
            'q' => ['nullable', 'string', 'max:120'],
            'filter' => ['nullable', 'string', 'max:120'],
            'sort' => ['nullable', 'string', 'max:30'],
            'vehicle_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $categories = $list === 'expenses.index'
            ? Expense::query()->distinct()->pluck('category')->map(fn ($category): string => (string) $category)->values()->all()
            : [];
        $filters = WorkspaceListFilters::forList(new Request($request->only(['q', 'filter', 'sort'])), $list, $categories);
        $parameters = $filters->queryParameters();

        if (in_array($list, WorkspaceListFilters::VEHICLE_LISTS, true)) {
            $vehicle = $vehicleFilter->resolve($request, $context->personal($user));
            if ($vehicle !== null) {
                $parameters['vehicle_id'] = (string) $vehicle->getKey();
            }
        }

        $preferences->save($user, $list, (string) $validated['preset_name'], $parameters);

        return redirect()->route($list, $parameters)->with('status', __('list-filters.presets.saved'))->with('list_preset_open', $list);
    }

    public function destroy(Request $request, string $list, string $preset, WorkspaceListPreferences $preferences): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        abort_unless(in_array($list, WorkspaceListFilters::LISTS, true), 404);
        $preferences->remove($user, $list, $preset);

        return redirect()->route($list)->with('status', __('list-filters.presets.removed'))->with('list_preset_open', $list);
    }
}
