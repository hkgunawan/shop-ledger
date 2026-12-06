<?php

use App\Actions\Purchases\RecordPurchase;
use App\Actions\Purchases\RecordPurchaseReturn;
use App\Actions\Sales\RecordSale;
use App\Actions\Sales\RecordSaleReturn;
use App\Models\Customer;
use App\Models\Purchase;
use App\Models\PurchaseReturn;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature', 'Unit');

/*
|--------------------------------------------------------------------------
| Users
|--------------------------------------------------------------------------
*/

function owner(array $attributes = []): User
{
    return User::factory()->owner()->create($attributes);
}

function admin(array $attributes = []): User
{
    return User::factory()->admin()->create($attributes);
}

function cashier(array $attributes = []): User
{
    return User::factory()->cashier()->create($attributes);
}

/*
|--------------------------------------------------------------------------
| Shop actions, with sensible defaults (cash, dated today)
|--------------------------------------------------------------------------
*/

function ymd(int $daysFromToday = 0): string
{
    return now()->addDays($daysFromToday)->toDateString();
}

/**
 * @param  list<array<string, mixed>>  $items
 * @param  array<string, mixed>  $input
 */
function sell(User $by, array $items, array $input = []): Sale
{
    return app(RecordSale::class)->handle($by, $input + [
        'customer_id' => null,
        'payment_type' => 'cash',
        'occurred_on' => ymd(),
        'items' => $items,
    ]);
}

/**
 * @param  list<array<string, mixed>>  $items
 * @param  array<string, mixed>  $input
 */
function sellOnCredit(User $by, Customer $customer, array $items, array $input = []): Sale
{
    return sell($by, $items, $input + [
        'customer_id' => $customer->id,
        'payment_type' => 'credit',
        'due_on' => ymd(30),
    ]);
}

/**
 * @param  list<array{sale_item_id: int, quantity: int}>  $items
 */
function returnSale(User $by, Sale $sale, array $items): SaleReturn
{
    return app(RecordSaleReturn::class)->handle($by, $sale, ['occurred_on' => ymd(), 'items' => $items]);
}

/**
 * @param  list<array<string, mixed>>  $items
 * @param  array<string, mixed>  $input
 */
function buy(User $by, Supplier $supplier, array $items, array $input = []): Purchase
{
    return app(RecordPurchase::class)->handle($by, $input + [
        'supplier_id' => $supplier->id,
        'payment_type' => 'cash',
        'occurred_on' => ymd(),
        'items' => $items,
    ]);
}

/**
 * @param  list<array{purchase_item_id: int, quantity: int}>  $items
 */
function returnPurchase(User $by, Purchase $purchase, array $items): PurchaseReturn
{
    return app(RecordPurchaseReturn::class)->handle($by, $purchase, ['occurred_on' => ymd(), 'items' => $items]);
}

/**
 * Run the callback and return the validation errors it threw, keyed by field.
 *
 * @return array<string, array<int, string>>
 */
function validationErrors(callable $callback): array
{
    try {
        $callback();
    } catch (ValidationException $e) {
        return $e->errors();
    }

    throw new RuntimeException('Expected a validation error, but none was thrown.');
}
