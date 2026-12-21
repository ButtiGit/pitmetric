<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\TeamInvitation;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMembership;
use App\Services\AuditTrailService;
use App\Services\WorkspaceContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class TeamController extends Controller
{
    public function __construct(private readonly AuditTrailService $auditTrail) {}

    public function index(Request $request, WorkspaceContext $workspaceContext): View
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401);
        }

        abort_unless($workspaceContext->isTeamReady(), 503, 'Team foundation database migration is not available yet.');

        $workspace = $workspaceContext->personal($user);
        Gate::authorize('team-view');

        $teams = $user->workspaces()
            ->wherePivot('status', 'active')
            ->orderBy('workspaces.name')
            ->get();

        $members = $workspace->users()
            ->orderBy('users.name')
            ->get();

        $canManage = Gate::allows('team-manage');
        $invitations = $canManage ? $workspace->invitations()
            ->where('status', 'pending')
            ->where('expires_at', '>', now())
            ->latest()
            ->get() : collect();

        $securityEvents = $canManage && Schema::hasTable('audit_logs') ? AuditLog::query()
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('action', ['team.invitation.created', 'team.invitation.accepted', 'team.invitation.revoked', 'team.membership.updated'])
            ->with('user:id,name')
            ->latest('id')
            ->limit(20)
            ->get(['id', 'user_id', 'action', 'subject_label', 'before_values', 'after_values', 'created_at']) : collect();

        return view('team.index', [
            'workspace' => $workspace,
            'teams' => $teams,
            'members' => $members,
            'invitations' => $invitations,
            'currentRole' => $workspaceContext->role($user),
            'canManage' => $canManage,
            'securityEvents' => $securityEvents,
            'isOwner' => Gate::allows('team-own'),
            'inviteLinks' => $invitations->mapWithKeys(fn (TeamInvitation $invitation): array => [
                $invitation->getKey() => URL::temporarySignedRoute(
                    'team.invitations.accept',
                    $invitation->expires_at,
                    ['teamInvitation' => $invitation],
                ),
            ]),
        ]);
    }

    public function store(Request $request, WorkspaceContext $workspaceContext): RedirectResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
        ]);

        $workspace = DB::transaction(function () use ($user, $validated, $workspaceContext): Workspace {
            $workspace = Workspace::create(['name' => trim($validated['name'])]);
            $user->workspaces()->attach($workspace, $workspaceContext->ownerPivot());

            return $workspace;
        });

        $workspaceContext->select($user, $workspace);

        return to_route('team.index')->with('status', __('Team created and selected.'));
    }

    public function update(Request $request, WorkspaceContext $workspaceContext): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $workspace = $workspaceContext->personal($user);
        Gate::authorize('team-manage');
        $workspace->update($request->validate(['name' => ['required', 'string', 'max:120']]));

        return to_route('team.index')->with('status', __('Team updated.'));
    }

    public function switch(Request $request, Workspace $workspace, WorkspaceContext $workspaceContext): RedirectResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401);
        }

        $workspaceContext->select($user, $workspace);

        return back()->with('status', __('Team switched.'));
    }

    public function invite(Request $request, WorkspaceContext $workspaceContext): RedirectResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401);
        }

        $workspace = $workspaceContext->personal($user);
        Gate::authorize('team-manage');

        $validated = $request->validate([
            'email' => ['required', 'email:rfc', 'max:255'],
            'role' => ['required', Rule::in(WorkspaceMembership::INVITABLE_ROLES)],
        ]);

        $email = strtolower(trim($validated['email']));

        $invitation = DB::transaction(function () use ($workspace, $workspaceContext, $user, $email, $validated): TeamInvitation {
            Workspace::query()->whereKey($workspace->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($workspaceContext->canManage($user), 403);

            if ($workspace->users()->whereRaw('LOWER(users.email) = ?', [$email])->exists()) {
                throw ValidationException::withMessages([
                    'email' => __('This person is already a member of the current team.'),
                ]);
            }

            if ($workspace->invitations()
                ->whereRaw('LOWER(email) = ?', [$email])
                ->where('status', 'pending')
                ->where('expires_at', '>', now())
                ->exists()) {
                throw ValidationException::withMessages([
                    'email' => __('A valid pending invitation already exists for this email.'),
                ]);
            }

            $invitation = TeamInvitation::create([
                'workspace_id' => $workspace->getKey(),
                'invited_by' => $user->getKey(),
                'email' => $email,
                'role' => $validated['role'],
                'status' => 'pending',
                'expires_at' => now()->addDays(7),
            ]);

            $this->auditTrail->custom($workspace->id, 'team.invitation.created', TeamInvitation::class, $invitation->id, $invitation->email, after: ['role' => $invitation->role, 'status' => 'pending'], includeRequestMetadata: false);

            return $invitation;
        }, 3);

        $inviteUrl = URL::temporarySignedRoute(
            'team.invitations.accept',
            $invitation->expires_at,
            ['teamInvitation' => $invitation],
        );

        return to_route('team.index')
            ->with('status', __('Invitation created.'))
            ->with('invite_url', $inviteUrl);
    }

    public function accept(
        Request $request,
        TeamInvitation $teamInvitation,
        WorkspaceContext $workspaceContext,
    ): RedirectResponse {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401);
        }

        $accepted = DB::transaction(function () use ($user, $teamInvitation): ?TeamInvitation {
            Workspace::query()->whereKey($teamInvitation->workspace_id)->lockForUpdate()->firstOrFail();
            $invitation = TeamInvitation::query()->whereKey($teamInvitation->id)->lockForUpdate()->firstOrFail();

            if (strtolower($user->email) !== strtolower($invitation->email)) {
                abort(403, 'This invitation belongs to a different email address.');
            }

            if ($invitation->status !== 'pending' || ! in_array($invitation->role, WorkspaceMembership::INVITABLE_ROLES, true)) {
                throw ValidationException::withMessages([
                    'invitation' => __('This invitation is no longer pending.'),
                ]);
            }

            $inviterCanManage = DB::table('workspace_user')
                ->join('users', 'users.id', '=', 'workspace_user.user_id')
                ->where('workspace_user.workspace_id', $invitation->workspace_id)
                ->where('workspace_user.user_id', $invitation->invited_by)
                ->where('workspace_user.status', 'active')
                ->whereIn('workspace_user.role', WorkspaceMembership::MANAGER_ROLES)
                ->where('users.database_access_enabled', true)
                ->exists();

            if (! $inviterCanManage) {
                throw ValidationException::withMessages([
                    'invitation' => __('The invitation issuer no longer has permission to invite members.'),
                ]);
            }

            if ($invitation->expires_at->isPast()) {
                $invitation->update(['status' => 'expired']);

                return null;
            }

            $membership = DB::table('workspace_user')
                ->where('workspace_id', $invitation->workspace_id)
                ->where('user_id', $user->getKey())
                ->lockForUpdate()
                ->first();

            if ($membership !== null) {
                throw ValidationException::withMessages([
                    'invitation' => __('This person is already a member of the current team.'),
                ]);
            }

            DB::table('workspace_user')->insert([
                'workspace_id' => $invitation->workspace_id,
                'user_id' => $user->getKey(),
                'role' => $invitation->role,
                'status' => 'active',
                'joined_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $invitation->update([
                'status' => 'accepted',
                'accepted_at' => now(),
            ]);

            if (! $user->hasDatabaseAccess()) {
                $user->forceFill(['database_access_enabled' => true])->save();
            }

            $this->auditTrail->custom($invitation->workspace_id, 'team.invitation.accepted', TeamInvitation::class, $invitation->id, $invitation->email, after: ['role' => $invitation->role, 'status' => 'accepted'], includeRequestMetadata: false);

            return $invitation;
        }, 3);

        if ($accepted === null) {
            throw ValidationException::withMessages([
                'invitation' => __('This invitation has expired.'),
            ]);
        }

        $workspaceContext->select($user, $accepted->workspace);

        return to_route('team.index')->with('status', __('Invitation accepted. Welcome to the team.'));
    }

    public function updateMember(
        Request $request,
        User $member,
        WorkspaceContext $workspaceContext,
    ): RedirectResponse {
        $actor = $request->user();

        if (! $actor instanceof User) {
            abort(401);
        }

        $workspace = $workspaceContext->personal($actor);
        Gate::authorize('team-own');

        $validated = $request->validate([
            'role' => ['required', Rule::in(WorkspaceMembership::INVITABLE_ROLES)],
            'status' => ['required', Rule::in(WorkspaceMembership::STATUSES)],
        ]);

        DB::transaction(function () use ($workspace, $workspaceContext, $actor, $member, $validated): void {
            Workspace::query()->whereKey($workspace->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($workspaceContext->isOwner($actor), 403);

            $membership = DB::table('workspace_user')
                ->where('workspace_id', $workspace->getKey())
                ->where('user_id', $member->getKey())
                ->lockForUpdate()
                ->first();

            abort_if($membership === null, 404);

            if ((int) $member->getKey() === (int) $actor->getKey() || $membership->role === 'owner') {
                throw ValidationException::withMessages([
                    'member' => __('Owner memberships cannot be changed here.'),
                ]);
            }

            if ($membership->role === $validated['role'] && $membership->status === $validated['status']) {
                return;
            }

            DB::table('workspace_user')
                ->where('workspace_id', $workspace->getKey())
                ->where('user_id', $member->getKey())
                ->update([
                    'role' => $validated['role'],
                    'status' => $validated['status'],
                    'updated_at' => now(),
                ]);

            $revoked = 0;
            if ($validated['status'] !== 'active' || ! in_array($validated['role'], WorkspaceMembership::MANAGER_ROLES, true)) {
                $revoked = TeamInvitation::query()
                    ->where('workspace_id', $workspace->getKey())
                    ->where('invited_by', $member->getKey())
                    ->where('status', 'pending')
                    ->update(['status' => 'revoked']);
            }

            $this->auditTrail->custom(
                $workspace->id,
                'team.membership.updated',
                User::class,
                $member->id,
                $member->name,
                ['role' => $membership->role, 'status' => $membership->status],
                ['role' => $validated['role'], 'status' => $validated['status'], 'revoked_invitations' => $revoked],
                includeRequestMetadata: false,
            );
        }, 3);

        return to_route('team.index')->with('status', __('Team member updated.'));
    }

    public function revokeInvitation(
        TeamInvitation $teamInvitation,
        WorkspaceContext $workspaceContext,
        Request $request,
    ): RedirectResponse {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401);
        }

        $workspace = $workspaceContext->personal($user);
        Gate::authorize('team-manage');

        abort_unless((int) $teamInvitation->workspace_id === (int) $workspace->getKey(), 404);

        DB::transaction(function () use ($workspace, $workspaceContext, $user, $teamInvitation): void {
            Workspace::query()->whereKey($workspace->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($workspaceContext->canManage($user), 403);

            $revoked = TeamInvitation::query()
                ->whereKey($teamInvitation->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('status', 'pending')
                ->update(['status' => 'revoked']);

            if ($revoked > 0) {
                $this->auditTrail->custom($workspace->id, 'team.invitation.revoked', TeamInvitation::class, $teamInvitation->id, $teamInvitation->email, after: ['status' => 'revoked'], includeRequestMetadata: false);
            }
        }, 3);

        return to_route('team.index')->with('status', __('Invitation revoked.'));
    }
}
