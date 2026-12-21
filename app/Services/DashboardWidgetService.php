<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\Session;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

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
}
