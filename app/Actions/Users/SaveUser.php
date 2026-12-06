<?php

namespace App\Actions\Users;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Enums\Ability;
use App\Enums\Role;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Creates or updates a staff account.
 *
 * Guards against locking the shop out or climbing roles:
 * - nobody can change their own role or switch themselves off;
 * - only an owner can create, edit or appoint an owner (otherwise an admin
 *   could reset the owner's password and take over the account);
 * - the last active owner cannot be switched off or demoted.
 */
final class SaveUser
{
    use PasswordValidationRules;
    use ProfileValidationRules;

    /**
     * @param  array<string, mixed>  $input  name, username, email, phone, role, is_active, password, password_confirmation
     */
    public function handle(User $by, ?User $user, array $input): User
    {
        Gate::forUser($by)->authorize(Ability::ManageUsers->value);

        $input['username'] = strtolower(trim((string) ($input['username'] ?? '')));
        $input['email'] = strtolower(trim((string) ($input['email'] ?? '')));

        /** @var array{name: string, username: string, email: string|null, phone: string|null, role: string, is_active: bool, password?: string|null} $data */
        $data = Validator::make($input, [
            'name' => $this->nameRules(),
            'username' => ['required', 'string', 'min:3', 'max:30', 'alpha_dash:ascii', Rule::unique('users', 'username')->ignore($user?->id)],
            'email' => $this->emailRules($user?->id),
            'phone' => ['nullable', 'string', 'max:30'],
            'role' => ['required', Rule::enum(Role::class)],
            'is_active' => ['required', 'boolean'],
            'password' => $this->passwordRules(required: $user === null),
        ])->validate();

        $newRole = Role::from($data['role']);
        $isActive = (bool) $data['is_active'];

        $touchesOwner = $newRole === Role::Owner || $user?->role === Role::Owner;

        if ($touchesOwner && $by->role !== Role::Owner) {
            throw new AuthorizationException(__('Only an owner can manage owner accounts.'));
        }

        if ($user !== null && $user->is($by)) {
            if ($newRole !== $by->role) {
                throw ValidationException::withMessages(['role' => __('You cannot change your own role.')]);
            }

            if (! $isActive) {
                throw ValidationException::withMessages(['is_active' => __('You cannot switch off your own account.')]);
            }
        }

        $wasActiveOwner = $user !== null && $user->role === Role::Owner && $user->is_active;
        $staysActiveOwner = $newRole === Role::Owner && $isActive;

        if ($wasActiveOwner && ! $staysActiveOwner && User::query()->active()->where('role', Role::Owner)->count() <= 1) {
            throw ValidationException::withMessages(['role' => __('The shop needs at least one active owner.')]);
        }

        $user ??= new User;
        $user->name = $data['name'];
        $user->username = $data['username'];
        $user->email = ($data['email'] ?? '') === '' ? null : strtolower((string) $data['email']);
        $user->phone = $data['phone'] ?? null;
        $user->role = $newRole;
        $user->is_active = $isActive;

        if (($data['password'] ?? '') !== '') {
            $user->password = $data['password'];
        }

        $user->save();

        return $user;
    }
}
