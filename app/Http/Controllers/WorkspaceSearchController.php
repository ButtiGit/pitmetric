<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\WorkspaceContext;
use App\Services\WorkspaceSearch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class WorkspaceSearchController extends Controller
{
    public function __invoke(Request $request, WorkspaceContext $context, WorkspaceSearch $search): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        abort_unless($context->isMembershipReady(), 503);
        Gate::authorize('team-view');
        $workspaceId = $context->currentId($user);
        abort_if($workspaceId === null, 403);

        $request->validate(['q' => ['required', 'string', 'min:2', 'max:100']]);
        $term = trim($request->string('q')->toString());

        return response()->json(['results' => mb_strlen($term) < 2 ? [] : $search->search($workspaceId, $term)])
            ->header('Cache-Control', 'no-store, private');
    }
}
