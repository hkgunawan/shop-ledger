<?php

use App\Console\Commands\BackupDatabase;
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

    // An automated install (the Windows check on GitHub) passes the password
    // in SHOP_OWNER_PASSWORD; a person types it, unseen, twice.
    $given = getenv('SHOP_OWNER_PASSWORD');

    if (is_string($given) && $given !== '') {
        $password = $confirmation = $given;
    } else {
        $password = (string) $this->secret('Password');
        $confirmation = (string) $this->secret('Repeat the password');
    }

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

/*
| For the Windows installer: exit code 0 when the shop has an active owner,
| 1 when it still needs one.
*/
Artisan::command('shop:has-owner', function () {
    return User::query()->where('role', Role::Owner)->where('is_active', true)->exists() ? 0 : 1;
})->purpose('Exit code 0 when the shop has an active owner account (for the Windows installer)');

/*
| For the Windows restore script: only a whole, readable backup is put back.
*/
Artisan::command('shop:check-backup {path : The backup file}', function (string $path) {
    $problem = BackupDatabase::problemIn($path);

    if ($problem !== null) {
        $this->error("This backup can't be used: {$problem}");

        return 1;
    }

    $this->info('The backup is whole and readable.');

    return 0;
})->purpose('Check that a backup file is a whole, readable database');

// Needs the scheduler running: `php artisan schedule:work` (the Windows start
// script keeps it running), or cron calling `php artisan schedule:run` every
// minute. Every ten minutes it only checks: a backup is made when the data
// changed and the newest backup is an hour old (see BackupDatabase). No
// withoutOverlapping(): its lock is a database write, and it would make
// every check look like a change.
Schedule::command('shop:backup')->everyTenMinutes();
