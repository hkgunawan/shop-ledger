<?php

use App\Actions\Sales\RecordCustomerPayment;
use App\Actions\Sales\VoidSale;
use App\Actions\Sales\WriteOffSale;
use App\Enums\CustomerPaymentType;
use App\Enums\PriceTier;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->owner = owner();
    $this->cashier = cashier();
    $this->customer = Customer::factory()->create();
    $this->product = Product::factory()
        ->prices(retail: 10_000, trader: 9_000, credit: 11_000)
        ->withStock(20, 7_000, $this->owner)
        ->create();
    $this->line = fn (int $quantity, array $extra = []): array => ['product_id' => $this->product->id, 'quantity' => $quantity] + $extra;
});

// 2018 bug A7: prices came from read-only inputs that the browser could change.
test('the price comes from the product, never from the browser', function () {
    $sale = sell($this->cashier, [($this->line)(2, ['unit_price' => 1, 'line_total' => 2])]);

    expect($sale->total)->toBe(20_000)
        ->and($sale->items->first()->unit_price)->toBe(10_000);
});

test('the price tier follows who buys and how they pay', function (?string $buyer, string $paymentType, PriceTier $tier, int $total) {
    $customer = match ($buyer) {
        'farmer' => $this->customer,
        'trader' => Customer::factory()->trader()->create(),
        default => null,
    };
    $input = ['payment_type' => $paymentType, 'customer_id' => $customer?->id];

    if ($paymentType === 'credit') {
        $input['due_on'] = ymd(14);
    }

    $sale = sell($this->cashier, [($this->line)(1)], $input);

    expect($sale->price_tier)->toBe($tier)
        ->and($sale->total)->toBe($total);
})->with([
    'walk-in buyer paying cash' => [null, 'cash', PriceTier::Retail, 10_000],
    'known farmer paying cash' => ['farmer', 'cash', PriceTier::Retail, 10_000],
    'trader paying cash' => ['trader', 'cash', PriceTier::Trader, 9_000],
    'farmer on credit' => ['farmer', 'credit', PriceTier::Credit, 11_000],
    'trader on credit' => ['trader', 'credit', PriceTier::Credit, 11_000],
]);

test('a credit sale needs a customer and a due date', function () {
    expect(validationErrors(fn () => sell($this->cashier, [($this->line)(1)], ['payment_type' => 'credit', 'due_on' => ymd(7)])))
        ->toHaveKey('customer_id');

    expect(validationErrors(fn () => sell($this->cashier, [($this->line)(1)], ['payment_type' => 'credit', 'customer_id' => $this->customer->id])))
        ->toHaveKey('due_on');
});

// 2018 bug B13: the server never checked the stock.
test('a sale cannot take more than the stock, and nothing is saved when it fails', function () {
    $errors = validationErrors(fn () => sell($this->cashier, [($this->line)(21)]));

    expect($errors)->toHaveKey('items.0.quantity')
        ->and(Sale::count())->toBe(0)
        ->and($this->product->refresh()->stock)->toBe(20);
});

// 2018 bug B13: zero or negative amounts and oversized discounts got through.
test('bad quantities and discounts are refused', function (array $extra, int $quantity, string $field) {
    expect(validationErrors(fn () => sell($this->cashier, [($this->line)($quantity, $extra)])))->toHaveKey($field);
})->with([
    'zero quantity' => [[], 0, 'items.0.quantity'],
    'negative quantity' => [[], -3, 'items.0.quantity'],
    'negative discount' => [['discount' => -1], 1, 'items.0.discount'],
    'discount bigger than the line' => [['discount' => 10_001], 1, 'items.0.discount'],
]);

// 2018 bug B13: a sale with no lines crashed after the sale itself was saved.
test('a sale with no lines is refused before anything is saved', function () {
    expect(validationErrors(fn () => sell($this->cashier, [])))->toHaveKey('items')
        ->and(Sale::count())->toBe(0);
});

test('the same product cannot be on two lines', function () {
    expect(validationErrors(fn () => sell($this->cashier, [($this->line)(1), ($this->line)(2)])))->toHaveKey('items.1.product_id');
});

test('archived products cannot be sold', function () {
    $this->product->forceFill(['archived_at' => now()])->save();

    expect(validationErrors(fn () => sell($this->cashier, [($this->line)(1)])))->toHaveKey('items.0.product_id');
});

test('a sale cannot be dated in the future', function () {
    expect(validationErrors(fn () => sell($this->cashier, [($this->line)(1)], ['occurred_on' => ymd(1)])))->toHaveKey('occurred_on');
});

test('each line keeps the average cost at the time of sale', function () {
    $sale = sell($this->cashier, [($this->line)(3, ['discount' => 500])]);
    $item = $sale->items->first();

    expect($item->unit_cost)->toBe('7000.0000')
        ->and($item->line_total)->toBe(29_500)
        ->and($sale->subtotal)->toBe(30_000)
        ->and($sale->discount_total)->toBe(500)
        ->and($sale->total)->toBe(29_500)
        ->and($this->product->refresh()->stock)->toBe(17);
});

test('a cash sale is paid at once; a credit sale is owed in full', function () {
    $cash = sell($this->cashier, [($this->line)(1)]);
    $credit = sellOnCredit($this->cashier, $this->customer, [($this->line)(1)]);

    expect($cash->isPaidOff())->toBeTrue()
        ->and($cash->balance())->toBe(0)
        ->and($credit->isPaidOff())->toBeFalse()
        ->and($credit->balance())->toBe(11_000);
});

test('only staff with the right to sell can sell', function () {
    expect(fn () => sell(admin(), [($this->line)(1)]))->toThrow(AuthorizationException::class);
});

// 2018 bug B9: customer payments were never linked to their sale, so debts never went down.
test('payments lower what the customer owes, and the last one marks the sale paid', function () {
    $sale = sellOnCredit($this->cashier, $this->customer, [($this->line)(2)]);
    $pay = app(RecordCustomerPayment::class);

    $pay->handle($this->cashier, $sale, ['amount' => 10_000, 'occurred_on' => ymd()]);
    expect($sale->refresh()->balance())->toBe(12_000)
        ->and($sale->isPaidOff())->toBeFalse();

    $pay->handle($this->cashier, $sale, ['amount' => 12_000, 'occurred_on' => ymd()]);
    expect($sale->refresh()->balance())->toBe(0)
        ->and($sale->paid_off_on?->toDateString())->toBe(ymd())
        ->and($sale->payments()->count())->toBe(2);
});

test('a payment cannot be more than what is still owed', function () {
    $sale = sellOnCredit($this->cashier, $this->customer, [($this->line)(1)]);

    expect(validationErrors(fn () => app(RecordCustomerPayment::class)->handle($this->cashier, $sale, ['amount' => 11_001, 'occurred_on' => ymd()])))
        ->toHaveKey('amount');
});

test('cash sales do not take payments', function () {
    $sale = sell($this->cashier, [($this->line)(1)]);

    expect(validationErrors(fn () => app(RecordCustomerPayment::class)->handle($this->cashier, $sale, ['amount' => 1, 'occurred_on' => ymd()])))
        ->toHaveKey('amount');
});

// 2018 bug A3: a GET link with no login wiped a customer's debt and saved no reason.
test('only the owner can write off a debt, and only with a reason', function () {
    $sale = sellOnCredit($this->cashier, $this->customer, [($this->line)(2)]);
    $writeOff = app(WriteOffSale::class);

    expect(fn () => $writeOff->handle($this->cashier, $sale, ['reason' => 'Moved away', 'occurred_on' => ymd()]))
        ->toThrow(AuthorizationException::class);
    expect(validationErrors(fn () => $writeOff->handle($this->owner, $sale, ['reason' => '', 'occurred_on' => ymd()])))
        ->toHaveKey('reason');

    $payment = $writeOff->handle($this->owner, $sale, ['reason' => 'Customer moved away', 'occurred_on' => ymd()]);

    expect($payment->type)->toBe(CustomerPaymentType::WriteOff)
        ->and($payment->amount)->toBe(22_000)
        ->and($payment->notes)->toBe('Customer moved away')
        ->and($payment->user_id)->toBe($this->owner->id)
        ->and($sale->refresh()->isPaidOff())->toBeTrue();
});

// 2018 bug B12: deleting a sale never put the stock back.
test('voiding a sale puts the stock back and keeps the sale on record', function () {
    $sale = sell($this->cashier, [($this->line)(5)]);

    app(VoidSale::class)->handle($this->owner, $sale, ['reason' => 'Typed the wrong product']);

    $sale->refresh();

    expect($this->product->refresh()->stock)->toBe(20)
        ->and($this->product->average_cost)->toBe('7000.0000')
        ->and($sale->isVoided())->toBeTrue()
        ->and($sale->void_reason)->toBe('Typed the wrong product')
        ->and($sale->voided_by)->toBe($this->owner->id)
        ->and($sale->isPaidOff())->toBeFalse()
        ->and(Sale::count())->toBe(1);
});

// 2018 bug B11: editing a sale, purchase or return could never work.
test('sales, purchases and returns have no edit page: a mistake is voided instead', function () {
    $sale = sell($this->cashier, [($this->line)(1)]);

    $this->actingAs($this->owner)->get("/sales/{$sale->id}/edit")->assertNotFound();

    $editRoutes = collect(Route::getRoutes()->getRoutes())
        ->map(fn ($route): string => $route->uri())
        ->filter(fn (string $uri): bool => preg_match('#^(sales|purchases|returns)/.*edit#', $uri) === 1);

    expect($editRoutes->all())->toBe([]);
});

test('a sale with payments cannot be voided', function () {
    $sale = sellOnCredit($this->cashier, $this->customer, [($this->line)(1)]);
    app(RecordCustomerPayment::class)->handle($this->cashier, $sale, ['amount' => 1_000, 'occurred_on' => ymd()]);

    expect(validationErrors(fn () => app(VoidSale::class)->handle($this->owner, $sale, ['reason' => 'Mistake'])))->toHaveKey('reason');
});

test('a cashier cannot void a sale, and a sale cannot be voided twice', function () {
    $sale = sell($this->cashier, [($this->line)(1)]);

    expect(fn () => app(VoidSale::class)->handle($this->cashier, $sale, ['reason' => 'Mistake']))->toThrow(AuthorizationException::class);

    app(VoidSale::class)->handle($this->owner, $sale, ['reason' => 'Mistake']);

    expect(validationErrors(fn () => app(VoidSale::class)->handle($this->owner, $sale, ['reason' => 'Again'])))->toHaveKey('reason')
        ->and($this->product->refresh()->stock)->toBe(20);
});
