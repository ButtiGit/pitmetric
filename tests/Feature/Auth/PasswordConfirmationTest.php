<?php

use App\Models\User;

test('confirm password screen can be rendered', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->get(route('password.confirm'));

    $response->assertOk();
});

test('password confirmation throttles repeated invalid credentials', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    foreach (range(1, 6) as $attempt) {
        $this->post(route('password.confirm.store'), ['password' => 'incorrect'])
            ->assertSessionHasErrors('password');
    }

    $this->post(route('password.confirm.store'), ['password' => 'password'])
        ->assertTooManyRequests();

    $this->assertSessionMissing('auth.password_confirmed_at');
});
