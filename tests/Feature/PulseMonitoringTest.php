<?php

use App\Models\User;
use App\Services\PulseSlowQueries;
use App\Services\PulseSlowRequests;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravel\Pulse\Contracts\Storage;
use Laravel\Pulse\Pulse;
use Laravel\Pulse\Recorders;
use Symfony\Component\HttpFoundation\Response;

beforeEach(function () {
    config()->set('pitmetric.update_editor_emails', ['admin@pitmetric.test', 'editor@pitmetric.test']);
    config()->set('pitmetric.backup_admin_emails', ['admin@pitmetric.test']);
});

test('performance monitoring is opt in and excludes sensitive default recorders', function () {
    expect(config('pulse.enabled'))->toBeFalse()
        ->and(config('pulse.recorders.'.Recorders\SlowQueries::class.'.enabled'))->toBeFalse()
        ->and(config('pulse.recorders.'.Recorders\SlowRequests::class.'.enabled'))->toBeFalse();

    foreach ([Recorders\Exceptions::class, Recorders\CacheInteractions::class, Recorders\UserRequests::class, Recorders\UserJobs::class, Recorders\SlowOutgoingRequests::class] as $recorder) {
        expect(config('pulse.recorders.'.$recorder))->toBeNull();
    }

    $pulse = app(Pulse::class);
    $pulse->record('slow_query', 'disabled', 500)->count();
    expect($pulse->ingest())->toBe(0);
});

test('performance dashboard requires verified email editor allowlist confirmed MFA and password', function () {
    $this->get(route('pulse'))->assertRedirect(route('login'));

    $editor = User::factory()->withTwoFactor()->create(['email' => 'editor@pitmetric.test']);
    $this->actingAs($editor)->get(route('pulse'))->assertForbidden();

    $admin = User::factory()->create(['email' => 'admin@pitmetric.test']);
    $this->actingAs($admin)->get(route('pulse'))->assertForbidden();

    $admin->forceFill([
        'two_factor_secret' => encrypt('fixture'),
        'two_factor_confirmed_at' => now(),
        'email_verified_at' => null,
    ])->save();
    $this->actingAs($admin)->get(route('pulse'))->assertRedirect(route('verification.notice'));

    $admin->forceFill(['email_verified_at' => now()])->save();
    $this->actingAs($admin)->get(route('pulse'))->assertRedirect(route('password.confirm'));

    $this->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('pulse'))->assertOk()
        ->assertSee('Laravel Pulse')
        ->assertSee('PULSE_ENABLED=true')
        ->assertHeader('Cache-Control', 'no-store, private');

    $this->get(route('studio.site.index'))->assertOk()->assertSee('Performance (Pulse)');
});

test('a pulse livewire snapshot stops working after administrative access is revoked', function () {
    $admin = User::factory()->withTwoFactor()->create(['email' => 'admin@pitmetric.test']);
    $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()]);
    $page = $this->get(route('pulse'))->assertOk();

    preg_match_all('/wire:snapshot="([^"]+)"/', $page->getContent(), $matches);
    $snapshot = collect($matches[1])->map(fn (string $encoded): string => html_entity_decode($encoded, ENT_QUOTES, 'UTF-8'))
        ->first(fn (string $snapshot): bool => str_contains($snapshot, 'pulse.period-selector'));

    expect($snapshot)->toBeString();

    $payload = ['components' => [[
        'snapshot' => $snapshot,
        'updates' => ['period' => '6_hours'],
        'calls' => [],
    ]]];

    $this->postJson(app('livewire')->getUpdateUri(), $payload, ['X-Livewire' => 'true'])->assertOk();

    $this->withSession(['auth.password_confirmed_at' => time() - 86400])
        ->postJson(app('livewire')->getUpdateUri(), $payload, ['X-Livewire' => 'true'])->assertStatus(423);

    $this->withSession(['auth.password_confirmed_at' => time()]);
    config()->set('pitmetric.backup_admin_emails', []);
    $this->postJson(app('livewire')->getUpdateUri(), $payload, ['X-Livewire' => 'true'])->assertForbidden();
});

test('slow database queries use a keyed fingerprint without SQL or bindings', function () {
    $pulse = app(Pulse::class)->startRecording();
    $recorder = app(PulseSlowQueries::class);

    $sql = "SELECT * FROM users WHERE email = 'private@example.test' AND password = ?";
    $connection = DB::connection();
    $recorder->record(new QueryExecuted($sql, ['secret-password'], 600, $connection));
    $recorder->record(new QueryExecuted($sql, ['other-secret'], 900, $connection));
    $recorder->record(new QueryExecuted($sql, [], 10, $connection));
    $recorder->record(new QueryExecuted('SELECT * FROM pulse_entries', [], 900, $connection));
    $pulse->record('slow_user_request', 'private-user-id')->count();

    expect($pulse->ingest())->toBe(2);

    $entries = DB::table('pulse_entries')->where('type', 'slow_query')->get();
    expect($entries)->toHaveCount(2)
        ->and($entries->pluck('key')->unique())->toHaveCount(1)
        ->and($entries->first()->key)->not->toContain('private@example.test', 'secret-password', 'users', 'SELECT *');
    expect(json_decode($entries->first()->key, true)[0])->toMatch('/^SELECT #[a-f0-9]{20}$/');
    $this->assertDatabaseMissing('pulse_entries', ['type' => 'slow_user_request']);
});

test('slow requests use registered templates and never request URLs or livewire input', function () {
    $pulse = app(Pulse::class)->startRecording();
    $request = Request::create('/team/123?token=private-token', 'POST', ['components' => [['snapshot' => 'private-snapshot']]]);
    $request->setRouteResolver(fn (): Route => new Route('POST', 'team/{team}', fn () => null));
    $recorder = app(PulseSlowRequests::class);
    $recorder->record(Carbon::now()->subSeconds(2), $request, new Response);
    $recorder->record(Carbon::now(), $request, new Response);
    $pulseRequest = Request::create('/studio/performance');
    $pulseRequest->setRouteResolver(fn (): Route => new Route('GET', 'studio/performance', fn () => null));
    $recorder->record(Carbon::now()->subSeconds(2), $pulseRequest, new Response);

    expect($pulse->ingest())->toBe(1);

    $entry = DB::table('pulse_entries')->where('type', 'slow_request')->sole();
    expect(json_decode($entry->key, true))->toBe(['POST', '/team/{team}', null])
        ->and($entry->value)->toBeGreaterThanOrEqual(1000);
});

test('pulse retention removes expired metrics while preserving recent ones', function () {
    $pulse = app(Pulse::class)->startRecording();
    $pulse->record('slow_query', 'old', 500, now()->subDays(8))->count();
    $pulse->record('slow_query', 'recent', 500, now()->subHour())->count();
    $pulse->ingest();
    app(Storage::class)->trim();

    $this->assertDatabaseMissing('pulse_entries', ['key' => 'old']);
    $this->assertDatabaseHas('pulse_entries', ['key' => 'recent']);
});

test('a single scheduled pulse check records a server snapshot with the configured recorder', function () {
    config()->set('pulse.enabled', true);
    app(Pulse::class)->startRecording()->register([
        Recorders\Servers::class => config('pulse.recorders.'.Recorders\Servers::class),
    ]);

    Recorders\Servers::detectCpuUsing(fn (): int => 25);
    Recorders\Servers::detectMemoryUsing(fn (): array => ['total' => 1024, 'used' => 256]);

    try {
        $this->artisan('pulse:check --once')->assertSuccessful();

        $system = DB::table('pulse_values')->where('type', 'system')->sole();
        $value = json_decode($system->value, true);
        expect($value['name'])->toBe('PitMetric web')
            ->and($value['cpu'])->toBe(25)
            ->and($value['memory_used'])->toBe(256);
    } finally {
        Recorders\Servers::detectCpuUsing(null);
        Recorders\Servers::detectMemoryUsing(null);
    }
});
