<?php

use App\Models\Circuit;
use App\Models\Configuration;
use App\Models\ConfigurationVersion;
use App\Models\EventTask;
use App\Models\RaceEvent;
use App\Models\Session;
use App\Models\User;
use App\Models\Vehicle;

it('returns only records in the active workspace and ignores caller supplied workspace ids', function () {
    $actor = User::factory()->withDatabaseAccess()->create();
    $foreignOwner = User::factory()->withDatabaseAccess()->create();
    $workspace = $actor->workspaces()->firstOrFail();
    $foreign = $foreignOwner->workspaces()->firstOrFail();

    $own = Vehicle::factory()->create(['workspace_id' => $workspace->id, 'name' => 'Search Needle Own']);
    Vehicle::factory()->create(['workspace_id' => $foreign->id, 'name' => 'Search Needle Foreign']);
    Vehicle::factory()->create(['workspace_id' => $workspace->id, 'name' => 'Search Needle Archived'])->delete();

    $this->actingAs($actor);
    $circuit = Circuit::create(['name' => 'Search Needle Circuit', 'country' => 'Italy']);

    $response = $this->getJson(route('workspace.search', ['q' => 'sEaRcH nEeDlE', 'workspace_id' => $foreign->id]))
        ->assertOk()
        ->assertJsonCount(2, 'results')
        ->assertJsonFragment(['label' => $own->name, 'url' => route('garage.index', [], false).'#vehicle-'.$own->id])
        ->assertJsonFragment(['label' => $circuit->name, 'url' => route('circuits.index', [], false).'#circuit-'.$circuit->id])
        ->assertJsonMissing(['label' => 'Search Needle Foreign'])
        ->assertJsonMissing(['label' => 'Search Needle Archived']);

    expect($response->headers->get('Cache-Control'))->toContain('no-store');
});

it('treats wildcard characters and SQL syntax as literal search text and caps each group', function () {
    $actor = User::factory()->withDatabaseAccess()->create();
    $workspace = $actor->workspaces()->firstOrFail();
    Vehicle::factory()->create(['workspace_id' => $workspace->id, 'name' => 'Literal %_ kart']);
    Vehicle::factory()->create(['workspace_id' => $workspace->id, 'name' => 'Literal AB kart']);
    Vehicle::factory()->count(7)->create(['workspace_id' => $workspace->id, 'name' => 'Limit match']);

    $this->actingAs($actor)
        ->getJson(route('workspace.search', ['q' => '%_']))
        ->assertOk()
        ->assertJsonCount(1, 'results')
        ->assertJsonPath('results.0.label', 'Literal %_ kart');

    $this->getJson(route('workspace.search', ['q' => "' OR 1=1 --"]))
        ->assertOk()
        ->assertJsonCount(0, 'results');

    $this->getJson(route('workspace.search', ['q' => 'Limit match']))
        ->assertOk()
        ->assertJsonCount(5, 'results');
});

it('requires an authenticated eligible account and validates search input', function () {
    $this->getJson(route('workspace.search', ['q' => 'kart']))->assertUnauthorized();

    $this->actingAs(User::factory()->create())
        ->getJson(route('workspace.search', ['q' => 'kart']))->assertForbidden();

    $this->actingAs(User::factory()->withDatabaseAccess()->create())
        ->getJson(route('workspace.search', ['q' => 'x']))->assertUnprocessable();
    $this->getJson(route('workspace.search', ['q' => str_repeat('a', 101)]))->assertUnprocessable();
    $this->getJson(route('workspace.search', ['q' => ['x', 'y']]))->assertUnprocessable();
});

it('follows team switches and respects read only or suspended membership', function () {
    $actor = User::factory()->withDatabaseAccess()->create();
    $owner = User::factory()->withDatabaseAccess()->create();
    $personal = $actor->workspaces()->firstOrFail();
    $team = $owner->workspaces()->firstOrFail();
    $team->users()->attach($actor, ['role' => 'viewer', 'status' => 'active', 'joined_at' => now()]);

    Vehicle::factory()->create(['workspace_id' => $personal->id, 'name' => 'Search Switch Personal']);
    Vehicle::factory()->create(['workspace_id' => $team->id, 'name' => 'Search Switch Team']);

    $this->actingAs($actor)->from(route('garage.index'))->post(route('team.switch', $team))->assertRedirect(route('garage.index'));
    $this->getJson(route('workspace.search', ['q' => 'Search Switch']))
        ->assertOk()
        ->assertJsonCount(1, 'results')
        ->assertJsonPath('results.0.label', 'Search Switch Team');

    $this->from(route('garage.index'))->post(route('team.switch', $personal))->assertRedirect(route('garage.index'));
    $this->getJson(route('workspace.search', ['q' => 'Search Switch']))
        ->assertOk()
        ->assertJsonCount(1, 'results')
        ->assertJsonPath('results.0.label', 'Search Switch Personal');

    $suspended = User::factory()->create(['email' => 'search-suspended@example.test']);
    config(['pitmetric.update_editor_emails' => [$suspended->email]]);
    $team->users()->attach($suspended, ['role' => 'manager', 'status' => 'suspended', 'joined_at' => now()]);
    $this->actingAs($suspended)->getJson(route('workspace.search', ['q' => 'Search Switch']))->assertForbidden();
});

it('links to exact task and session records instead of an unrelated page of results', function () {
    $actor = User::factory()->withDatabaseAccess()->create();
    $this->actingAs($actor);
    $vehicle = Vehicle::factory()->create(['workspace_id' => $actor->workspaces()->firstOrFail()->id, 'name' => 'Linking kart']);
    $configuration = Configuration::create(['vehicle_id' => $vehicle->id, 'name' => 'Linking config', 'status' => 'active']);
    $version = ConfigurationVersion::create(['configuration_id' => $configuration->id, 'version_number' => 1, 'created_by' => $actor->id]);
    $event = RaceEvent::create(['name' => 'Linking event', 'start_date' => today(), 'end_date' => today(), 'status' => 'planned', 'created_by' => $actor->id]);
    $task = EventTask::create(['event_id' => $event->id, 'title' => 'Unique searchable task', 'priority' => 'normal', 'status' => 'in_progress', 'created_by' => $actor->id]);
    $otherTask = EventTask::create(['event_id' => $event->id, 'title' => 'Other task', 'priority' => 'normal', 'status' => 'in_progress', 'created_by' => $actor->id]);
    $session = Session::create(['vehicle_id' => $vehicle->id, 'configuration_version_id' => $version->id, 'session_type' => 'practice', 'started_at' => now(), 'status' => 'draft', 'created_by' => $actor->id, 'notes' => 'Unique searchable session']);
    $otherSession = Session::create(['vehicle_id' => $vehicle->id, 'configuration_version_id' => $version->id, 'session_type' => 'practice', 'started_at' => now()->addMinute(), 'status' => 'draft', 'created_by' => $actor->id]);

    $taskUrl = route('tasks.index', ['record' => $task->id, 'bucket' => 'in_progress'], false);
    $sessionUrl = route('sessions.index', ['record' => $session->id], false);
    $this->getJson(route('workspace.search', ['q' => 'Unique searchable']))
        ->assertOk()
        ->assertJsonCount(2, 'results')
        ->assertJsonFragment(['url' => $taskUrl.'#team-task-'.$task->id])
        ->assertJsonFragment(['url' => $sessionUrl.'#session-'.$session->id]);

    $this->get($taskUrl)->assertOk()->assertSee('id="team-task-'.$task->id.'"', false)->assertDontSee('id="team-task-'.$otherTask->id.'"', false);
    $this->get($sessionUrl)->assertOk()->assertSee('id="session-'.$session->id.'"', false)->assertDontSee('id="session-'.$otherSession->id.'"', false);
});
