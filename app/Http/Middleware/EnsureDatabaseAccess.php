<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\WorkspaceContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class EnsureDatabaseAccess
{
    public function __construct(private readonly WorkspaceContext $workspaceContext) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return redirect()->route('login');
        }

        $isEditor = Gate::forUser($user)->allows('manage-updates');

        if (! $isEditor && ! $user->hasDatabaseAccess()) {
            abort(403, 'Database access is not enabled for this account.');
        }

        if ($this->workspaceContext->isReady()) {
            abort_unless($this->workspaceContext->isMembershipReady(), 503, 'Team membership authorization is not available yet.');

            $hasMemberships = $user->workspaces()->exists();
            $hasActiveMembership = $this->workspaceContext->role($user) !== null;

            if ($hasMemberships && ! $hasActiveMembership) {
                abort(403, 'Your team membership is suspended.');
            }

            if (! $hasMemberships) {
                $this->workspaceContext->personal($user);
            }
        }

        return $next($request);
    }
}
