<?php

use App\Models\User;

beforeEach(function () {
    config()->set('pitmetric.update_editor_emails', ['design-editor@pitmetric.test']);
});

test('the design system catalogue is available only to Studio editors', function () {
    $ordinary = User::factory()->create(['database_access_enabled' => false]);
    $editor = User::factory()->create(['email' => 'design-editor@pitmetric.test']);

    $this->get(route('studio.design-system'))->assertRedirect(route('login'));

    $this->actingAs($ordinary)->get(route('studio.design-system'))->assertForbidden();
    $this->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee(route('studio.design-system'))
        ->assertDontSee('data-pm-nav-route="pit-mode.index"', false)
        ->assertDontSee('data-pm-nav-route="follow-ups.index"', false)
        ->assertDontSee('data-pm-nav-route="telemetry.index"', false)
        ->assertDontSee('data-pm-nav-route="contracts.index"', false);

    $this->actingAs($editor)->get(route('studio.design-system'))
        ->assertOk()
        ->assertSee('data-pm-design-system', false)
        ->assertSee('data-pm-ds-token="--pm-brand"', false)
        ->assertSee('data-pitmetric-component="metric-card"', false)
        ->assertSee('data-pitmetric-component="status-badge"', false)
        ->assertSee('data-pm-crud-dialog', false)
        ->assertSee('data-pm-nav-route="follow-ups.index"', false);
});

test('read-only team members see alerts but not Pit Mode write actions in shared navigation', function () {
    $owner = User::factory()->withDatabaseAccess()->create();
    $viewer = User::factory()->withDatabaseAccess()->create();
    $viewer->workspaces()->detach();
    $owner->workspaces()->firstOrFail()->users()->attach($viewer, ['role' => 'viewer', 'status' => 'active', 'joined_at' => now()]);

    $this->actingAs($viewer)->get(route('sessions.index'))
        ->assertOk()
        ->assertSee('data-pm-nav-route="follow-ups.index"', false)
        ->assertSee('data-pm-nav-route="telemetry.index"', false)
        ->assertDontSee('data-pm-nav-route="pit-mode.index"', false)
        ->assertDontSee('data-pm-nav-route="control-center.index"', false);
    $this->get(route('pit-mode.index'))->assertForbidden();
});
