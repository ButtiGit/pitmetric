<?php

use App\Models\User;
use App\Services\AccountLoginHistoryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;

test('successful browser and mobile authentication records only minimal own history', function () {
    Notification::fake();
    $user = User::factory()->create();
    $other = User::factory()->create();

    $this->withHeader('User-Agent', 'Mozilla/5.0 (Windows NT 10.0) Chrome/130.0 raw-private-agent')
        ->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect();

    $this->post(route('logout'))->assertRedirect();
    $this->postJson('/api/mobile/login', ['email' => $user->email, 'password' => 'incorrect'])->assertUnprocessable();
    $this->postJson('/api/mobile/login', ['email' => $user->email, 'password' => 'password', 'device_name' => 'PWA'])->assertOk();
    $this->postJson('/api/mobile/login', ['email' => $other->email, 'password' => 'password', 'device_name' => 'ios'])->assertOk();

    $this->assertDatabaseCount('account_login_events', 3);
    $this->assertDatabaseHas('account_login_events', ['user_id' => $user->id, 'channel' => 'browser', 'device_label' => 'Chrome · Windows']);
    $this->assertDatabaseHas('account_login_events', ['user_id' => $user->id, 'channel' => 'mobile', 'device_label' => 'PWA']);
    expect(Schema::hasColumn('account_login_events', 'ip_address'))->toBeFalse()
        ->and(Schema::hasColumn('account_login_events', 'user_agent'))->toBeFalse();

    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('security.edit'))->assertOk()
        ->assertSee('Login history')->assertSee('Chrome · Windows')->assertSee('PWA')
        ->assertDontSee('raw-private-agent');
    $history = app(AccountLoginHistoryService::class)->recent($user);
    expect($history)->toHaveCount(2)->and(array_column($history, 'label'))->not->toContain('iOS');
});

test('history retains a maximum of fifty recent entries and prunes expired records', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    foreach (range(1, 55) as $index) {
        DB::table('account_login_events')->insert(['user_id' => $user->id, 'channel' => 'browser', 'device_label' => 'Browser', 'created_at' => now()->subMinutes($index)]);
    }
    DB::table('account_login_events')->insert(['user_id' => $other->id, 'channel' => 'browser', 'device_label' => 'Old', 'created_at' => now()->subDays(91)]);
    $service = app(AccountLoginHistoryService::class);
    $service->record($user, Request::create('/login'));

    expect(DB::table('account_login_events')->where('user_id', $user->id)->count())->toBe(50)
        ->and($service->recent($other))->toBe([]);
    $this->artisan('pitmetric:prune-login-history')->assertSuccessful();
    expect(DB::table('account_login_events')->where('user_id', $other->id)->exists())->toBeFalse();
    $user->delete();
    expect(DB::table('account_login_events')->count())->toBe(0);
});

test('pending login history migration does not prevent sign in or viewing security settings', function () {
    Notification::fake();
    Schema::drop('account_login_events');
    $user = User::factory()->create();
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])->assertRedirect();
    $this->withSession(['auth.password_confirmed_at' => time()])->get(route('security.edit'))
        ->assertOk()->assertSee('Login history is being activated.');
});
