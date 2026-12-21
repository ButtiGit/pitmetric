<?php

use App\Services\AccountLoginHistoryService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('pitmetric:prune-login-history', function () {
    $deleted = app(AccountLoginHistoryService::class)->pruneExpired();
    $this->info("Expired login history entries removed: {$deleted}");
})->purpose('Remove expired account login history');

Schedule::command('pitmetric:prune-login-history')->daily()->withoutOverlapping();
