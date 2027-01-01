<?php

use App\Models\User;
use App\Models\Vehicle;

it('renders the guide center and operational next action on the dashboard', function () {
    $user = User::factory()->withDatabaseAccess()->create(['email_verified_at' => now()]);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('data-pm-guide', false)
        ->assertSee('data-pm-start-page-tour', false)
        ->assertSee('data-pm-start-full-tour', false)
        ->assertSee('data-pm-dashboard-next', false)
        ->assertSee('data-pm-dashboard-workflow', false)
        ->assertSee('Add your first vehicle');
});

it('keeps contextual page tours available throughout the core workflow', function () {
    $user = User::factory()->withDatabaseAccess()->create(['email_verified_at' => now()]);
    $this->actingAs($user);

    foreach ([
        'garage.index' => 'garage',
        'components.index' => 'components',
        'configurations.index' => 'configurations',
        'events.index' => 'events',
        'sessions.index' => 'sessions',
        'maintenance.index' => 'maintenance',
    ] as $routeName => $context) {
        $this->get(route($routeName))
            ->assertOk()
            ->assertSee('data-pm-guide', false)
            ->assertSee('data-pm-context="'.$context.'"', false)
            ->assertSee('data-pm-context-documentation', false)
            ->assertSee('data-pm-workflow-nav', false);
    }
});

it('offers contextual tours on performance pages too', function () {
    $user = User::factory()->withDatabaseAccess()->create(['email_verified_at' => now()]);
    $this->actingAs($user);

    $this->get(route('timing.index'))
        ->assertOk()
        ->assertSee('data-pm-context="timing"', false)
        ->assertSee('Tour this page');

    $this->get(route('telemetry.index'))
        ->assertOk()
        ->assertSee('data-pm-context="telemetry"', false)
        ->assertSee('Tour this page');
});

it('ships the tour runtime in the application bundle entrypoint', function () {
    $entrypoint = file_get_contents(resource_path('js/app.js'));
    $runtime = file_get_contents(resource_path('js/onboarding.js'));

    expect($entrypoint)
        ->toContain("import './onboarding';")
        ->and($runtime)
        ->toContain("document.addEventListener('livewire:navigated', initializeOnboarding)")
        ->toContain('pitmetric:onboarding:')
        ->toContain("url.searchParams.set('pm-tour', 'full')");
});

it('shows workspace-specific onboarding progress and a reusable guide without giving viewers edit actions', function () {
    $owner = User::factory()->withDatabaseAccess()->create();
    $viewer = User::factory()->withDatabaseAccess()->create();
    $team = $owner->workspaces()->firstOrFail();
    $team->users()->attach($viewer, ['role' => 'viewer', 'status' => 'active', 'joined_at' => now()]);

    $this->actingAs($owner)->get(route('dashboard'))->assertOk()
        ->assertSee('Get started with your workspace')
        ->assertSee('0 of 7 steps complete')
        ->assertSee('data-pm-resume-onboarding', false);

    Vehicle::factory()->create(['workspace_id' => $team->id, 'status' => 'active']);
    $this->get(route('dashboard'))->assertOk()->assertSee('1 of 7 steps complete')->assertSee('Install a component');

    $this->actingAs($viewer)->post(route('team.switch', $team));
    $this->get(route('dashboard'))->assertOk()->assertSee('1 of 7 steps complete')
        ->assertSee('Review the next step')->assertDontSee('Get started with your workspace');

    $this->post(route('team.switch', $viewer->workspaces()->where('workspaces.id', '!=', $team->id)->firstOrFail()));
    $this->get(route('dashboard'))->assertOk()->assertSee('0 of 7 steps complete');
});

test('contextual documentation is also available on trackside and organisation pages', function () {
    $user = User::factory()->withDatabaseAccess()->create();
    $this->actingAs($user);

    foreach ([
        'tasks.index' => 'tasks',
        'pit-mode.index' => 'pit_mode',
        'follow-ups.index' => 'follow_ups',
        'championships.index' => 'championships',
        'contracts.index' => 'contracts',
        'calendar.index' => 'calendar',
    ] as $routeName => $context) {
        $this->get(route($routeName))->assertOk()
            ->assertSee('data-pm-context="'.$context.'"', false)
            ->assertSee('data-pm-context-documentation', false);
    }
});
