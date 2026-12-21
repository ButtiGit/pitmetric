<?php

use App\Http\Controllers\GalleryMediaController;
use App\Http\Controllers\MobileActivationController;
use App\Http\Controllers\MobileAppController;
use App\Http\Controllers\MobileWeatherController;
use Illuminate\Support\Facades\Route;

Route::prefix('mobile')->group(function (): void {
    Route::post('/activation', [MobileActivationController::class, 'store'])->middleware('throttle:30,1')->name('mobile.activation');
    Route::post('/login', [MobileAppController::class, 'login'])->middleware('throttle:20,1');
    Route::post('/register', [MobileAppController::class, 'register'])->middleware('throttle:10,1');
    Route::post('/weather', [MobileWeatherController::class, 'show'])->middleware('throttle:12,1')->name('mobile.weather');

    Route::get('/gallery/{asset}/media', [GalleryMediaController::class, 'show'])
        ->whereNumber('asset')->middleware(['signed', 'throttle:120,1'])->name('mobile.gallery.media');

    Route::middleware('mobile.auth')->group(function (): void {
        Route::get('/me', [MobileAppController::class, 'me']);
        Route::post('/logout', [MobileAppController::class, 'logout']);
        Route::get('/bootstrap', [MobileAppController::class, 'bootstrap']);
        Route::post('/sync', [MobileAppController::class, 'syncOperation']);
        Route::get('/gallery', [MobileAppController::class, 'galleryIndex']);
        Route::post('/gallery', [MobileAppController::class, 'galleryStore']);
    });
});
