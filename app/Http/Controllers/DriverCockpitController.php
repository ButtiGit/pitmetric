<?php

namespace App\Http\Controllers;

use App\Models\Driver;
use App\Models\SeasonContract;
use App\Models\User;
use App\Services\DriverCockpitService;
use App\Services\WorkspaceContext;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class DriverCockpitController extends Controller
{
    public function __invoke(Request $request, WorkspaceContext $context, DriverCockpitService $cockpit): Response
    {
        Gate::authorize('viewAny', Driver::class);
        Gate::authorize('viewAny', SeasonContract::class);
        abort_unless($context->isEventsReady() && $context->isContractsReady() && $context->isChampionshipsReady(), 503, __('contracts.unavailable'));
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'driver_id' => ['nullable', 'integer', 'min:1'],
            'contract_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return response()->view('contracts.cockpit', $cockpit->page(
            $context->personal($user),
            trim((string) ($filters['q'] ?? '')),
            isset($filters['driver_id']) ? (int) $filters['driver_id'] : null,
            isset($filters['contract_id']) ? (int) $filters['contract_id'] : null,
        ))->header('Cache-Control', 'private, no-store');
    }
}
