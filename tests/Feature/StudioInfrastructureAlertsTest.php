<?php

use App\Mail\InfrastructureAlertMail;
use App\Models\User;
use App\Services\StudioInfrastructureAlerts;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    config()->set('pitmetric.update_editor_emails', ['operator@pitmetric.test']);
    config()->set('pitmetric.infrastructure_alert_email', 'operator@pitmetric.test');
    config()->set('mail.default', 'resend');
    Mail::fake();
});

function infrastructureObservation(string $status, string $key = 'backups'): array
{
    return [['key' => $key, 'name' => 'Fixture', 'status' => $status, 'detail' => 'private-fixture-token']];
}

test('two spaced observations confirm an incident and recovery, without repeated alerts or raw details', function () {
    $alerts = app(StudioInfrastructureAlerts::class);
    $now = now()->timestamp;
    expect($alerts->record(infrastructureObservation('warning'), $now))->toBe(0);
    expect($alerts->record(infrastructureObservation('error'), $now + 10))->toBe(0);
    expect($alerts->record(infrastructureObservation('error'), $now + 300))->toBe(1);
    expect($alerts->record(infrastructureObservation('warning'), $now + 600))->toBe(0);
    expect($alerts->overview()['active'])->toBe(['Backup locali']);
    expect($alerts->deliver($now + 600))->toBeTrue();
    expect($alerts->deliver($now + 601))->toBeTrue();
    Mail::assertSent(InfrastructureAlertMail::class, 1);
    Mail::assertSent(InfrastructureAlertMail::class, fn (InfrastructureAlertMail $mail): bool => $mail->hasTo('operator@pitmetric.test')
        && str_contains(implode(' ', $mail->lines), 'Backup locali')
        && ! str_contains(implode(' ', $mail->lines), 'private-fixture-token'));

    expect($alerts->record(infrastructureObservation('ok'), $now + 900))->toBe(0);
    expect($alerts->record(infrastructureObservation('ok'), $now + 1200))->toBe(1);
    expect($alerts->overview()['active'])->toBe([]);
    $alerts->deliver($now + 1200);
    Mail::assertSent(InfrastructureAlertMail::class, 2);
    expect(DB::table('studio_infrastructure_alert_events')->count())->toBe(2);
    expect($alerts->overview()['events'][0]['severity'])->toBe('ok');
});

test('isolated or widely spaced failures and optional sentry configuration do not create incidents', function () {
    $alerts = app(StudioInfrastructureAlerts::class);
    $now = now()->timestamp;
    $alerts->record(infrastructureObservation('warning'), $now);
    $alerts->record(infrastructureObservation('ok'), $now + 300);
    $alerts->record(infrastructureObservation('error'), $now + 600);
    $alerts->record(infrastructureObservation('error'), $now + 1800);
    $alerts->record(infrastructureObservation('warning', 'sentry'), $now + 1800);
    $alerts->record(infrastructureObservation('warning', 'sentry'), $now + 2100);
    expect($alerts->overview()['events'])->toBe([]);
    Mail::assertNothingSent();
});

test('alert mail is opt in and cannot be sent to a non editor or log transport', function (string $recipient, string $mailer) {
    config()->set('pitmetric.infrastructure_alert_email', $recipient);
    config()->set('mail.default', $mailer);
    $alerts = app(StudioInfrastructureAlerts::class);
    $now = now()->timestamp;
    $alerts->record(infrastructureObservation('error'), $now);
    $alerts->record(infrastructureObservation('error'), $now + 300);
    expect($alerts->deliver($now + 300))->toBeTrue()
        ->and($alerts->overview()['events'][0]['delivery'])->toBe('disabled');
    $this->artisan('pitmetric:infrastructure-check', ['--test-email' => true])->assertFailed();
    Mail::assertNothingSent();
})->with([
    ['', 'resend'],
    ['non-editor@pitmetric.test', 'resend'],
    ['operator@pitmetric.test', 'log'],
]);

test('transport errors are retried at most three times and interrupted sends are marked uncertain', function () {
    $alerts = app(StudioInfrastructureAlerts::class);
    $now = now()->timestamp;
    $alerts->record(infrastructureObservation('error'), $now);
    $alerts->record(infrastructureObservation('error'), $now + 300);
    Mail::shouldReceive('to')->with('operator@pitmetric.test')->times(3)->andThrow(new RuntimeException('fixture secret'));
    expect($alerts->deliver($now + 300))->toBeFalse();
    expect($alerts->deliver($now + 600))->toBeTrue();
    expect($alerts->deliver($now + 1200))->toBeFalse();
    expect($alerts->deliver($now + 2100))->toBeFalse();
    expect($alerts->deliver($now + 3000))->toBeTrue();
    expect($alerts->overview()['events'][0]['delivery'])->toBe('failed');
    DB::table('studio_infrastructure_alert_events')->update(['delivery' => 'sending', 'attempted_at' => $now + 2100]);
    expect($alerts->deliver($now + 3000))->toBeTrue();
    expect($alerts->overview()['events'][0]['delivery'])->toBe('uncertain');
});

test('the independent command supports a test email and reports missing migrations', function () {
    $this->artisan('pitmetric:infrastructure-check', ['--test-email' => true])->assertSuccessful();
    Mail::assertSent(InfrastructureAlertMail::class, 1);
    expect(DB::table('studio_infrastructure_alert_events')->count())->toBe(0);
    $this->artisan('pitmetric:infrastructure-check')->assertSuccessful();
    expect(app(StudioInfrastructureAlerts::class)->overview()['last_checked_at'])->not->toBeNull();
    Schema::drop('studio_infrastructure_alert_events');
    $this->artisan('pitmetric:infrastructure-check')->assertFailed();
});

test('only studio editors can see alert history and recipient configuration is never displayed', function () {
    Http::fake();
    $alerts = app(StudioInfrastructureAlerts::class);
    $now = now()->timestamp;
    $alerts->record(infrastructureObservation('error'), $now - 300);
    $alerts->record(infrastructureObservation('error'), $now);
    $editor = User::factory()->create(['email' => 'operator@pitmetric.test']);
    $ordinary = User::factory()->create();
    $this->actingAs($ordinary)->get(route('studio.site.index'))->assertForbidden();
    $this->actingAs($editor)->get(route('studio.site.index'))->assertOk()
        ->assertSee('Avvisi automatici')->assertSee('Backup locali')
        ->assertDontSee('private-fixture-token')
        ->assertViewHas('infrastructureAlerts', fn (array $overview): bool => $overview['active'] === ['Backup locali']
            && ! array_key_exists('recipient', $overview));
});

test('older event history is pruned without clearing active confirmed incidents', function () {
    $alerts = app(StudioInfrastructureAlerts::class);
    $now = now()->timestamp;
    $old = $now - 91 * 86400;
    $alerts->record(infrastructureObservation('warning'), $old - 300);
    $alerts->record(infrastructureObservation('warning'), $old);
    expect($alerts->overview()['events'])->toHaveCount(1);
    $alerts->prune($now);
    expect($alerts->overview()['events'])->toBe([])
        ->and($alerts->overview()['active'])->toBe(['Backup locali']);
});
