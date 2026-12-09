<?php

/*
 * Helper for ConcurrentSalesTest. Each run is its own PHP process, the way a
 * second device would be, and uses the database named in DB_DATABASE.
 *
 *   php tests/Support/sell-last-bag.php setup                  prints the product id
 *   php tests/Support/sell-last-bag.php sell <product> <start>  prints SOLD or REFUSED: <message>
 */

use App\Actions\Sales\RecordSale;
use App\Models\Product;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (($argv[1] ?? '') === 'setup') {
    User::factory()->cashier()->create(['username' => 'race-cashier']);
    echo Product::factory()->create(['stock' => 1, 'average_cost' => '10000.0000'])->id;

    exit(0);
}

[, , $productId, $startAt] = $argv;

// Keep the sale's transaction open a moment after it reads the stock, so the
// two sales overlap instead of one finishing before the other begins.
DB::listen(function ($query): void {
    if (str_starts_with(strtolower($query->sql), 'select') && str_contains($query->sql, '"products"')) {
        usleep(300_000);
    }
});

$cashier = User::query()->where('username', 'race-cashier')->sole();

while (microtime(true) < (float) $startAt) {
    usleep(1_000);
}

try {
    app(RecordSale::class)->handle($cashier, [
        'customer_id' => null,
        'payment_type' => 'cash',
        'occurred_on' => now()->toDateString(),
        'items' => [['product_id' => (int) $productId, 'quantity' => 1]],
    ]);
    echo 'SOLD';
} catch (ValidationException $e) {
    echo 'REFUSED: '.collect($e->errors())->flatten()->first();
}
