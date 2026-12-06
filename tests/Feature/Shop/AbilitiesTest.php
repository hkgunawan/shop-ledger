<?php

use App\Enums\Ability;
use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

// 2018 bug A4: the role checks let the wrong people in, and the owner's own
// reports checked for the admin role. This is the whole table, in one place.
test('each role has exactly the rights it should', function (Role $role, array $allowed) {
    $user = User::factory()->create(['role' => $role]);

    foreach (Ability::cases() as $ability) {
        expect(Gate::forUser($user)->allows($ability->value))
            ->toBe(in_array($ability, $allowed, true), "{$role->value} / {$ability->value}");
    }
})->with([
    'owner' => [Role::Owner, Ability::cases()],
    'admin' => [Role::Admin, [Ability::ManageCatalog, Ability::ManageUsers]],
    'cashier' => [Role::Cashier, [Ability::Sell, Ability::ViewCashBook]],
]);

test('a switched-off account has no rights at all', function (Role $role) {
    $user = User::factory()->inactive()->create(['role' => $role]);

    foreach (Ability::cases() as $ability) {
        expect(Gate::forUser($user)->allows($ability->value))->toBeFalse();
    }
})->with([Role::Owner, Role::Admin, Role::Cashier]);
