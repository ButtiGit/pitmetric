<?php

use App\Models\User;
use App\Services\WorkspaceRoleGuide;

test('the dashboard guide and contextual help match the active workspace role', function (string $role, string $step, bool $canWrite, bool $canManage) {
    $owner = User::factory()->withDatabaseAccess()->create();
    $team = $owner->workspaces()->firstOrFail();
    $member = $role === 'owner' ? $owner : User::factory()->withDatabaseAccess()->create();

    if ($role !== 'owner') {
        $team->users()->attach($member, ['role' => $role, 'status' => 'active', 'joined_at' => now()]);
    }

    $this->actingAs($member)->post(route('team.switch', $team));
    $dashboard = $this->get(route('dashboard'))
        ->assertOk()
        ->assertSee('data-pm-role-guide="'.$role.'"', false)
        ->assertSee('data-pm-role-step="'.$step.'"', false);

    if ($canManage) {
        $dashboard->assertSee('data-pm-role-step="configure_team"', false);
    } else {
        $dashboard->assertDontSee('data-pm-role-step="configure_team"', false)
            ->assertDontSee('data-pm-role-step="review_readiness"', false)
            ->assertDontSee('data-pm-role-step="assign_tasks"', false);
    }

    $garage = $this->get(route('garage.index'))->assertOk()
        ->assertSee('data-pm-context-documentation', false)
        ->assertSee('Filter the vehicle list by name or status');
    $teamPage = $this->get(route('team.index'))->assertOk();

    if ($canWrite) {
        $garage->assertSee('data-pm-context-write-help', false)
            ->assertDontSee('data-pm-context-read-only', false);
    } else {
        $garage->assertSee('data-pm-context-read-only', false)
            ->assertDontSee('data-pm-context-write-help', false);
        $dashboard->assertDontSee('data-pm-role-step="record_session"', false)
            ->assertDontSee('data-pm-role-step="register_vehicle"', false)
            ->assertDontSee('data-pm-role-step="prepare_build"', false);
    }

    if ($canManage) {
        $teamPage->assertSee('data-pm-context-manage-help', false);
    } else {
        $teamPage->assertDontSee('data-pm-context-manage-help', false);
        $this->get(route('control-center.index'))->assertForbidden();
    }
})->with([
    ['owner', 'review_readiness', true, true],
    ['manager', 'assign_tasks', true, true],
    ['mechanic_engineer', 'prepare_setup', true, false],
    ['driver', 'review_timing', false, false],
    ['viewer', 'review_maintenance', false, false],
]);

test('role guidance changes with the selected workspace and follows the locale', function () {
    $owner = User::factory()->withDatabaseAccess()->create();
    $member = User::factory()->withDatabaseAccess()->create();
    $team = $owner->workspaces()->firstOrFail();
    $personal = $member->workspaces()->firstOrFail();
    $team->users()->attach($member, ['role' => 'driver', 'status' => 'active', 'joined_at' => now()]);

    $this->actingAs($member)->withCookie('pitmetric_locale', 'it')->post(route('team.switch', $personal));
    $this->get(route('dashboard'))->assertOk()
        ->assertSee('data-pm-role-guide="owner"', false)
        ->assertSee('Il tuo percorso guidato — Proprietario');

    $this->post(route('team.switch', $team));
    $this->get(route('dashboard'))->assertOk()
        ->assertSee('Il tuo percorso guidato — Pilota')
        ->assertDontSee('data-pm-role-step="configure_team"', false)
        ->assertSee('data-pm-role-step="review_timing"', false);

    $this->get(route('sessions.index'))->assertOk()
        ->assertSee('Come usare questa pagina')
        ->assertSee('Filtra le sessioni per mezzo')
        ->assertSee('data-pm-context-read-only', false)
        ->assertDontSee('data-pm-context-write-help', false);

    $this->post(route('team.switch', $personal));
    $this->get(route('dashboard'))->assertOk()
        ->assertSee('data-pm-role-guide="owner"', false);
});

test('demo users get contextual documentation without real team procedures', function () {
    $demo = User::factory()->create();

    $this->actingAs($demo)->get(route('dashboard'))->assertOk()
        ->assertDontSee('data-pm-role-guide=', false);
    $this->get(route('garage.index'))->assertOk()
        ->assertSee('data-pm-context-demo', false)
        ->assertDontSee('data-pm-context-write-help', false)
        ->assertDontSee('data-pm-context-manage-help', false);
});

test('guidance omits modules whose database foundations are unavailable', function () {
    $guide = new WorkspaceRoleGuide;
    $owner = $guide->forRole('owner', false, false, false);
    expect(array_column($owner['steps'], 'route'))->toBe(['garage.index', 'configurations.index']);
    $driver = $guide->forRole('driver', false, false, false);
    expect(array_column($driver['steps'], 'route'))->toBe(['garage.index'])
        ->and($guide->forRole(null, true, true, true))->toBeNull()
        ->and($guide->forRole('unknown', true, true, true))->toBeNull();
});

test('all supported contextual instructions have matching Italian and English content', function () {
    $english = require lang_path('en/context-guide.php');
    $italian = require lang_path('it/context-guide.php');
    $help = require lang_path('en/help.php');

    $englishContexts = array_keys($english['pages']);
    $italianContexts = array_keys($italian['pages']);
    $helpContexts = array_keys($help['pages']);
    sort($englishContexts);
    sort($italianContexts);
    sort($helpContexts);

    expect($englishContexts)->toBe($italianContexts)
        ->and($englishContexts)->toBe($helpContexts);

    foreach ($english['pages'] as $context => $documentation) {
        expect(array_keys($documentation))->toBe(array_keys($italian['pages'][$context]))
            ->and($documentation['steps'])->not->toBeEmpty()
            ->and($italian['pages'][$context]['steps'])->not->toBeEmpty();
    }
});
