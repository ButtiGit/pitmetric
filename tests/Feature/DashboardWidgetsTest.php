<?php

use App\Models\Configuration;
use App\Models\Expense;
use App\Models\Session;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Workspace;
use Carbon\CarbonInterface;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\DashboardWidgetRequests;

function dashboardExpense(User $user, int $cents, CarbonInterface $date): Expense
{
    return Expense::query()->forceCreate([
        'workspace_id' => $user->workspaces()->firstOrFail()->id,
        'description' => 'Dashboard fixture',
        'category' => 'track',
        'amount_cents' => $cents,
        'currency' => 'EUR',
        'occurred_at' => $date,
        'created_by' => $user->id,
    ]);
}

function dashboardSession(User $user, string $name, CarbonInterface $date): Session
{
    $workspaceId = $user->workspaces()->firstOrFail()->id;
    $vehicle = Vehicle::factory()->create(['workspace_id' => $workspaceId, 'name' => $name]);
    $configuration = Configuration::query()->forceCreate([
        'workspace_id' => $workspaceId,
        'vehicle_id' => $vehicle->id,
        'name' => 'Dashboard build',
        'status' => 'active',
    ]);
    $version = $configuration->versions()->create(['version_number' => 1, 'created_by' => $user->id]);

    return Session::query()->forceCreate([
        'workspace_id' => $workspaceId,
        'vehicle_id' => $vehicle->id,
        'configuration_version_id' => $version->id,
        'session_type' => 'test',
        'status' => 'draft',
        'started_at' => $date,
        'created_by' => $user->id,
    ]);
}

test('dashboard defers the expense sum and latest session query and independently loads only the current workspace', function () {
    $this->travelTo(now()->startOfMonth()->addDays(10));
    $owner = User::factory()->withDatabaseAccess()->create();
    $other = User::factory()->withDatabaseAccess()->create();
    dashboardExpense($owner, 19765, now());
    dashboardExpense($owner, 100000, now()->subMonth());
    dashboardExpense($other, 98500, now());
    dashboardSession($owner, 'Older kart', now()->subDay());
    dashboardSession($owner, 'Latest local kart', now()->subHour());
    dashboardSession($other, 'Other team private kart', now());
    $this->actingAs($owner);

    DB::enableQueryLog();
    try {
        $dashboard = $this->get(route('dashboard'))->assertOk()
            ->assertSee('data-pm-dashboard-next', false)
            ->assertSee('data-pm-dashboard-loading', false)
            ->assertDontSee('197,65')
            ->assertDontSee('Latest local kart');
        $initialQueries = collect(DB::getQueryLog())->pluck('query')->implode("\n");
        expect($initialQueries)->not->toMatch('/\bfrom\s+["` ]?expenses\b/i')
            ->not->toMatch('/\bfrom\s+["` ]?track_sessions\b[^\n]*order by[^\n]*started_at/i');

        $snapshot = DashboardWidgetRequests::snapshot($dashboard);
        DB::flushQueryLog();
        $expense = $this->postJson(app('livewire')->getUpdateUri(), DashboardWidgetRequests::payload(
            $snapshot, 'monthly-expense'
        ), ['X-Livewire' => 'true']);
        expect(DashboardWidgetRequests::fragment($expense))
            ->toContain('197,65', 'data-pm-dashboard-loaded')
            ->not->toContain('985,00', 'data-pm-dashboard-widget="recent-session"');
        expect(collect(DB::getQueryLog())->pluck('query')->implode("\n"))->not->toMatch('/\bfrom\s+["` ]?track_sessions\b/i');

        DB::flushQueryLog();
        $session = $this->postJson(app('livewire')->getUpdateUri(), DashboardWidgetRequests::payload(
            $expense->json('components.0.snapshot'), 'recent-session'
        ), ['X-Livewire' => 'true']);
        expect(DashboardWidgetRequests::fragment($session))
            ->toContain('Latest local kart', 'Dashboard build')
            ->not->toContain('Other team private kart', 'Older kart', 'data-pm-dashboard-widget="monthly-expense"');
        expect(collect(DB::getQueryLog())->pluck('query')->implode("\n"))->not->toMatch('/\bfrom\s+["` ]?expenses\b/i');

        dashboardExpense($owner, 500, now());
        $refresh = $this->postJson(app('livewire')->getUpdateUri(), DashboardWidgetRequests::payload(
            $session->json('components.0.snapshot'), 'monthly-expense', '$refresh'
        ), ['X-Livewire' => 'true']);
        expect(DashboardWidgetRequests::fragment($refresh))->toContain('202,65')->not->toContain('Latest local kart');
    } finally {
        DB::disableQueryLog();
        DB::flushQueryLog();
        $this->travelBack();
    }
});

test('dashboard widgets distinguish empty data from a failed query and can retry just the failed island', function () {
    $owner = User::factory()->withDatabaseAccess()->create();
    $this->actingAs($owner);
    $snapshot = DashboardWidgetRequests::snapshot($this->get(route('dashboard'))->assertOk());

    $sessions = $this->postJson(app('livewire')->getUpdateUri(), DashboardWidgetRequests::payload(
        $snapshot, 'recent-session'
    ), ['X-Livewire' => 'true']);
    expect(DashboardWidgetRequests::fragment($sessions))->toContain('No session yet')->not->toContain('data-pm-dashboard-error');

    $fail = true;
    DB::listen(function (QueryExecuted $query) use (&$fail): void {
        if ($fail && preg_match('/\bfrom\s+["` ]?expenses\b/i', $query->sql) === 1) {
            throw new QueryException($query->connectionName, $query->sql, $query->bindings, new PDOException('Dashboard test query failure'));
        }
    });
    try {
        $expense = $this->postJson(app('livewire')->getUpdateUri(), DashboardWidgetRequests::payload(
            $sessions->json('components.0.snapshot'), 'monthly-expense'
        ), ['X-Livewire' => 'true']);
        expect(DashboardWidgetRequests::fragment($expense))
            ->toContain('data-pm-dashboard-error', 'Refresh')->not->toContain('0,00');

        $fail = false;
        $retried = $this->postJson(app('livewire')->getUpdateUri(), DashboardWidgetRequests::payload(
            $expense->json('components.0.snapshot'), 'monthly-expense', '$refresh'
        ), ['X-Livewire' => 'true']);
        expect(DashboardWidgetRequests::fragment($retried))->toContain('0,00')->not->toContain('data-pm-dashboard-error');
    } finally {
        $fail = false;
    }
});

test('a stale widget snapshot is rejected after workspace switch', function () {
    $owner = User::factory()->withDatabaseAccess()->create();
    $other = Workspace::factory()->create();
    $owner->workspaces()->attach($other, ['role' => 'owner', 'status' => 'active', 'joined_at' => now()]);
    $this->actingAs($owner);
    $snapshot = DashboardWidgetRequests::snapshot($this->get(route('dashboard'))->assertOk());

    $this->post(route('team.switch', $other))->assertRedirect();
    $this->postJson(app('livewire')->getUpdateUri(), DashboardWidgetRequests::payload(
        $snapshot, 'monthly-expense'
    ), ['X-Livewire' => 'true'])->assertForbidden();
});

test('a stale widget snapshot is rejected immediately after membership suspension', function () {
    $owner = User::factory()->withDatabaseAccess()->create();
    $this->actingAs($owner);
    $snapshot = DashboardWidgetRequests::snapshot($this->get(route('dashboard'))->assertOk());

    $workspace = $owner->workspaces()->firstOrFail();
    $owner->workspaces()->updateExistingPivot($workspace->id, ['status' => 'suspended']);
    $this->postJson(app('livewire')->getUpdateUri(), DashboardWidgetRequests::payload(
        $snapshot, 'recent-session'
    ), ['X-Livewire' => 'true'])->assertForbidden();
});

test('widget hydration requires current database access and verified email', function () {
    $owner = User::factory()->withDatabaseAccess()->create();
    $this->actingAs($owner);
    $snapshot = DashboardWidgetRequests::snapshot($this->get(route('dashboard'))->assertOk());
    $owner->forceFill(['database_access_enabled' => false])->save();
    $this->actingAs($owner->fresh());
    $this->postJson(app('livewire')->getUpdateUri(), DashboardWidgetRequests::payload(
        $snapshot, 'monthly-expense'
    ), ['X-Livewire' => 'true'])->assertForbidden();

    $owner->forceFill(['database_access_enabled' => true, 'email_verified_at' => null])->save();
    $this->actingAs($owner->fresh());
    $this->postJson(app('livewire')->getUpdateUri(), DashboardWidgetRequests::payload(
        $snapshot, 'monthly-expense'
    ), ['X-Livewire' => 'true'])->assertForbidden();
});

test('demo dashboards do not mount database widgets', function () {
    $this->actingAs(User::factory()->create())->get(route('dashboard'))
        ->assertOk()->assertDontSee('data-pm-dashboard-widgets', false);
});
