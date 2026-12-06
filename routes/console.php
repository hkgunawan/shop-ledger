<?php

use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/*
| The first owner account of a real shop. There is no public sign-up, so
| this is how a fresh install gets its first login; after that the owner
| creates the other accounts on the Staff accounts page.
*/
Artisan::command('shop:owner {username : Login name, e.g. "ibu"} {name : Full name}', function (string $username, string $name) {
    $username = strtolower(trim($username));
    $password = (string) $this->secret('Password');
    $confirmation = (string) $this->secret('Repeat the password');

    $validator = Validator::make(
        ['username' => $username, 'name' => $name, 'password' => $password, 'password_confirmation' => $confirmation],
        [
            'username' => ['required', 'min:3', 'max:30', 'alpha_dash:ascii', Rule::unique('users', 'username')],
            'name' => ['required', 'max:255'],
            'password' => ['required', Password::min(10)->letters()->numbers(), 'confirmed'],
        ],
    );

    if ($validator->fails()) {
        foreach ($validator->errors()->all() as $message) {
            $this->error($message);
        }

        return 1;
    }

    $user = new User;
    $user->name = $name;
    $user->username = $username;
    $user->password = $password;
    $user->role = Role::Owner;
    $user->is_active = true;
    $user->save();

    $this->info("Owner account \"{$username}\" created. Log in and add the other staff on the Staff accounts page.");

    return 0;
})->purpose('Create an owner account for a real shop');

// Needs the scheduler running: a cron entry (or a Windows scheduled task)
// that calls `php artisan schedule:run` every minute.
Schedule::command('shop:backup')->dailyAt('20:00');
