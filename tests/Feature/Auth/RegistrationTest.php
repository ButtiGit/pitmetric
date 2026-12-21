<?php

use App\Models\User;
use Laravel\Fortify\Features;

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::registration());
});

test('registration screen can be rendered', function () {
    $response = $this->get(route('register'));

    $response->assertOk();
});

test('new users can register with demo-only access without creating database workspace data', function () {
    $response = $this->post(route('register.store'), [
        'name' => 'John Doe',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $response->assertSessionHasNoErrors()
        ->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticated();

    $user = User::query()->where('email', 'test@example.com')->firstOrFail();

    expect($user->hasDatabaseAccess())->toBeFalse()
        ->and($user->workspaces()->count())->toBe(0);
});

test('registration and password reset requests have independent per IP abuse limits', function () {
    for ($attempt = 0; $attempt < 10; $attempt++) {
        $this->postJson(route('register.store'), [])->assertUnprocessable();
    }

    $this->postJson(route('register.store'), [])->assertTooManyRequests()->assertHeader('Retry-After');

    for ($attempt = 0; $attempt < 10; $attempt++) {
        $this->postJson(route('password.email'), [])->assertUnprocessable();
    }

    $this->postJson(route('password.email'), [])->assertTooManyRequests()->assertHeader('Retry-After');
    $this->get(route('login'))->assertOk();
    $this->get(route('register'))->assertOk();
});
