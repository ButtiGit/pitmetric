<?php

use App\Jobs\OperationalQueueHeartbeat;
use App\Services\AccountLoginHistoryService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('pitmetric:prune-login-history', function () {
    $deleted = app(AccountLoginHistoryService::class)->pruneExpired();
    $this->info("Expired login history entries removed: {$deleted}");
})->purpose('Remove expired account login history');

Schedule::command('pitmetric:prune-login-history')->daily()->withoutOverlapping();

Schedule::call(function (): void {
    Cache::put('pitmetric:operations:scheduler-heartbeat', now()->timestamp, 180);
})->name('pitmetric:scheduler-heartbeat')->everyMinute()->onOneServer();

Schedule::job(new OperationalQueueHeartbeat, 'default', 'database')
    ->everyFiveMinutes()->when(fn (): bool => config('queue.default') === 'database')->onOneServer();
