<?php

use App\Models\Component;
use App\Models\ComponentInstallation;
use App\Models\ComponentType;
use App\Models\Configuration;
use App\Models\RaceEvent;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\CoreWorkflowService;
use App\Services\CreateConfigurationVersionService;

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('unverified users are redirected to the email verification notice', function () {
    $user = User::factory()->unverified()->create();

    $response = $this->actingAs($user)->get(route('dashboard'));

    $response->assertRedirect(route('verification.notice'));
});

test('verified users can visit the dashboard', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response->assertOk();
});

test('base users see read only platform navigation without database only tools', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->get(route('dashboard'));

    $response
        ->assertOk()
        ->assertSee(route('dashboard'), false)
        ->assertSee(route('events.index'), false)
        ->assertSee(route('garage.index'), false)
        ->assertSee(route('components.index'), false)
        ->assertSee(route('configurations.index'), false)
        ->assertSee(route('setups.index'), false)
        ->assertSee(route('circuits.index'), false)
        ->assertSee(route('sessions.index'), false)
        ->assertSee(route('maintenance.index'), false)
        ->assertSee(route('expenses.index'), false)
        ->assertSee('data-pitmetric-context-help', false)
        ->assertSee('data-pm-dashboard-areas', false)
        ->assertDontSee('ButtiDesk-Pro')
        ->assertDontSee(route('team.index'), false)
        ->assertDontSee(route('insights.index'), false)
        ->assertDontSee(route('control-center.index'), false);
});

test('database enabled workspace owners see the Control Center navigation', function () {
    $user = User::factory()->withDatabaseAccess()->create();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee(route('control-center.index'), false);
});

test('dashboard prefers active events and otherwise shows the earliest nonexpired planned event in its workspace', function () {
    $owner = User::factory()->withDatabaseAccess()->create();
    $other = User::factory()->withDatabaseAccess()->create();
    $workspace = $owner->workspaces()->firstOrFail();
    $this->actingAs($owner);

    RaceEvent::create(['name' => 'Expired', 'start_date' => today()->subDays(3), 'end_date' => today()->subDay(), 'status' => 'planned', 'created_by' => $owner->id]);
    $planned = RaceEvent::create(['name' => 'Planned today', 'start_date' => today(), 'end_date' => today(), 'status' => 'planned', 'created_by' => $owner->id]);
    $active = RaceEvent::create(['name' => 'Active', 'start_date' => today()->addDays(2), 'end_date' => today()->addDays(3), 'status' => 'active', 'created_by' => $owner->id]);
    RaceEvent::query()->forceCreate([
        'workspace_id' => $other->workspaces()->firstOrFail()->id,
        'name' => 'Other team active',
        'start_date' => today()->subDays(2),
        'end_date' => today()->addDay(),
        'status' => 'active',
        'created_by' => $other->id,
    ]);

    $this->get(route('dashboard'))->assertOk()
        ->assertViewHas('focusEvent', fn (RaceEvent $event) => $event->id === $active->id && $event->workspace_id === $workspace->id)
        ->assertViewHas('eventCount', 3);

    $active->update(['status' => 'completed']);
    $this->get(route('dashboard'))->assertOk()
        ->assertViewHas('focusEvent', fn (RaceEvent $event) => $event->id === $planned->id);
});

test('workflow readiness depends on the highest configuration version number, not an earlier aligned snapshot', function () {
    $owner = User::factory()->withDatabaseAccess()->create();
    $this->actingAs($owner);
    $vehicle = Vehicle::factory()->create(['workspace_id' => $owner->workspaces()->firstOrFail()->id]);
    $type = ComponentType::create(['name' => 'Engine']);
    $component = Component::create(['name' => 'Engine A', 'component_type_id' => $type->id, 'status' => 'active']);
    ComponentInstallation::create(['vehicle_id' => $vehicle->id, 'component_id' => $component->id, 'created_by' => $owner->id, 'installed_at' => now()]);
    $configuration = Configuration::create(['vehicle_id' => $vehicle->id, 'name' => 'Race build', 'status' => 'active']);
    $version = app(CreateConfigurationVersionService::class)->create($configuration, $owner, [$component->id]);
    $workflow = app(CoreWorkflowService::class);

    expect($workflow->snapshot(true)['steps']['configuration']['complete'])->toBeTrue();
    $latest = $configuration->versions()->create(['version_number' => 3, 'created_by' => $owner->id]);
    $older = $configuration->versions()->create(['version_number' => 2, 'created_by' => $owner->id]);
    $older->components()->attach($component->id);

    expect($configuration->fresh()->latestVersion->id)->toBe($latest->id)
        ->and($workflow->snapshot(true)['steps']['configuration']['complete'])->toBeFalse();
    $latest->components()->attach($component->id);
    expect($workflow->snapshot(true)['steps']['configuration']['complete'])->toBeTrue()
        ->and($version->fresh()->components()->count())->toBe(1);
});
