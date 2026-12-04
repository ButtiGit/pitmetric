<?php

use App\Models\User;
use Illuminate\Support\Facades\Route;

test('retired desk routes are no longer registered and studio mailbox remains available', function () {
    foreach (Route::getRoutes() as $route) {
        expect(strtolower($route->uri()))->not->toContain('buttidesk');
    }

    expect(Route::has('studio.mail.index'))->toBeTrue()
        ->and(Route::has('studio.mail.reply'))->toBeTrue()
        ->and(Route::has('studio.users.access'))->toBeTrue();
});

test('retired desk endpoints are unavailable', function () {
    $this->actingAs(User::factory()->create())->get('/buttidesk')->assertNotFound();
    $this->get('/apps/buttidesk')->assertNotFound();
    $this->postJson('/api/buttidesk/v1/token')->assertNotFound();
});
