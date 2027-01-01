<?php

use App\Models\User;
use App\Models\Vehicle;

test('draft scope follows the authorized workspace and is unavailable for viewers', function () {
    $actor = User::factory()->withDatabaseAccess()->create();
    $teamOwner = User::factory()->withDatabaseAccess()->create();
    $personal = $actor->workspaces()->firstOrFail();
    $team = $teamOwner->workspaces()->firstOrFail();
    $team->users()->attach($actor, ['role' => 'mechanic_engineer', 'status' => 'active', 'joined_at' => now()]);

    $this->actingAs($actor)->get(route('garage.index'))->assertOk()
        ->assertSee('data-pm-draft-scope="'.$actor->id.':'.$personal->id.'"', false)
        ->assertSee('data-pm-draft method="POST"', false);

    $this->from(route('garage.index'))->post(route('team.switch', $team))->assertRedirect(route('garage.index'));
    $this->get(route('garage.index'))->assertOk()
        ->assertSee('data-pm-draft-scope="'.$actor->id.':'.$team->id.'"', false)
        ->assertDontSee('data-pm-draft-scope="'.$actor->id.':'.$personal->id.'"', false);

    $team->users()->updateExistingPivot($actor, ['role' => 'viewer']);
    $this->get(route('garage.index'))->assertOk()
        ->assertDontSee('data-pm-draft-scope="'.$actor->id.':'.$team->id.'"', false)
        ->assertDontSee('data-pm-draft method="POST"', false);
    $this->post(route('garage.store'), ['name' => 'Forbidden draft', '_pm_draft_receipt' => str_repeat('a', 32)])->assertForbidden()
        ->assertSessionMissing('pm_draft_receipt');
});

test('only a successful authorized write acknowledges a browser draft', function () {
    $actor = User::factory()->withDatabaseAccess()->create();
    $receipt = str_repeat('ab', 16);
    $this->actingAs($actor)->from(route('garage.index'))
        ->post(route('garage.store'), ['name' => '', 'category' => 'kart', 'status' => 'active', '_pm_draft_receipt' => $receipt])
        ->assertRedirect(route('garage.index'))
        ->assertSessionHasErrors('name')
        ->assertSessionMissing('pm_draft_receipt');

    $this->get(route('garage.index'))->assertOk()->assertDontSee('data-pm-draft-receipt="'.$receipt.'"', false);

    $this->post(route('garage.store'), ['name' => 'Saved draft kart', 'category' => 'kart', 'status' => 'active', '_pm_draft_receipt' => $receipt])
        ->assertRedirect(route('garage.index'))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('pm_draft_receipt', $receipt);

    expect(Vehicle::query()->where('name', 'Saved draft kart')->exists())->toBeTrue();
    $this->get(route('garage.index'))->assertOk()
        ->assertSee('data-pm-draft-receipt="'.$receipt.'"', false);
    $this->get(route('garage.index'))->assertOk()
        ->assertDontSee('data-pm-draft-receipt="'.$receipt.'"', false);
});

test('malformed draft receipts do not interfere with ordinary writes', function () {
    $actor = User::factory()->withDatabaseAccess()->create();
    $this->actingAs($actor)->post(route('garage.store'), [
        'name' => 'Ordinary kart',
        'category' => 'kart',
        'status' => 'active',
        '_pm_draft_receipt' => 'invalid',
    ])->assertRedirect(route('garage.index'))->assertSessionHasNoErrors()
        ->assertSessionMissing('pm_draft_receipt');
});

test('recovery state identifies the failed operation without exposing credentials or internal markers', function () {
    $actor = User::factory()->withDatabaseAccess()->create();

    $this->actingAs($actor)->from(route('garage.index'))->post(route('garage.store'), [
        'name' => 'Keep this name',
        'category' => 'kart',
        'status' => 'active',
        'year' => '1800',
        '_pm_dialog' => 'create-vehicle',
        '_pm_form' => 'POST:/garage:0',
        '_pm_draft_receipt' => str_repeat('a', 32),
        'nested' => ['api_key' => 'private-test-value', 'notes' => 'keep nested input'],
    ])->assertSessionHasErrors('year');

    $this->get(route('garage.index'))->assertOk()
        ->assertSee('POST:/garage:0')
        ->assertSee('Keep this name')
        ->assertSee('keep nested input')
        ->assertDontSee('private-test-value')
        ->assertDontSee(str_repeat('a', 32));
});
