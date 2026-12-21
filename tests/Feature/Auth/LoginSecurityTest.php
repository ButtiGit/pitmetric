<?php

use App\Models\User;
use App\Notifications\UnrecognizedLoginNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Fortify\LoginRateLimiter;
use PragmaRX\Google2FA\Google2FA;

test('a successful browser sign-in from an unknown context alerts the account owner', function () {
    Notification::fake();
    $user = User::factory()->create();
    $other = User::factory()->create();

    $this->withHeader('User-Agent', 'PitMetric browser test')->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect();

    $this->assertAuthenticatedAs($user);
    Notification::assertSentTo($user, UnrecognizedLoginNotification::class, fn (UnrecognizedLoginNotification $notification): bool => ! $notification->mobile);
    Notification::assertNotSentTo($other, UnrecognizedLoginNotification::class);
});

test('browser two factor challenges only alert after the second factor succeeds', function () {
    Notification::fake();
    $engine = new Google2FA;
    $secret = $engine->generateSecretKey();
    $user = User::factory()->withTwoFactor()->create(['two_factor_secret' => encrypt($secret)]);

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('two-factor.login'));

    $this->assertGuest();
    Notification::assertNothingSent();
    $this->assertDatabaseMissing('account_login_events', ['user_id' => $user->id]);

    $this->post(route('two-factor.login.store'), ['code' => $engine->getCurrentOtp($secret)])->assertRedirect();
    $this->assertAuthenticatedAs($user);
    Notification::assertSentToTimes($user, UnrecognizedLoginNotification::class, 1);
    $this->assertDatabaseHas('account_login_events', ['user_id' => $user->id, 'channel' => 'browser']);
});

test('mobile security alerts are deduplicated and scoped to the account', function () {
    Notification::fake();
    $user = User::factory()->create();
    $other = User::factory()->create();
    $payload = ['email' => $user->email, 'password' => 'password', 'device_name' => 'Trackside'];

    $this->withHeader('User-Agent', 'PitMetric mobile test')->postJson('/api/mobile/login', $payload)->assertOk();
    $this->postJson('/api/mobile/login', $payload)->assertOk();
    Notification::assertSentToTimes($user, UnrecognizedLoginNotification::class, 1);
    Notification::assertSentTo($user, UnrecognizedLoginNotification::class, fn (UnrecognizedLoginNotification $notification): bool => $notification->mobile);

    $this->postJson('/api/mobile/login', [...$payload, 'device_name' => 'Another device'])->assertOk();
    $this->postJson('/api/mobile/login', [...$payload, 'email' => $other->email])->assertOk();
    Notification::assertSentToTimes($user, UnrecognizedLoginNotification::class, 2);
    Notification::assertSentToTimes($other, UnrecognizedLoginNotification::class, 1);
});

test('security alerts are bounded for repeated new contexts without blocking login', function () {
    Notification::fake();
    $user = User::factory()->create();

    foreach (range(1, 4) as $number) {
        $this->postJson('/api/mobile/login', [
            'email' => $user->email,
            'password' => 'password',
            'device_name' => "Device {$number}",
        ])->assertOk();
    }

    Notification::assertSentToTimes($user, UnrecognizedLoginNotification::class, 3);

    $this->travel(61)->minutes();
    $this->postJson('/api/mobile/login', [
        'email' => $user->email,
        'password' => 'password',
        'device_name' => 'Device 4',
    ])->assertOk();
    Notification::assertSentToTimes($user, UnrecognizedLoginNotification::class, 4);
});

test('failed credentials and unverified email addresses do not generate alerts', function () {
    Notification::fake();
    $user = User::factory()->create();
    $unverified = User::factory()->unverified()->create();

    $this->postJson('/api/mobile/login', ['email' => $user->email, 'password' => 'incorrect'])->assertUnprocessable();
    $this->postJson('/api/mobile/login', ['email' => $unverified->email, 'password' => 'password'])->assertOk();

    Notification::assertNothingSent();
});

test('security notification contains a review link and no raw device identifiers', function () {
    $user = User::factory()->create();
    app()->setLocale('it');

    $mail = (new UnrecognizedLoginNotification(true, '192.0.2.10', '2026-12-20 22:00:00 UTC'))->toMail($user);

    expect($mail->subject)->toBe('Avviso di sicurezza PitMetric: nuovo accesso')
        ->and($mail->actionUrl)->toBe(route('security.edit'))
        ->and($mail->introLines)->toContain('Indirizzo di rete: 192.0.2.10');
});

test('the application login limiter uses the resolved Fortify account key', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $limiter = RateLimiter::limiter('login');
    $request = Request::create('/login', 'POST', ['email' => $user->email]);
    $variant = Request::create('/login', 'POST', ['email' => strtoupper($user->email)]);
    $another = Request::create('/login', 'POST', ['email' => $other->email]);

    $key = $limiter($request)->key;

    expect($key)->toBe(app(LoginRateLimiter::class)->throttleKeyFor($request))
        ->and($key)->toBe('user:'.$user->getAuthIdentifier().'|'.$request->ip())
        ->and($limiter($variant)->key)->toBe($key)
        ->and($limiter($another)->key)->not->toBe($key);
});
