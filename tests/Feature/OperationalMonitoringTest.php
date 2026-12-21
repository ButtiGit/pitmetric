<?php

use App\Services\SentryEventSanitizer;
use Illuminate\Support\Facades\Cache;
use Sentry\Event;
use Sentry\EventHint;
use Sentry\UserDataBag;

test('readiness is public minimal and never cached', function () {
    $this->getJson(route('health.ready'))
        ->assertOk()
        ->assertExactJson(['status' => 'ok'])
        ->assertHeader('Cache-Control', 'no-store, private');

    $this->get('/up')->assertOk();
});

test('readiness fails closed without exposing database configuration', function () {
    $connection = config('database.default');
    config()->set('database.default', 'not-a-real-connection');
    try {
        $this->getJson(route('health.ready'))
            ->assertServiceUnavailable()
            ->assertExactJson(['status' => 'unavailable'])
            ->assertHeader('Cache-Control', 'no-store, private');
    } finally {
        config()->set('database.default', $connection);
    }
});

test('Sentry reconstructs allowlisted exception events and discards all original payload fields', function () {
    $event = Event::createEvent()
        ->setMessage('private query or password')
        ->setRequest(['data' => ['password' => 'secret'], 'headers' => ['Authorization' => 'Bearer secret']])
        ->setExtra(['sql' => 'select private data'])
        ->setTag('email', 'private@example.test')
        ->setUser(UserDataBag::createFromArray(['email' => 'private@example.test']))
        ->setContext('private', ['token' => 'secret']);

    $sanitized = SentryEventSanitizer::sanitize($event, EventHint::fromArray([
        'exception' => new RuntimeException('secret database query'),
    ]));

    expect($sanitized)->not->toBeNull()
        ->and($sanitized->getId())->toEqual($event->getId())
        ->and($sanitized->getMessage())->toContain('RuntimeException')->not->toContain('secret')
        ->and($sanitized->getRequest())->toBe([])
        ->and($sanitized->getUser())->toBeNull()
        ->and($sanitized->getContexts())->toBe([])
        ->and($sanitized->getBreadcrumbs())->toBe([])
        ->and($sanitized->getTags())->toBe([])
        ->and($sanitized->getExceptions())->toBe([])
        ->and(array_keys($sanitized->getExtra()))->toBe(['application_code_locations']);
    expect(SentryEventSanitizer::sanitize($event))->toBeNull();
});

test('Sentry is disabled by default and privacy controls use a cacheable callback', function () {
    expect(config('sentry.dsn'))->toBeEmpty()
        ->and(config('sentry.send_default_pii'))->toBeFalse()
        ->and(config('sentry.enable_logs'))->toBeFalse()
        ->and(config('sentry.enable_metrics'))->toBeFalse()
        ->and(config('sentry.traces_sample_rate'))->toBe(0.0)
        ->and(config('sentry.before_send'))->toBe([SentryEventSanitizer::class, 'sanitize']);
});

test('readiness detects cache unavailability without exposing the underlying failure', function () {
    Cache::shouldReceive('get')->with('pitmetric:operations:readiness')->once()
        ->andThrow(new RuntimeException('private cache connection detail'));

    $this->getJson(route('health.ready'))
        ->assertServiceUnavailable()
        ->assertExactJson(['status' => 'unavailable']);
});

test('the monitoring test command does not send anything without a configured DSN', function () {
    config()->set('sentry.dsn', null);
    $this->artisan('pitmetric:sentry-test')->assertFailed();
});
