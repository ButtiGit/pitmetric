<?php

use App\Jobs\OperationalQueueHeartbeat;
use App\Services\AccountLoginHistoryService;
use Illuminate\Console\Command;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;
use Laravel\Pulse\Contracts\Storage;
use Sentry\State\HubInterface;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('pitmetric:prune-login-history', function () {
    $deleted = app(AccountLoginHistoryService::class)->pruneExpired();
    $this->info("Expired login history entries removed: {$deleted}");
})->purpose('Remove expired account login history');

Schedule::command('pitmetric:prune-login-history')->daily()->withoutOverlapping();

Schedule::command('pitmetric:generate-operational-alerts')
    ->everyFiveMinutes()->onOneServer()->withoutOverlapping(10);

Schedule::call(function (): void {
    Cache::put('pitmetric:operations:scheduler-heartbeat', now()->timestamp, 180);
})->name('pitmetric:scheduler-heartbeat')->everyMinute()->onOneServer();

Schedule::job(new OperationalQueueHeartbeat, 'default', 'database')
    ->everyFiveMinutes()->when(fn (): bool => config('queue.default') === 'database')->onOneServer();

Schedule::command('pulse:check --once')
    ->everyMinute()->when(fn (): bool => (bool) config('pulse.enabled'))->onOneServer()->withoutOverlapping(2);

Schedule::call(fn () => app(Storage::class)->trim())
    ->name('pitmetric:pulse-trim')->dailyAt('04:20')->onOneServer()->withoutOverlapping(10);

Artisan::command('pitmetric:sentry-test', function (): int {
    if (blank(config('sentry.dsn'))) {
        $this->error('Sentry is disabled. Configure SENTRY_LARAVEL_DSN first.');

        return Command::FAILURE;
    }

    $eventId = app(HubInterface::class)->captureException(new RuntimeException('PitMetric monitoring test'));
    if ($eventId === null) {
        $this->error('The configured Sentry client did not return an event ID.');

        return Command::FAILURE;
    }

    $this->info('Test event ID: '.$eventId.'. Confirm receipt in the Sentry project.');

    return Command::SUCCESS;
})->purpose('Send a sanitized test exception through the configured Sentry SDK');
