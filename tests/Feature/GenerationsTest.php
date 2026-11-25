<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are sent to the login page', function (): void {
    $this->get(route('generations.index'))->assertRedirect(route('login'));
});

test('signed-in users see the generations page', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('generations.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('generations/Index'));
});

test('guests see the landing page', function (): void {
    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Home'));
});

test('the home page sends signed-in users to their generations', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('home'))
        ->assertRedirect(route('generations.index'));
});
