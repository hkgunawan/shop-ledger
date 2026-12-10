<?php

use App\Enums\Role;
use App\Models\User;

// The backup command has its own file: tests/Feature/Shop/BackupsTest.php.

test('the first owner of a real shop is created from the command line', function () {
    $this->artisan('shop:owner', ['username' => 'Ibu', 'name' => 'Ibu Pemilik'])
        ->expectsQuestion('Password', 'toko-tani-2026')
        ->expectsQuestion('Repeat the password', 'toko-tani-2026')
        ->assertSuccessful();

    $owner = User::query()->where('username', 'ibu')->sole();

    expect($owner->role)->toBe(Role::Owner)
        ->and($owner->is_active)->toBeTrue();

    $this->post(route('login.store'), ['username' => 'ibu', 'password' => 'toko-tani-2026'])->assertRedirect(route('dashboard'));
});

test('an automated install gives the owner password in SHOP_OWNER_PASSWORD instead of typing it', function () {
    putenv('SHOP_OWNER_PASSWORD=toko-tani-2026');

    try {
        $this->artisan('shop:owner', ['username' => 'ibu', 'name' => 'Ibu Pemilik'])->assertSuccessful();
    } finally {
        putenv('SHOP_OWNER_PASSWORD');
    }

    $this->post(route('login.store'), ['username' => 'ibu', 'password' => 'toko-tani-2026'])->assertRedirect(route('dashboard'));
});

test('the installer can ask whether the shop has an active owner yet', function () {
    $this->artisan('shop:has-owner')->assertExitCode(1);

    cashier();
    $owner = owner(['is_active' => false]);
    $this->artisan('shop:has-owner')->assertExitCode(1);

    $owner->forceFill(['is_active' => true])->save();
    $this->artisan('shop:has-owner')->assertExitCode(0);
});

test('the restore script puts back only a whole, readable backup', function () {
    $folder = sys_get_temp_dir().DIRECTORY_SEPARATOR.'shop-check-'.uniqid();
    mkdir($folder);
    $good = $folder.DIRECTORY_SEPARATOR.'good.sqlite';
    $pdo = new PDO('sqlite:'.$good);
    $pdo->exec('CREATE TABLE sales (id INTEGER PRIMARY KEY)');
    $pdo = null;
    file_put_contents($folder.DIRECTORY_SEPARATOR.'bad.sqlite', str_repeat('not a database ', 100));

    try {
        $this->artisan('shop:check-backup', ['path' => $good])->assertSuccessful();
        $this->artisan('shop:check-backup', ['path' => $folder.DIRECTORY_SEPARATOR.'bad.sqlite'])->assertFailed();
        $this->artisan('shop:check-backup', ['path' => $folder.DIRECTORY_SEPARATOR.'missing.sqlite'])->assertFailed();
    } finally {
        array_map(unlink(...), glob($folder.DIRECTORY_SEPARATOR.'*') ?: []);
        rmdir($folder);
    }
});

test('the owner command refuses a password that does not match', function () {
    $this->artisan('shop:owner', ['username' => 'ibu', 'name' => 'Ibu Pemilik'])
        ->expectsQuestion('Password', 'toko-tani-2026')
        ->expectsQuestion('Repeat the password', 'something-else-1')
        ->assertFailed();

    expect(User::query()->count())->toBe(0);
});
