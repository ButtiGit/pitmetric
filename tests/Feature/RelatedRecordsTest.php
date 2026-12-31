<?php

use App\Models\Component;
use App\Models\ComponentInstallation;
use App\Models\ComponentType;
use App\Models\Configuration;
use App\Models\ConfigurationVersion;
use App\Models\Session;
use App\Models\TechnicalSetup;
use App\Models\User;
use App\Models\Vehicle;

test('garage links to related configurations setups and session history in the selected workspace', function () {
    $actor = User::factory()->withDatabaseAccess()->create();
    $workspace = $actor->workspaces()->firstOrFail();
    $foreignOwner = User::factory()->withDatabaseAccess()->create();
    $foreign = Vehicle::factory()->create(['workspace_id' => $foreignOwner->workspaces()->firstOrFail()->id]);
    $this->actingAs($actor);
    $first = Vehicle::factory()->create(['workspace_id' => $workspace->id, 'name' => 'Related primary kart', 'category' => 'kart']);
    $second = Vehicle::factory()->create(['workspace_id' => $workspace->id, 'name' => 'Other kart', 'category' => 'kart']);

    $fixture = function (Vehicle $vehicle, string $label) use ($actor): array {
        $configuration = Configuration::create(['vehicle_id' => $vehicle->id, 'name' => $label.' configuration', 'status' => 'active']);
        $version = ConfigurationVersion::create(['configuration_id' => $configuration->id, 'version_number' => 1, 'created_by' => $actor->id]);
        $setup = TechnicalSetup::create(['vehicle_id' => $vehicle->id, 'name' => $label.' setup', 'values' => ['brake_bias_pct' => 54], 'status' => 'active', 'created_by' => $actor->id]);
        $session = Session::create(['vehicle_id' => $vehicle->id, 'configuration_version_id' => $version->id, 'session_type' => 'practice', 'started_at' => now(), 'status' => 'draft', 'created_by' => $actor->id]);

        return [$configuration, $setup, $session];
    };

    [$configuration, $setup, $session] = $fixture($first, 'Primary');
    [$otherConfiguration, $otherSetup, $otherSession] = $fixture($second, 'Other');

    $type = ComponentType::create(['name' => 'Related chain type']);
    $chain = Component::create(['component_type_id' => $type->id, 'name' => 'Linked chain', 'status' => 'active']);
    ComponentInstallation::create(['vehicle_id' => $first->id, 'component_id' => $chain->id, 'created_by' => $actor->id, 'installed_at' => now()]);
    $configuration->versions()->firstOrFail()->components()->attach($chain->id);

    $this->get(route('configurations.index'))->assertOk()
        ->assertSee('Linked chain')
        ->assertSee(route('components.index').'#component-'.$chain->id, false);
    $this->get(route('configurations.index', ['vehicle_id' => $first->id]))->assertOk()
        ->assertSee('Linked chain')
        ->assertSee(route('components.index').'#component-'.$chain->id, false);

    $this->get(route('garage.index'))->assertOk()
        ->assertSee(route('configurations.index', ['vehicle_id' => $first->id]), false)
        ->assertSee(route('setups.index', ['vehicle_id' => $first->id]), false)
        ->assertSee(route('sessions.index', ['vehicle_id' => $first->id]), false);

    foreach ([
        ['configurations.index', 'configuration-', $configuration->id, $otherConfiguration->id],
        ['setups.index', 'setup-', $setup->id, $otherSetup->id],
        ['sessions.index', 'session-', $session->id, $otherSession->id],
    ] as [$route, $prefix, $ownId, $otherId]) {
        $this->get(route($route, ['vehicle_id' => $first->id]))->assertOk()
            ->assertSee('data-pm-vehicle-filter', false)
            ->assertSee('id="'.$prefix.$ownId.'"', false)
            ->assertDontSee('id="'.$prefix.$otherId.'"', false)
            ->assertSee(route('garage.index').'#vehicle-'.$first->id, false);

        $this->get(route($route, ['vehicle_id' => $foreign->id]))->assertNotFound();
    }

    $this->get(route('sessions.index', ['vehicle_id' => $first->id]))
        ->assertSee(route('configurations.index').'#configuration-'.$configuration->id, false)
        ->assertSee('vehicle_id='.$first->id, false);
});

test('historical sessions retain a configuration name without a dead link when it is archived', function () {
    $actor = User::factory()->withDatabaseAccess()->create();
    $this->actingAs($actor);
    $vehicle = Vehicle::factory()->create(['workspace_id' => $actor->workspaces()->firstOrFail()->id, 'name' => 'Archived build kart']);
    $configuration = Configuration::create(['vehicle_id' => $vehicle->id, 'name' => 'Retired configuration', 'status' => 'active']);
    $version = ConfigurationVersion::create(['configuration_id' => $configuration->id, 'version_number' => 1, 'created_by' => $actor->id]);
    $session = Session::create(['vehicle_id' => $vehicle->id, 'configuration_version_id' => $version->id, 'session_type' => 'practice', 'started_at' => now(), 'status' => 'draft', 'created_by' => $actor->id]);
    $configuration->delete();

    $this->get(route('sessions.index', ['record' => $session->id]))
        ->assertOk()
        ->assertSee('Retired configuration')
        ->assertDontSee(route('configurations.index').'#configuration-'.$configuration->id, false);
});
