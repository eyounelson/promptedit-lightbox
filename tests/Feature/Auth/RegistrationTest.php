<?php

use App\Models\User;

test('the registration screen can be rendered', function (): void {
    $this->get(route('register'))->assertOk();
});

test('new users can register and land on their generations', function (): void {
    $response = $this->post(route('register.store'), [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $this->assertAuthenticatedAs(User::query()->where('email', 'test@example.com')->sole());
    $response->assertRedirect(route('generations.index', absolute: false));
});
