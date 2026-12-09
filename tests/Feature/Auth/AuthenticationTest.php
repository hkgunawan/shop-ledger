<?php

use App\Models\User;
use Laravel\Fortify\Features;

test('the login screen can be rendered', function () {
    $this->get(route('login'))->assertOk()->assertSee(__('Username'));
});

// 2018 bug B20: login probably failed on a fresh install: Laravel expected `email`, the form sent `username`.
test('staff log in with their username', function () {
    $user = User::factory()->create(['username' => 'siti']);

    $this->post(route('login.store'), ['username' => 'siti', 'password' => 'password'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticatedAs($user);
});

test('the username is not case sensitive', function () {
    $user = User::factory()->create(['username' => 'siti']);

    $this->post(route('login.store'), ['username' => 'Siti', 'password' => 'password']);

    $this->assertAuthenticatedAs($user);
});

test('a wrong password does not log in', function () {
    $user = User::factory()->create();

    $this->post(route('login.store'), ['username' => $user->username, 'password' => 'wrong-password'])
        ->assertSessionHasErrors('username');

    $this->assertGuest();
});

// 2018 bug A8: login never checked whether the account was switched off.
test('a switched-off account cannot log in, even with the right password', function () {
    $user = User::factory()->inactive()->create();

    $this->post(route('login.store'), ['username' => $user->username, 'password' => 'password'])
        ->assertSessionHasErrors('username');

    $this->assertGuest();
});

test('an account switched off while logged in is logged out on its next click', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->get(route('dashboard'))->assertOk();

    $user->forceFill(['is_active' => false])->save();

    $this->get(route('dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();
});

// 2018 bug A8: anyone could create an account at /register.
test('there is no public sign-up, password reset or email check', function (string $path) {
    $this->get($path)->assertNotFound();
})->with(['/register', '/forgot-password', '/reset-password/some-token', '/email/verify']);

test('users with two-factor enabled are sent to the two-factor challenge', function () {
    $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

    Features::twoFactorAuthentication([
        'confirm' => true,
        'confirmPassword' => true,
    ]);

    $user = User::factory()->withTwoFactor()->create();

    $this->post(route('login.store'), ['username' => $user->username, 'password' => 'password'])
        ->assertRedirect(route('two-factor.login'));

    $this->assertGuest();
});

test('users can log out', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('logout'))
        ->assertRedirect(route('home'));

    $this->assertGuest();
});
