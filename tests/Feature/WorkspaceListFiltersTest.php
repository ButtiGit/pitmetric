<?php

use App\Models\Component;
use App\Models\ComponentType;
use App\Models\Configuration;
use App\Models\ConfigurationVersion;
use App\Models\Expense;
use App\Models\RaceEvent;
use App\Models\Session;
use App\Models\TechnicalSetup;
use App\Models\User;
use App\Models\Vehicle;

test('garage search is literal and isolated and only supported sorts and statuses are applied', function () {
    $owner = User::factory()->withDatabaseAccess()->create();
    $outsider = User::factory()->withDatabaseAccess()->create();
    $workspace = $owner->workspaces()->firstOrFail();
    $first = Vehicle::factory()->create(['workspace_id' => $workspace->id, 'name' => 'Kart 10% A', 'status' => 'active']);
    $second = Vehicle::factory()->create(['workspace_id' => $workspace->id, 'name' => 'Kart 10% Z', 'status' => 'active']);
    Vehicle::factory()->create(['workspace_id' => $workspace->id, 'name' => 'Kart 100', 'status' => 'inactive']);
    Vehicle::factory()->create(['workspace_id' => $outsider->workspaces()->firstOrFail()->id, 'name' => 'Kart 10% foreign', 'status' => 'active']);
    $this->actingAs($owner)->get(route('garage.index', ['q' => 'kart 10%', 'filter' => 'active', 'sort' => 'name_desc']))
        ->assertOk()->assertViewHas('vehicles', fn ($vehicles) => $vehicles->modelKeys() === [$second->id, $first->id])
        ->assertViewHas('totalVehicles', 3);
    $this->get(route('garage.index', ['q' => 'no match']))->assertOk()->assertViewHas('vehicles', fn ($vehicles) => $vehicles->isEmpty());
    $this->get(route('garage.index', ['sort' => 'name;DROP TABLE vehicles', 'filter' => 'unknown', 'q' => ['x']]))
        ->assertOk()->assertViewHas('vehicles', fn ($vehicles) => $vehicles->count() === 3);
});

test('filtering core lists preserves creation context and workspace totals', function () {
    $user = User::factory()->withDatabaseAccess()->create();
    $this->actingAs($user);
    $vehicle = Vehicle::factory()->create(['workspace_id' => $user->workspaces()->firstOrFail()->id, 'name' => 'Red filter kart', 'status' => 'active']);
    $config = Configuration::create(['vehicle_id' => $vehicle->id, 'name' => 'Alpha build', 'status' => 'active']);
    Configuration::create(['vehicle_id' => $vehicle->id, 'name' => 'Beta build', 'status' => 'inactive']);
    $version = ConfigurationVersion::create(['configuration_id' => $config->id, 'version_number' => 1, 'created_by' => $user->id]);
    $setup = TechnicalSetup::create(['vehicle_id' => $vehicle->id, 'name' => 'Alpha setup', 'status' => 'active', 'created_by' => $user->id, 'values' => []]);
    TechnicalSetup::create(['vehicle_id' => $vehicle->id, 'name' => 'Beta setup', 'status' => 'inactive', 'created_by' => $user->id, 'values' => []]);
    $type = ComponentType::create(['name' => 'Test filter type']);
    $part = Component::create(['name' => 'Red filter part', 'component_type_id' => $type->id, 'status' => 'active']);
    $other = Component::create(['name' => 'Blue filter part', 'component_type_id' => $type->id, 'status' => 'active']);
    $event = RaceEvent::create(['name' => 'Alpha weekend', 'start_date' => today(), 'end_date' => today(), 'status' => 'planned', 'created_by' => $user->id]);
    RaceEvent::create(['name' => 'Beta weekend', 'start_date' => today()->addDay(), 'end_date' => today()->addDay(), 'status' => 'completed', 'created_by' => $user->id]);

    $race = Session::create(['vehicle_id' => $vehicle->id, 'configuration_version_id' => $version->id, 'session_type' => 'race', 'started_at' => now()->subDay(), 'completed_laps' => 7, 'status' => 'finalized', 'created_by' => $user->id]);
    Session::create(['vehicle_id' => $vehicle->id, 'configuration_version_id' => $version->id, 'session_type' => 'practice', 'started_at' => now(), 'status' => 'finalized', 'created_by' => $user->id]);

    $small = Expense::create(['amount_cents' => 1000, 'currency' => 'EUR', 'category' => 'fuel', 'description' => 'Fuel first', 'occurred_at' => now(), 'created_by' => $user->id]);
    $large = Expense::create(['amount_cents' => 2500, 'currency' => 'EUR', 'category' => 'fuel', 'description' => 'Fuel second', 'occurred_at' => now(), 'created_by' => $user->id]);
    Expense::create(['amount_cents' => 5000, 'currency' => 'EUR', 'category' => 'tyres', 'description' => 'New tyres', 'occurred_at' => now(), 'created_by' => $user->id]);

    $this->get(route('components.index', ['q' => 'red filter']))->assertOk()
        ->assertViewHas('components', fn ($parts) => $parts->modelKeys() === [$part->id])
        ->assertViewHas('availableComponents', fn ($parts) => $parts->contains($other));
    $this->get(route('configurations.index', ['filter' => 'active', 'q' => 'red filter kart']))->assertOk()
        ->assertViewHas('configurations', fn ($configurations) => $configurations->modelKeys() === [$config->id]);
    $this->get(route('setups.index', ['q' => 'alpha', 'filter' => 'active', 'vehicle_id' => $vehicle->id]))->assertOk()
        ->assertViewHas('setups', fn ($setups) => $setups->modelKeys() === [$setup->id])
        ->assertViewHas('comparisonProfiles', fn ($profiles) => $profiles->count() === 2);
    $this->get(route('sessions.index', ['q' => 'red filter kart', 'filter' => 'race', 'sort' => 'laps_desc']))->assertOk()
        ->assertViewHas('sessions', fn ($sessions) => $sessions->total() === 1 && $sessions->items()[0]->id === $race->id);
    $this->get(route('events.index', ['filter' => 'planned', 'sort' => 'oldest']))->assertOk()
        ->assertViewHas('events', fn ($events) => $events->modelKeys() === [$event->id]);
    $this->get(route('expenses.index', ['filter' => 'fuel', 'q' => 'Fuel', 'sort' => 'amount_desc']))->assertOk()
        ->assertViewHas('expenses', fn ($expenses) => $expenses->modelKeys() === [$large->id, $small->id])
        ->assertViewHas('totalCents', 8500);
});
