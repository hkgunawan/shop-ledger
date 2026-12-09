<?php

use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/*
| The public demo goes back to its seeded data every 30 minutes, so nothing a
| visitor types stays for long. A reset attaches the saved copy and switches
| foreign keys off, which SQLite only allows outside a transaction, and every
| other test runs inside one. So these tests use their own database file, as
| the demo does.
*/

beforeEach(function () {
    $this->databaseFile = (string) tempnam(sys_get_temp_dir(), 'shop-ledger-demo-');

    config([
        'database.connections.demo_file' => [
            ...config('database.connections.sqlite'),
            'database' => $this->databaseFile,
            // A throwaway file: no need to wait for the disk on every save.
            'synchronous' => 'off',
        ],
        'demo.enabled' => true,
        'demo.snapshot' => $this->databaseFile.'-snapshot',
    ]);

    DB::setDefaultConnection('demo_file');
    Artisan::call('migrate', ['--database' => 'demo_file', '--force' => true]);
});

afterEach(function () {
    DB::purge('demo_file');
    // RefreshDatabase rolls back the default connection when the test ends: give it back.
    DB::setDefaultConnection('sqlite');

    foreach ([$this->databaseFile, $this->databaseFile.'-snapshot'] as $file) {
        foreach (['', '-wal', '-shm', '-journal'] as $suffix) {
            @unlink($file.$suffix);
        }
    }
});

test('a reset puts the demo back as it was seeded, moved to today', function () {
    // The image is built and seeded; the demo starts ten days later.
    $this->travelTo(now()->subDays(10));
    $this->seed(DemoSeeder::class);
    $this->artisan('demo:snapshot')->assertSuccessful();
    $this->travelBack();
    $this->artisan('demo:refresh')->expectsOutputToContain('forward by 10 days')->assertSuccessful();

    $sales = Sale::query()->count();
    $lastSaleId = (int) Sale::query()->max('id');
    $cashier = User::query()->where('username', 'kasir')->sole();
    $product = Product::query()->where('stock', '>=', 2)->orderBy('id')->firstOrFail();
    $name = $product->name;

    // A visitor renames a product and sells one.
    $product->update(['name' => 'Something rude']);
    sell($cashier, [['product_id' => $product->id, 'quantity' => 1]]);

    $this->artisan('demo:reset')->expectsOutputToContain('forward by 10 days')->assertSuccessful();

    expect($product->refresh()->name)->toBe($name)
        ->and(Sale::query()->count())->toBe($sales)
        ->and(Sale::query()->max('occurred_on'))->toBe(today()->toDateString());

    // Sale numbers carry on from the seeded ones again.
    expect(sell($cashier, [['product_id' => $product->id, 'quantity' => 1]])->id)->toBe($lastSaleId + 1);
});

test('the first visit 30 minutes after the last reset puts the demo back', function () {
    $this->seed(DemoSeeder::class);
    $this->artisan('demo:snapshot')->assertSuccessful();

    $product = Product::query()->orderBy('id')->firstOrFail();
    $name = $product->name;

    // The first visit starts the clock.
    $this->actingAs(User::query()->where('username', 'pemilik')->sole())
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Changes are wiped every 30 minutes.');

    $product->update(['name' => 'Something rude']);

    $this->travel(29)->minutes();
    $this->get(route('dashboard'))->assertOk();
    expect($product->refresh()->name)->toBe('Something rude');

    $this->travel(2)->minutes();
    $this->get(route('dashboard'))->assertOk();
    expect($product->refresh()->name)->toBe($name);
});
