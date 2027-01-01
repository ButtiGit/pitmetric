<?php

use App\Models\User;
use App\Models\Vehicle;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;

it('saves and reuses only normalized filters for each list', function () {
    $user = User::factory()->withDatabaseAccess()->create();
    $team = $user->workspaces()->firstOrFail();
    $vehicle = Vehicle::factory()->create(['workspace_id' => $team->id]);
    $this->actingAs($user);

    $parameters = ['q' => 'kart', 'filter' => 'active', 'sort' => 'name_desc', 'vehicle_id' => (string) $vehicle->id];
    $this->post(route('workspace.list-preferences.store', ['list' => 'setups.index']), [
        'preset_name' => 'Race setup favorite',
        ...$parameters,
        'record' => 999,
        'page' => 99,
        'redirect' => 'https://example.test',
    ])->assertRedirect(route('setups.index', $parameters));
    $this->get(route('setups.index'))->assertOk()
        ->assertSee('Race setup favorite')
        ->assertSee(route('setups.index', $parameters));
    $this->get(route('garage.index'))->assertOk()->assertDontSee('Race setup favorite');

    $this->post(route('workspace.list-preferences.store', ['list' => 'garage.index']), [
        'preset_name' => 'Safe preset',
        'filter' => 'invalid',
        'sort' => 'invalid',
        'vehicle_id' => $vehicle->id,
    ])->assertRedirect(route('garage.index'));
    $this->post(route('workspace.list-preferences.store', ['list' => 'dashboard']), ['preset_name' => 'Invalid'])->assertNotFound();

    $vehicle->delete();
    $this->get(route('setups.index'))->assertOk()->assertSee('Vehicle no longer available')->assertDontSee(route('setups.index', $parameters));
});

it('isolates favorites by team and account and permits personal preferences for viewers', function () {
    $owner = User::factory()->withDatabaseAccess()->create();
    $viewer = User::factory()->withDatabaseAccess()->create();
    $team = $owner->workspaces()->firstOrFail();
    $other = Workspace::factory()->create();
    $other->users()->attach($owner, ['role' => 'owner', 'status' => 'active', 'joined_at' => now()]);
    $team->users()->attach($viewer, ['role' => 'viewer', 'status' => 'active', 'joined_at' => now()]);
    $foreignVehicle = Vehicle::factory()->create(['workspace_id' => $other->id]);
    $store = route('workspace.list-preferences.store', ['list' => 'garage.index']);
    $this->actingAs($owner)->post(route('team.switch', $team));
    $this->post($store, ['preset_name' => 'Owner private preset', 'q' => 'private'])->assertRedirect();
    $preferences = json_decode(DB::table('workspace_user')->where('workspace_id', $team->id)->where('user_id', $owner->id)->value('list_filter_presets'), true);
    $delete = route('workspace.list-preferences.destroy', ['list' => 'garage.index', 'preset' => $preferences['garage.index'][0]['id']]);
    $this->post(route('workspace.list-preferences.store', ['list' => 'setups.index']), ['preset_name' => 'Foreign', 'vehicle_id' => $foreignVehicle->id])->assertNotFound();

    $this->post(route('team.switch', $other));
    $this->get(route('garage.index'))->assertOk()->assertDontSee('Owner private preset');
    $this->delete($delete)->assertNotFound();

    $this->actingAs($viewer)->post(route('team.switch', $team));
    $this->get(route('garage.index'))->assertOk()->assertDontSee('Owner private preset')->assertSee('Save current filters');
    $this->delete($delete)->assertNotFound();
    $this->post($store, ['preset_name' => 'Viewer private preset'])->assertRedirect();
    $this->get(route('garage.index'))->assertOk()->assertSee('Viewer private preset');

    $this->actingAs($owner)->post(route('team.switch', $team));
    $this->get(route('garage.index'))->assertOk()->assertSee('Owner private preset')->assertDontSee('Viewer private preset');
    $this->delete($delete)->assertRedirect(route('garage.index'));
    $this->get(route('garage.index'))->assertOk()->assertDontSee('Owner private preset');
});

it('validates favorite names and limits personal presets without overwriting existing ones', function () {
    $user = User::factory()->withDatabaseAccess()->create();
    $this->actingAs($user);
    $store = route('workspace.list-preferences.store', ['list' => 'components.index']);
    $this->post($store, ['preset_name' => ''])->assertSessionHasErrors('preset_name');
    $this->post($store, ['preset_name' => str_repeat('a', 51)])->assertSessionHasErrors('preset_name');
    $this->post($store, ['preset_name' => 'Engine', 'q' => 'original'])->assertRedirect();
    $this->post($store, ['preset_name' => 'engine', 'q' => 'overwrite'])->assertSessionHasErrors('preset_name');
    foreach (range(2, 10) as $number) {
        $this->post($store, ['preset_name' => 'Favorite '.$number])->assertRedirect();
    }
    $this->post($store, ['preset_name' => 'Too many'])->assertSessionHasErrors('preset_name');
    $this->get(route('components.index'))->assertOk()->assertSee(route('components.index', ['q' => 'original']))->assertDontSee('>Too many<', false);
});

it('rejects preference writes without active database access or active membership', function () {
    $user = User::factory()->withDatabaseAccess()->create();
    $demo = User::factory()->create();
    $store = route('workspace.list-preferences.store', ['list' => 'garage.index']);
    $this->actingAs($demo)->post($store, ['preset_name' => 'Demo'])->assertForbidden();
    $user->workspaces()->updateExistingPivot($user->workspaces()->firstOrFail()->id, ['status' => 'suspended']);
    $this->actingAs($user)->post($store, ['preset_name' => 'Suspended'])->assertForbidden();
});
