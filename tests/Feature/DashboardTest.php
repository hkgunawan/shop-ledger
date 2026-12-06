<?php

use App\Models\User;

test('the home page sends people to the dashboard', function () {
    $this->get('/')->assertRedirect('/dashboard');
});

test('guests are sent to the login page', function () {
    $this->get(route('dashboard'))->assertRedirect(route('login'));
});

test('logged-in users can see the dashboard', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertOk();
});
