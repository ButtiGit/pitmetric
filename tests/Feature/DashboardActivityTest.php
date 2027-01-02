<?php

use App\Models\AuditLog;
use App\Models\MaintenanceRecord;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\WorkspaceNavigation;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Tests\DashboardWidgetRequests;

test('recent activity is bounded, ordered and scoped to the selected workspace for read-only members', function () {
    $owner = User::factory()->withDatabaseAccess()->create();
    $viewer = User::factory()->withDatabaseAccess()->create();
    $team = $owner->workspaces()->firstOrFail();
    $personal = $viewer->workspaces()->firstOrFail();
    $team->users()->attach($viewer, ['role' => 'viewer', 'status' => 'active', 'joined_at' => now()]);

    $this->travelTo(now()->subDay());
    Vehicle::factory()->create(['workspace_id' => $team->id, 'name' => 'Old local kart']);
    $this->travelBack();

    $this->actingAs($owner);
    $this->post(route('team.switch', $team))->assertRedirect();
    foreach (range(1, 6) as $number) {
        Vehicle::factory()->create(['workspace_id' => $team->id, 'name' => "Local kart {$number}"]);
    }
    $latest = Vehicle::factory()->create(['workspace_id' => $team->id, 'name' => 'Latest local kart']);
    $latest->update(['name' => 'Updated local kart']);
    Vehicle::factory()->create(['workspace_id' => $personal->id, 'name' => 'Other workspace secret']);

    AuditLog::query()->create([
        'workspace_id' => $team->id,
        'action' => 'security_alert',
        'subject_type' => Vehicle::class,
        'subject_id' => $latest->id,
        'subject_label' => 'Security event secret',
    ]);
    AuditLog::query()->create([
        'workspace_id' => $team->id,
        'action' => 'updated',
        'subject_type' => User::class,
        'subject_id' => $viewer->id,
        'subject_label' => 'Member private details',
    ]);
    AuditLog::query()->create([
        'workspace_id' => $team->id,
        'action' => 'created',
        'subject_type' => MaintenanceRecord::class,
        'subject_id' => 999,
        'subject_label' => 'Private maintenance description',
        'before_values' => ['secret' => 'Before value secret'],
        'after_values' => ['secret' => 'After value secret'],
        'ip_address' => '192.0.2.1',
        'user_agent' => 'Private browser details',
    ]);

    $this->actingAs($viewer)->withCookie('pitmetric_locale', 'it');
    $this->post(route('team.switch', $team))->assertRedirect();

    DB::enableQueryLog();
    try {
        $page = $this->get(route('dashboard'))->assertOk()
            ->assertSee('Attività recenti')
            ->assertDontSee('Updated local kart');
        expect(collect(DB::getQueryLog())->pluck('query')->implode("\n"))
            ->not->toMatch('/\bfrom\s+["` ]?audit_logs\b/i');
    } finally {
        DB::disableQueryLog();
        DB::flushQueryLog();
    }

    $snapshot = DashboardWidgetRequests::snapshot($page);
    $response = $this->postJson(app('livewire')->getUpdateUri(), DashboardWidgetRequests::payload(
        $snapshot, 'recent-activity'
    ), ['X-Livewire' => 'true']);
    $html = DashboardWidgetRequests::fragment($response);
    expect($html)->toContain('Updated local kart', 'Intervento di manutenzione', '#999', 'Modifica', route('garage.index'))
        ->not->toContain('Other workspace secret', 'Old local kart', 'Security event secret', 'Member private details', 'Private maintenance description', 'Before value secret', 'After value secret', '192.0.2.1', 'Private browser details', 'data-pm-dashboard-widget="recent-session"');
    expect(substr_count($html, 'data-pm-dashboard-activity-item'))->toBe(6);
    expect(strpos($html, '#999'))->toBeLessThan(strpos($html, 'Updated local kart'));

    $this->post(route('team.switch', $personal))->assertRedirect();
    $this->postJson(app('livewire')->getUpdateUri(), DashboardWidgetRequests::payload(
        $response->json('components.0.snapshot'), 'recent-activity', '$refresh'
    ), ['X-Livewire' => 'true'])->assertForbidden();

    $snapshot = DashboardWidgetRequests::snapshot($this->get(route('dashboard'))->assertOk());
    $response = $this->postJson(app('livewire')->getUpdateUri(), DashboardWidgetRequests::payload(
        $snapshot, 'recent-activity'
    ), ['X-Livewire' => 'true']);
    expect(DashboardWidgetRequests::fragment($response))->toContain('Other workspace secret')->not->toContain('Updated local kart');
});

test('recent activity starts empty and can be refreshed without reloading other islands', function () {
    $owner = User::factory()->withDatabaseAccess()->create();
    $this->actingAs($owner);
    $snapshot = DashboardWidgetRequests::snapshot($this->get(route('dashboard'))->assertOk());
    $empty = $this->postJson(app('livewire')->getUpdateUri(), DashboardWidgetRequests::payload(
        $snapshot, 'recent-activity'
    ), ['X-Livewire' => 'true']);
    expect(DashboardWidgetRequests::fragment($empty))->toContain('No operational changes recorded yet.');

    $vehicle = Vehicle::factory()->create(['workspace_id' => $owner->workspaces()->firstOrFail()->id, 'name' => '<script>kart</script>']);
    $refresh = $this->postJson(app('livewire')->getUpdateUri(), DashboardWidgetRequests::payload(
        $empty->json('components.0.snapshot'), 'recent-activity', '$refresh'
    ), ['X-Livewire' => 'true']);
    expect(DashboardWidgetRequests::fragment($refresh))->toContain('&lt;script&gt;kart&lt;/script&gt;', 'Created')
        ->not->toContain('<script>kart</script>', 'data-pm-dashboard-widget="monthly-expense"');

    $owner->workspaces()->updateExistingPivot($vehicle->workspace_id, ['status' => 'suspended']);
    $this->postJson(app('livewire')->getUpdateUri(), DashboardWidgetRequests::payload(
        $refresh->json('components.0.snapshot'), 'recent-activity', '$refresh'
    ), ['X-Livewire' => 'true'])->assertForbidden();
});

test('recent activity distinguishes a failed query from an empty history', function () {
    $owner = User::factory()->withDatabaseAccess()->create();
    $this->actingAs($owner);
    $snapshot = DashboardWidgetRequests::snapshot($this->get(route('dashboard'))->assertOk());

    DB::listen(function (QueryExecuted $query): void {
        if (preg_match('/\bfrom\s+["` ]?audit_logs\b/i', $query->sql) === 1) {
            throw new QueryException($query->connectionName, $query->sql, $query->bindings, new PDOException('Activity test query failure'));
        }
    });

    $response = $this->postJson(app('livewire')->getUpdateUri(), DashboardWidgetRequests::payload(
        $snapshot, 'recent-activity'
    ), ['X-Livewire' => 'true']);
    expect(DashboardWidgetRequests::fragment($response))->toContain('Recent activity is temporarily unavailable', 'data-pm-dashboard-error')
        ->not->toContain('data-pm-dashboard-activity-empty');
});

test('dashboard and shared operational navigation use matching Italian and English vocabulary', function (string $locale, string $track, string $setup, string $overdue, string $activity) {
    $owner = User::factory()->withDatabaseAccess()->create();
    $this->actingAs($owner)->withCookie('pitmetric_locale', $locale);
    $this->get(route('dashboard'))->assertOk()
        ->assertSee($track)
        ->assertSee($setup)
        ->assertSee($overdue)
        ->assertSee($activity);

    $sections = app(WorkspaceNavigation::class)->sections($owner);
    expect($sections[0]['label'])->toBe($track)
        ->and(collect($sections[1]['items'])->firstWhere('route', 'setups.index')['label'])->toBe($setup);

    foreach (['dashboard', 'demo', 'workflow'] as $file) {
        expect(array_keys(Arr::dot(require lang_path("en/{$file}.php"))))
            ->toBe(array_keys(Arr::dot(require lang_path("it/{$file}.php"))));
    }
})->with([
    ['en', 'Track & races', 'Technical setups', 'Overdue', 'Recent activity'],
    ['it', 'Pista e gare', 'Setup tecnici', 'Scaduta', 'Attività recenti'],
]);
