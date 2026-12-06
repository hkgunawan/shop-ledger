<?php

use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->folder = storage_path('app/backups');
    File::deleteDirectory($this->folder);
});

afterEach(fn () => File::deleteDirectory($this->folder));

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

test('the owner command refuses a password that does not match', function () {
    $this->artisan('shop:owner', ['username' => 'ibu', 'name' => 'Ibu Pemilik'])
        ->expectsQuestion('Password', 'toko-tani-2026')
        ->expectsQuestion('Repeat the password', 'something-else-1')
        ->assertFailed();

    expect(User::query()->count())->toBe(0);
});

test('a backup is a working copy of the database, and old backups are removed', function () {
    // The tests run on an in-memory database, so point the command at a file.
    $file = tempnam(sys_get_temp_dir(), 'shop').'.sqlite';
    $pdo = new PDO('sqlite:'.$file);
    $pdo->exec('CREATE TABLE sales (id INTEGER PRIMARY KEY, total INTEGER); INSERT INTO sales (total) VALUES (125000);');
    $pdo = null;
    config(['database.connections.sqlite.database' => $file]);

    File::ensureDirectoryExists($this->folder);
    foreach (['2026-11-01-200000', '2026-11-02-200000', '2026-11-03-200000'] as $old) {
        File::put($this->folder."/shop-{$old}.sqlite", 'old');
    }

    $this->artisan('shop:backup', ['--keep' => 2])->assertSuccessful();

    $backups = File::glob($this->folder.'/shop-*.sqlite');
    expect($backups)->toHaveCount(2)
        ->and(basename($backups[0]))->toBe('shop-2026-11-03-200000.sqlite');

    $copy = new PDO('sqlite:'.end($backups));
    expect((int) $copy->query('SELECT total FROM sales')->fetchColumn())->toBe(125_000);

    $copy = null;
    @unlink($file);
});

test('the backup explains itself when there is no database file', function () {
    $this->artisan('shop:backup')->assertFailed();
});
