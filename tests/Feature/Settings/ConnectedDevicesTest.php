<?php

use App\Models\MobileAccessToken;
use App\Models\User;
use App\Services\AccountSessionService;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

function connectedDeviceToken(User $user, string $name, string $plainToken): MobileAccessToken
{
    return MobileAccessToken::query()->create([
        'user_id' => $user->getKey(),
        'device_name' => $name,
        'token_hash' => hash('sha256', $plainToken),
    ]);
}

function connectedBrowserSession(User $user, string $id, ?int $lastActivity = null): void
{
    DB::table('sessions')->insert([
        'id' => $id,
        'user_id' => $user->getKey(),
        'ip_address' => '192.0.2.1',
        'user_agent' => 'Mozilla/5.0 (Windows NT 10.0) Chrome/130.0',
        'payload' => '',
        'last_activity' => $lastActivity ?? now()->timestamp,
    ]);
}

test('security settings show only active mobile devices belonging to the signed in account', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    connectedDeviceToken($user, 'Own paddock tablet', 'owner-token');
    connectedDeviceToken($other, 'Other private tablet', 'other-token');
    connectedDeviceToken($user, 'Revoked tablet', 'revoked-token')->forceFill(['revoked_at' => now()])->save();
    connectedDeviceToken($user, 'Expired tablet', 'expired-token')->forceFill(['created_at' => now()->subDays(31)])->save();

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('security.edit'))
        ->assertOk()
        ->assertSee('Own paddock tablet')
        ->assertDontSee('Other private tablet')
        ->assertDontSee('Revoked tablet')
        ->assertDontSee('Expired tablet')
        ->assertDontSee(hash('sha256', 'owner-token'));
});

test('mobile revocation requires a confirmed password and cannot revoke another account token', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $own = connectedDeviceToken($user, 'Own tablet', 'owner-token');
    $foreign = connectedDeviceToken($other, 'Private tablet', 'other-token');

    $this->actingAs($user)
        ->delete(route('security.devices.mobile.destroy', $own->id))
        ->assertRedirect(route('password.confirm'));

    $this->withSession(['auth.password_confirmed_at' => time()])
        ->delete(route('security.devices.mobile.destroy', $foreign->id))
        ->assertNotFound();

    expect($own->fresh()->revoked_at)->toBeNull();
    expect($foreign->fresh()->revoked_at)->toBeNull();
});

test('disconnecting a mobile device invalidates its bearer token', function () {
    $user = User::factory()->create();
    $own = connectedDeviceToken($user, 'Own tablet', 'owner-token');
    $remaining = connectedDeviceToken($user, 'Other own tablet', 'remaining-token');

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->delete(route('security.devices.mobile.destroy', $own->id))
        ->assertRedirect(route('security.edit'));

    expect($own->fresh()->revoked_at)->not->toBeNull();
    expect($remaining->fresh()->revoked_at)->toBeNull();

    $this->withToken('owner-token')->getJson('/api/mobile/me')->assertUnauthorized();
    $this->withToken('remaining-token')->getJson('/api/mobile/me')->assertOk();
});

test('browser inventory is scoped to the account and hides session identifiers', function () {
    config(['session.driver' => 'database', 'session.lifetime' => 120]);
    $user = User::factory()->create();
    $other = User::factory()->create();

    connectedBrowserSession($user, 'current-browser');
    connectedBrowserSession($user, 'other-browser');
    connectedBrowserSession($user, 'expired-browser', now()->subMinutes(121)->timestamp);
    connectedBrowserSession($other, 'foreign-browser');

    $sessions = app(AccountSessionService::class)->browserSessions($user, 'current-browser');

    expect($sessions)->toHaveCount(2);
    expect(array_column($sessions, 'key'))->toContain(hash('sha256', 'other-browser'));
    expect(array_column($sessions, 'key'))->not->toContain(hash('sha256', 'foreign-browser'), hash('sha256', 'expired-browser'));
    expect(collect($sessions)->firstWhere('current', true)['key'])->toBe(hash('sha256', 'current-browser'));
    expect(json_encode($sessions))->not->toContain('current-browser', 'other-browser', 'foreign-browser');
});

test('browser revocation preserves the current session and other accounts', function () {
    config(['session.driver' => 'database']);
    $user = User::factory()->create();
    $other = User::factory()->create();
    $rememberToken = $user->getRememberToken();

    connectedBrowserSession($user, 'current-browser');
    connectedBrowserSession($user, 'other-browser');
    connectedBrowserSession($user, 'third-browser');
    connectedBrowserSession($other, 'foreign-browser');

    $service = app(AccountSessionService::class);
    expect(fn () => $service->revokeBrowserSession($user, hash('sha256', 'current-browser'), 'current-browser'))->toThrow(HttpException::class);
    expect(fn () => $service->revokeBrowserSession($user, hash('sha256', 'foreign-browser'), 'current-browser'))->toThrow(HttpException::class);

    $service->revokeBrowserSession($user, hash('sha256', 'other-browser'), 'current-browser');
    $this->assertDatabaseMissing('sessions', ['id' => 'other-browser']);
    $this->assertDatabaseHas('sessions', ['id' => 'third-browser']);
    expect($user->fresh()->getRememberToken())->not->toBe($rememberToken);

    $service->revokeOtherBrowserSessions($user, 'current-browser');
    $this->assertDatabaseHas('sessions', ['id' => 'current-browser']);
    $this->assertDatabaseHas('sessions', ['id' => 'foreign-browser']);
    $this->assertDatabaseMissing('sessions', ['id' => 'third-browser']);
});

test('browser revocation endpoints are account scoped and require password confirmation', function () {
    config(['session.driver' => 'database']);
    $user = User::factory()->create();
    $other = User::factory()->create();

    connectedBrowserSession($user, 'own-browser');
    connectedBrowserSession($user, 'second-browser');
    connectedBrowserSession($other, 'foreign-browser');

    $this->actingAs($user)
        ->delete(route('security.devices.browsers.destroy', hash('sha256', 'own-browser')))
        ->assertRedirect(route('password.confirm'));

    $this->withSession(['auth.password_confirmed_at' => time()])
        ->delete(route('security.devices.browsers.destroy', hash('sha256', 'foreign-browser')))
        ->assertNotFound();

    $this->delete(route('security.devices.browsers.destroy', hash('sha256', 'own-browser')))
        ->assertRedirect(route('security.edit'));

    $this->delete(route('security.devices.browsers.others'))
        ->assertRedirect(route('security.edit'));

    $this->assertDatabaseMissing('sessions', ['id' => 'own-browser']);
    $this->assertDatabaseMissing('sessions', ['id' => 'second-browser']);
    $this->assertDatabaseHas('sessions', ['id' => 'foreign-browser']);
});

test('browser revocation is unavailable when sessions are not stored in the database', function () {
    config(['session.driver' => 'array']);
    $user = User::factory()->create();
    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->delete(route('security.devices.browsers.others'))
        ->assertConflict();
});

test('disconnecting all mobile devices requires recent confirmation and preserves other accounts', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $first = connectedDeviceToken($user, 'First', 'first-token');
    $second = connectedDeviceToken($user, 'Second', 'second-token');
    $foreign = connectedDeviceToken($other, 'Other', 'foreign-token');

    $this->actingAs($user)->delete(route('security.devices.mobile.all'))->assertRedirect(route('password.confirm'));
    expect($first->fresh()->revoked_at)->toBeNull();

    $this->withSession(['auth.password_confirmed_at' => time()])
        ->delete(route('security.devices.mobile.all'))->assertRedirect(route('security.edit'));

    expect($first->fresh()->revoked_at)->not->toBeNull()
        ->and($second->fresh()->revoked_at)->not->toBeNull()
        ->and($foreign->fresh()->revoked_at)->toBeNull();
    $this->withToken('first-token')->getJson('/api/mobile/me')->assertUnauthorized();
    $this->withToken('foreign-token')->getJson('/api/mobile/me')->assertOk();
});
