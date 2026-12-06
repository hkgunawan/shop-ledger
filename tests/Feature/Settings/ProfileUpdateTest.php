<?php

use App\Models\User;
use Livewire\Livewire;

test('the profile page is displayed', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('profile.edit'))
        ->assertOk();
});

test('name, email and language can be updated', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    Livewire::test('pages::settings.profile')
        ->set('name', 'Siti Rahma')
        ->set('email', 'Siti@Example.com')
        ->set('locale', 'id')
        ->call('updateProfileInformation')
        ->assertHasNoErrors();

    $user->refresh();

    expect($user->name)->toBe('Siti Rahma')
        ->and($user->email)->toBe('siti@example.com')
        ->and($user->locale)->toBe('id');
});

test('email is optional', function () {
    $user = User::factory()->create(['email' => 'old@example.com']);
    $this->actingAs($user);

    Livewire::test('pages::settings.profile')
        ->set('email', '')
        ->call('updateProfileInformation')
        ->assertHasNoErrors();

    expect($user->refresh()->email)->toBeNull();
});

test('email must be unique regardless of case', function () {
    User::factory()->create(['email' => 'taken@example.com']);
    $this->actingAs(User::factory()->create());

    Livewire::test('pages::settings.profile')
        ->set('email', 'Taken@Example.com')
        ->call('updateProfileInformation')
        ->assertHasErrors(['email']);
});

test('only supported languages can be picked', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test('pages::settings.profile')
        ->set('locale', 'fr')
        ->call('updateProfileInformation')
        ->assertHasErrors(['locale']);
});

test('pages are shown in the language the user picked', function () {
    $this->actingAs(User::factory()->create(['locale' => 'id']));

    $this->get(route('dashboard'))->assertOk();

    expect(app()->getLocale())->toBe('id');
});
