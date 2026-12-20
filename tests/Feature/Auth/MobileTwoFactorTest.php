<?php

use App\Models\MobileAccessToken;
use App\Models\User;
use App\Notifications\UnrecognizedLoginNotification;
use Illuminate\Support\Facades\Notification;
use Laravel\Fortify\Actions\ConfirmTwoFactorAuthentication;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use PragmaRX\Google2FA\Google2FA;

test('mobile two factor authentication refuses missing invalid and replayed codes', function () {
    Notification::fake();
    $engine = new Google2FA;
    $secret = $engine->generateSecretKey();
    $user = User::factory()->withTwoFactor()->create(['two_factor_secret' => encrypt($secret)]);
    $payload = ['email' => $user->email, 'password' => 'password'];
    $invalidCode = '000000';

    while ($engine->verifyKey($secret, $invalidCode)) {
        $invalidCode = str_pad((string) ((int) $invalidCode + 1), 6, '0', STR_PAD_LEFT);
    }

    $this->postJson('/api/mobile/login', $payload)->assertUnprocessable()->assertJsonPath('two_factor_required', true)->assertJsonMissingPath('token');
    $this->postJson('/api/mobile/login', [...$payload, 'two_factor_code' => $invalidCode])->assertUnprocessable()->assertJsonPath('two_factor_required', true)->assertJsonMissingPath('token');

    $code = $engine->getCurrentOtp($secret);
    $this->postJson('/api/mobile/login', [...$payload, 'password' => 'incorrect', 'two_factor_code' => $code])->assertUnprocessable()->assertJsonMissingPath('two_factor_required');
    expect(MobileAccessToken::query()->where('user_id', $user->id)->count())->toBe(0);
    Notification::assertNothingSent();

    $token = $this->postJson('/api/mobile/login', [...$payload, 'two_factor_code' => $code])->assertOk()->json('token');
    $this->assertGuest();
    $this->withToken($token)->getJson('/api/mobile/me')->assertOk()->assertJsonPath('session.user.email', $user->email);
    $this->postJson('/api/mobile/login', [...$payload, 'two_factor_code' => $code])->assertUnprocessable()->assertJsonMissingPath('token');
    expect(MobileAccessToken::query()->where('user_id', $user->id)->count())->toBe(1);
    Notification::assertSentToTimes($user, UnrecognizedLoginNotification::class, 1);
});

test('mobile two factor attempts are limited per account even across networks', function () {
    Notification::fake();
    $user = User::factory()->withTwoFactor()->create();
    $other = User::factory()->withTwoFactor()->create();
    $provider = Mockery::mock(TwoFactorAuthenticationProvider::class);
    $provider->shouldReceive('verify')->times(5)->andReturn(false);
    $provider->shouldReceive('verify')->once()->andReturn(true);
    app()->instance(TwoFactorAuthenticationProvider::class, $provider);

    $payload = ['email' => $user->email, 'password' => 'password', 'two_factor_code' => '111111'];

    foreach (range(1, 5) as $number) {
        $this->withServerVariables(['REMOTE_ADDR' => "192.0.2.{$number}"])
            ->postJson('/api/mobile/login', $payload)->assertUnprocessable();
    }

    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.6'])->postJson('/api/mobile/login', $payload)
        ->assertTooManyRequests()->assertHeader('Retry-After')->assertJsonPath('two_factor_required', true)->assertJsonMissingPath('token');

    $this->postJson('/api/mobile/login', [...$payload, 'email' => $other->email])->assertOk();
    expect(MobileAccessToken::query()->where('user_id', $user->id)->count())->toBe(0);
    Notification::assertNotSentTo($user, UnrecognizedLoginNotification::class);
});

test('confirming two factor authentication invalidates existing mobile tokens only for that account', function () {
    Notification::fake();
    $engine = new Google2FA;
    $secret = $engine->generateSecretKey();
    $user = User::factory()->withTwoFactor()->create([
        'two_factor_secret' => encrypt($secret),
        'two_factor_confirmed_at' => null,
    ]);
    $other = User::factory()->create();
    $token = $this->postJson('/api/mobile/login', ['email' => $user->email, 'password' => 'password'])->assertOk()->json('token');
    $otherToken = $this->postJson('/api/mobile/login', ['email' => $other->email, 'password' => 'password'])->assertOk()->json('token');

    app(ConfirmTwoFactorAuthentication::class)($user, $engine->getCurrentOtp($secret));

    $this->withToken($token)->getJson('/api/mobile/me')->assertUnauthorized();
    $this->withToken($otherToken)->getJson('/api/mobile/me')->assertOk();
});
