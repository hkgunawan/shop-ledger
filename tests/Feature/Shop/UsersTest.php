<?php

use App\Actions\Users\SaveUser;
use App\Enums\Role;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

beforeEach(function () {
    $this->owner = owner(['username' => 'boss']);
    $this->save = app(SaveUser::class);
    $this->input = fn (array $overrides = []): array => $overrides + [
        'name' => 'Budi',
        'username' => 'budi',
        'email' => null,
        'phone' => null,
        'role' => Role::Cashier->value,
        'is_active' => true,
        'password' => 'secret-pass-1',
        'password_confirmation' => 'secret-pass-1',
    ];
});

test('an admin can create a cashier, and usernames are stored in lowercase', function () {
    $user = $this->save->handle(admin(), null, ($this->input)(['username' => '  Budi ']));

    expect($user->username)->toBe('budi')
        ->and($user->role)->toBe(Role::Cashier);

    $this->post(route('login.store'), ['username' => 'BUDI', 'password' => 'secret-pass-1']);
    $this->assertAuthenticatedAs($user);
});

// 2018 bug A4: `role != 1 && aktif != 1` let every active user into user management.
test('a cashier cannot manage users', function () {
    expect(fn () => $this->save->handle(cashier(), null, ($this->input)()))->toThrow(AuthorizationException::class);
});

test('an admin cannot create, promote to or edit an owner', function () {
    $admin = admin();

    expect(fn () => $this->save->handle($admin, null, ($this->input)(['role' => Role::Owner->value])))->toThrow(AuthorizationException::class)
        ->and(fn () => $this->save->handle($admin, $admin, ($this->input)(['username' => $admin->username, 'role' => Role::Owner->value])))->toThrow(AuthorizationException::class)
        ->and(fn () => $this->save->handle($admin, $this->owner, ($this->input)(['username' => 'boss', 'role' => Role::Owner->value, 'password' => 'taken-over-1', 'password_confirmation' => 'taken-over-1'])))->toThrow(AuthorizationException::class);
});

test('nobody can change their own role or switch themselves off', function () {
    $admin = admin(['username' => 'adm']);

    expect(validationErrors(fn () => $this->save->handle($admin, $admin, ($this->input)(['username' => 'adm', 'role' => Role::Cashier->value, 'password' => null]))))->toHaveKey('role')
        ->and(validationErrors(fn () => $this->save->handle($admin, $admin, ($this->input)(['username' => 'adm', 'role' => Role::Admin->value, 'is_active' => false, 'password' => null]))))->toHaveKey('is_active');
});

test('the shop always keeps one active owner', function () {
    $second = owner(['username' => 'boss2']);

    // The first owner switches the second one off: fine, one active owner is left.
    $this->save->handle($this->owner, $second, ($this->input)(['name' => 'Boss 2', 'username' => 'boss2', 'role' => Role::Owner->value, 'is_active' => false, 'password' => null]));

    expect($second->refresh()->is_active)->toBeFalse()
        ->and(User::query()->active()->where('role', Role::Owner)->count())->toBe(1);

    // The last active owner cannot switch themselves off, and a switched-off owner has no rights left.
    expect(validationErrors(fn () => $this->save->handle($this->owner, $this->owner, ($this->input)(['name' => 'Boss', 'username' => 'boss', 'role' => Role::Owner->value, 'is_active' => false, 'password' => null]))))
        ->toHaveKey('is_active')
        ->and(fn () => $this->save->handle($second, $this->owner, ($this->input)(['name' => 'Boss', 'username' => 'boss', 'role' => Role::Admin->value, 'password' => null])))
        ->toThrow(AuthorizationException::class);
});

test('editing a user without a new password keeps the old one', function () {
    $user = $this->save->handle($this->owner, null, ($this->input)());

    $this->save->handle($this->owner, $user, ($this->input)(['name' => 'Budi S.', 'password' => null, 'password_confirmation' => null]));

    $this->post(route('login.store'), ['username' => 'budi', 'password' => 'secret-pass-1']);
    $this->assertAuthenticatedAs($user->refresh());
    expect($user->name)->toBe('Budi S.');
});
