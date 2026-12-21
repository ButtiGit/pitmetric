<?php

namespace App\Services;

use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMembership;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LogicException;

class WorkspaceContext
{
    private const SESSION_KEY = 'pitmetric.current_workspace_id';

    private ?bool $ready = null;

    private ?bool $teamReady = null;

    private ?bool $membershipReady = null;

    private bool $coreReady = false;

    private ?bool $technicalSetupReady = null;

    private bool $eventsReady = false;

    /** @var list<string>|null */
    private ?array $operationalTables = null;

    /** @var array<int, array<int, Workspace>> */
    private array $workspaceModels = [];

    /** @var array<int, int|null> */
    private array $currentIds = [];

    public function isReady(): bool
    {
        return $this->ready ??= Schema::hasTable('workspaces')
            && Schema::hasTable('workspace_user')
            && Schema::hasTable('vehicles');
    }

    public function isMembershipReady(): bool
    {
        return $this->membershipReady ??= $this->isReady()
            && Schema::hasColumns('workspace_user', ['role', 'status', 'joined_at']);
    }

    public function isTeamReady(): bool
    {
        return $this->teamReady ??= $this->isMembershipReady()
            && Schema::hasTable('team_invitations');
    }

    public function isCoreReady(): bool
    {
        if ($this->coreReady) {
            return true;
        }

        return $this->coreReady = $this->isReady() && $this->hasOperationalTables([
            'component_types',
            'components',
            'usage_metric_types',
            'component_trackers',
            'component_installations',
            'configurations',
            'configuration_versions',
            'configuration_version_components',
            'circuits',
            'circuit_layouts',
            'track_sessions',
            'session_usage_values',
            'usage_batches',
            'component_usage_entries',
            'maintenance_schedules',
            'maintenance_records',
            'tracker_reset_events',
            'expenses',
        ]);
    }

    public function isTechnicalSetupReady(): bool
    {
        return $this->technicalSetupReady ??= $this->isCoreReady()
            && $this->hasOperationalTables(['technical_setups', 'setup_snapshots']);
    }

    public function isEventsReady(): bool
    {
        if ($this->eventsReady) {
            return true;
        }

        return $this->eventsReady = $this->isTechnicalSetupReady()
            && $this->hasOperationalTables(['drivers', 'events', 'event_entries', 'event_tasks', 'event_notes', 'event_schedule_items'])
            && Schema::hasColumn('event_notes', 'kind')
            && Schema::hasColumns('track_sessions', ['event_id', 'event_entry_id'])
            && Schema::hasColumn('expenses', 'event_id')
            && Schema::hasColumn('maintenance_records', 'event_id');
    }

    public function isContractsReady(): bool
    {
        return $this->hasOperationalTables(['season_contracts', 'contract_participations', 'contract_extensions', 'contract_changes']);
    }

    public function isChampionshipsReady(): bool
    {
        return $this->isEventsReady()
            && $this->hasOperationalTables(['championships', 'championship_rounds', 'championship_participants', 'championship_results']);
    }

    /** @param list<string> $tables */
    private function hasOperationalTables(array $tables): bool
    {
        $prefix = DB::connection()->getTablePrefix();
        $requiredTables = array_map(fn (string $table): string => $prefix.$table, $tables);

        if ($this->operationalTables !== null && array_diff($requiredTables, $this->operationalTables) === []) {
            return true;
        }

        // Recheck missing tables rather than retaining a negative schema
        // result if a pending migration is applied during the deployment.
        $this->operationalTables = array_values(array_filter(Schema::getTableListing(Schema::getCurrentSchemaName(), false), 'is_string'));

        return array_diff($requiredTables, $this->operationalTables) === [];
    }

    public function currentId(User $user): ?int
    {
        $userId = (int) $user->getKey();

        if (array_key_exists($userId, $this->currentIds)) {
            return $this->currentIds[$userId];
        }

        if (! $this->isMembershipReady()) {
            return $this->currentIds[$userId] = null;
        }

        $selected = $this->sessionWorkspaceId();

        if ($selected !== null && $this->hasActiveMembership($user, $selected)) {
            return $this->currentIds[$userId] = $selected;
        }

        $workspaceId = DB::table('workspace_user')
            ->where('user_id', $user->getKey())
            ->where('status', 'active')
            ->whereIn('role', WorkspaceMembership::ROLES)
            ->orderByRaw('joined_at IS NULL')
            ->orderBy('joined_at')
            ->orderBy('workspace_id')
            ->value('workspace_id');

        if ($workspaceId === null) {
            $this->forgetSelection();

            return $this->currentIds[$userId] = null;
        }

        $workspaceId = (int) $workspaceId;
        $this->rememberSelection($workspaceId);

        return $this->currentIds[$userId] = $workspaceId;
    }

    public function current(User $user): ?Workspace
    {
        $workspaceId = $this->currentId($user);

        // Only workspace metadata is memoized; membership is checked on every access.
        if ($workspaceId === null || $this->role($user, $workspaceId) === null) {
            return null;
        }

        $userId = (int) $user->getKey();
        if (isset($this->workspaceModels[$userId][$workspaceId])) {
            return $this->workspaceModels[$userId][$workspaceId];
        }

        $workspace = Workspace::query()->find($workspaceId);
        if ($workspace instanceof Workspace) {
            $this->workspaceModels[$userId][$workspaceId] = $workspace;
        }

        return $workspace;
    }

    public function personal(User $user): Workspace
    {
        if (! $this->isReady()) {
            throw new LogicException('The workspace domain is not ready. Run the pending database migrations first.');
        }

        if (! $this->isMembershipReady()) {
            throw new AuthorizationException('Team membership authorization is not available yet.');
        }

        $workspace = $this->current($user);

        if ($workspace instanceof Workspace) {
            return $workspace;
        }

        if ($this->currentId($user) !== null || $user->workspaces()->exists()) {
            throw new AuthorizationException('This account has team memberships, but none of them are active.');
        }

        return DB::transaction(function () use ($user): Workspace {
            $lockedUser = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            $workspace = $this->current($lockedUser);

            if ($workspace instanceof Workspace) {
                return $workspace;
            }

            if ($this->currentId($lockedUser) !== null || $lockedUser->workspaces()->exists()) {
                throw new AuthorizationException('This account has team memberships, but none of them are active.');
            }

            $name = trim($lockedUser->name);
            $workspace = Workspace::create(['name' => ($name !== '' ? $name : 'Personal').' Team']);
            $lockedUser->workspaces()->attach($workspace, $this->ownerPivot());
            $workspaceId = (int) $workspace->getKey();
            $this->rememberSelection($workspaceId);
            $this->currentIds[(int) $lockedUser->getKey()] = $workspaceId;
            $this->workspaceModels[(int) $lockedUser->getKey()][$workspaceId] = $workspace;

            return $workspace;
        });
    }

    public function select(User $user, Workspace $workspace): void
    {
        if (! $this->hasActiveMembership($user, (int) $workspace->getKey())) {
            abort(403, 'You do not have an active membership in this team.');
        }

        $workspaceId = (int) $workspace->getKey();
        $this->rememberSelection($workspaceId);
        $this->currentIds[(int) $user->getKey()] = $workspaceId;
        $this->workspaceModels[(int) $user->getKey()][$workspaceId] = $workspace;
    }

    public function role(User $user, ?int $workspaceId = null): ?string
    {
        $workspaceId ??= $this->currentId($user);

        if ($workspaceId === null || ! $this->isMembershipReady()) {
            return null;
        }

        $role = DB::table('workspace_user')
            ->where('user_id', $user->getKey())
            ->where('workspace_id', $workspaceId)
            ->where('status', 'active')
            ->value('role');

        return is_string($role) && in_array($role, WorkspaceMembership::ROLES, true) ? $role : null;
    }

    public function canWrite(User $user): bool
    {
        return in_array($this->role($user), WorkspaceMembership::WRITABLE_ROLES, true);
    }

    public function canManage(User $user): bool
    {
        return in_array($this->role($user), WorkspaceMembership::MANAGER_ROLES, true);
    }

    public function isOwner(User $user): bool
    {
        return $this->role($user) === 'owner';
    }

    /** @return array{role: string, status: string, joined_at: CarbonInterface} */
    public function ownerPivot(): array
    {
        return [
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => now(),
        ];
    }

    private function hasActiveMembership(User $user, int $workspaceId): bool
    {
        return $this->role($user, $workspaceId) !== null;
    }

    private function sessionWorkspaceId(): ?int
    {
        if (! request()->hasSession()) {
            return null;
        }

        $workspaceId = request()->session()->get(self::SESSION_KEY);

        return is_numeric($workspaceId) ? (int) $workspaceId : null;
    }

    private function rememberSelection(int $workspaceId): void
    {
        if (request()->hasSession()) {
            request()->session()->put(self::SESSION_KEY, $workspaceId);
        }
    }

    private function forgetSelection(): void
    {
        if (request()->hasSession()) {
            request()->session()->forget(self::SESSION_KEY);
        }
    }
}
