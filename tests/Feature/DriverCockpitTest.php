<?php

use App\Models\Component;
use App\Models\ComponentInstallation;
use App\Models\ComponentType;
use App\Models\Configuration;
use App\Models\ContractChange;
use App\Models\Driver;
use App\Models\SeasonContract;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Workspace;
use App\Services\CreateConfigurationVersionService;
use App\Services\WorkspaceContext;

function cockpitOwner(): User
{
    $user = User::factory()->withDatabaseAccess()->create();
    test()->actingAs($user);

    return $user;
}

test('the cockpit selects a current contract and displays the actual kart assembly without exposing other drivers', function () {
    $user = cockpitOwner();
    $this->travelTo(now()->setDate(2027, 6, 1));
    $driver = Driver::create(['display_name' => 'Cockpit Pilot', 'racing_number' => '07']);
    $kart = Vehicle::factory()->create(['workspace_id' => app(WorkspaceContext::class)->personal($user)->id, 'category' => 'kart', 'status' => 'active', 'name' => 'Cockpit Kart']);
    $old = SeasonContract::factory()->create(['driver_id' => $driver->id, 'vehicle_id' => $kart->id, 'starts_on' => '2025-01-01', 'ends_on' => '2025-12-31', 'season' => 'Historical season']);
    $current = SeasonContract::factory()->create(['driver_id' => $driver->id, 'vehicle_id' => $kart->id, 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31', 'season' => 'Current season']);
    SeasonContract::factory()->create(['driver_id' => $driver->id, 'vehicle_id' => $kart->id, 'starts_on' => '2028-01-01', 'ends_on' => '2028-12-31', 'season' => 'Future season']);
    $type = ComponentType::create(['name' => 'Cockpit engine type']);
    $part = Component::create(['name' => 'Cockpit engine', 'component_type_id' => $type->id, 'status' => 'active']);
    $removed = Component::create(['name' => 'Previously removed motor', 'component_type_id' => $type->id, 'status' => 'active']);
    ComponentInstallation::create(['vehicle_id' => $kart->id, 'component_id' => $part->id, 'created_by' => $user->id, 'installed_at' => '2027-01-01']);
    ComponentInstallation::create(['vehicle_id' => $kart->id, 'component_id' => $removed->id, 'created_by' => $user->id, 'installed_at' => '2026-01-01', 'removed_at' => '2026-12-31']);
    $configuration = Configuration::create(['vehicle_id' => $kart->id, 'name' => 'Cockpit configuration', 'status' => 'active']);
    app(CreateConfigurationVersionService::class)->create($configuration, $user, [$part->id]);
    $other = Driver::create(['display_name' => 'Different Driver']);
    $otherContract = SeasonContract::factory()->create(['driver_id' => $other->id]);

    $this->get(route('drivers.cockpit', ['q' => '07']))->assertOk()->assertSee('Cockpit Pilot')->assertDontSee('Different Driver');
    $this->get(route('drivers.cockpit', ['q' => '%']))->assertOk()->assertDontSee('Cockpit Pilot');
    $this->get(route('drivers.cockpit', ['driver_id' => $driver->id]))->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertViewHas('contract', fn (SeasonContract $contract) => $contract->id === $current->id)
        ->assertViewHas('next', 'linked')
        ->assertSee('Cockpit engine')->assertSee('Cockpit configuration')->assertDontSee('Previously removed motor');
    $this->get(route('drivers.cockpit', ['driver_id' => $driver->id, 'contract_id' => $old->id]))
        ->assertOk()->assertViewHas('period', 'expired')->assertViewHas('next', 'review_contract');
    $this->get(route('drivers.cockpit', ['driver_id' => $driver->id, 'contract_id' => $otherContract->id]))->assertNotFound();
    $part->update(['status' => 'inactive']);
    $this->get(route('drivers.cockpit', ['driver_id' => $driver->id]))->assertOk()->assertViewHas('next', 'review_parts');
});

test('contextual driver creation reuses the same registration policy and rejects duplicates and archived identity', function () {
    cockpitOwner();
    $data = ['display_name' => '  Alex   Example ', 'racing_number' => '0', 'licence_reference' => 'LIC-121', 'from_cockpit' => true];
    $this->post(route('drivers.store'), $data)->assertRedirect();
    $driver = Driver::query()->sole();
    expect($driver->display_name)->toBe('Alex Example')->and($driver->racing_number)->toBe('0');
    $this->postJson(route('drivers.store'), [...$data, 'display_name' => 'alex example', 'licence_reference' => 'lic-121'])
        ->assertUnprocessable()->assertJsonValidationErrors('display_name');
    $driver->delete();
    $this->get(route('drivers.cockpit', ['driver_id' => $driver->id]))->assertOk()->assertViewHas('next', 'inactive_driver');
    $this->postJson(route('drivers.store'), $data)->assertUnprocessable()->assertJsonValidationErrors('display_name');
    expect(Driver::withTrashed()->count())->toBe(1);
});

test('contextual contract creation is atomic and rejects overlaps negative quantities and foreign karts', function () {
    $user = cockpitOwner();
    $driver = Driver::create(['display_name' => 'New Cockpit Driver', 'status' => 'active']);
    $kart = Vehicle::factory()->create(['workspace_id' => app(WorkspaceContext::class)->personal($user)->id, 'category' => 'kart', 'status' => 'active']);
    $foreign = Vehicle::factory()->create(['workspace_id' => Workspace::factory()->create()->id, 'category' => 'kart', 'status' => 'active']);
    $payload = ['driver_id' => $driver->id, 'vehicle_id' => $kart->id, 'season' => '2027', 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31', 'initial_races' => 3, 'from_cockpit' => true];

    $this->postJson(route('contracts.store'), [...$payload, 'vehicle_id' => $foreign->id])->assertNotFound();
    $this->postJson(route('contracts.store'), [...$payload, 'initial_races' => -1])->assertUnprocessable();
    expect(SeasonContract::count())->toBe(0);
    $this->post(route('contracts.store'), $payload)->assertRedirect();
    $contract = SeasonContract::query()->sole();
    expect($contract->driver_id)->toBe($driver->id)->and($contract->created_by)->toBe($user->id);
    $this->get(route('drivers.cockpit', ['driver_id' => $driver->id, 'contract_id' => $contract->id]))->assertOk()->assertSee($kart->name);
    $this->postJson(route('contracts.store'), $payload)->assertUnprocessable();
    expect(SeasonContract::count())->toBe(1)->and(ContractChange::count())->toBe(1);
});

test('cockpit search and direct IDs remain scoped to the current team and viewers cannot create records', function () {
    $owner = cockpitOwner();
    $workspace = app(WorkspaceContext::class)->personal($owner);
    $contract = SeasonContract::factory()->create();
    $viewer = User::factory()->withDatabaseAccess()->create();
    $this->actingAs($viewer);
    $this->get(route('drivers.cockpit', ['driver_id' => $contract->driver_id]))->assertNotFound();
    $this->get(route('drivers.cockpit', ['contract_id' => $contract->id]))->assertNotFound();
    $this->get(route('drivers.cockpit'))->assertOk()->assertViewHas('drivers', fn ($drivers) => $drivers->total() === 0);
    $viewer->workspaces()->attach($workspace->id, ['role' => 'viewer', 'status' => 'active']);
    app(WorkspaceContext::class)->select($viewer, $workspace);
    $this->get(route('drivers.cockpit', ['driver_id' => $contract->driver_id]))->assertOk()
        ->assertDontSee('id="cockpit-create-contract"', false);
    $this->get(route('drivers.cockpit'))->assertOk()->assertDontSee('id="cockpit-create-driver"', false);
    $this->postJson(route('drivers.store'), ['display_name' => 'Denied', 'from_cockpit' => true])->assertForbidden();
    $this->postJson(route('contracts.store'), ['from_cockpit' => true])->assertForbidden();
});
