<?php

use App\Actions\Purchases\RecordSupplierPayment;
use App\Actions\Purchases\VoidPurchase;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Supplier;
use Illuminate\Auth\Access\AuthorizationException;

beforeEach(function () {
    $this->owner = owner();
    $this->supplier = Supplier::factory()->create();
    $this->product = Product::factory()->prices(retail: 10_000, trader: 9_000, credit: 11_000)->create();
    $this->line = fn (int $quantity, int $unitCost): array => ['product_id' => $this->product->id, 'quantity' => $quantity, 'unit_cost' => $unitCost];
});

test('a purchase raises stock and moves the average cost', function () {
    buy($this->owner, $this->supplier, [($this->line)(10, 6_000)]);
    $purchase = buy($this->owner, $this->supplier, [($this->line)(30, 7_000)], ['supplier_invoice_no' => 'INV-778']);

    expect($this->product->refresh()->stock)->toBe(40)
        ->and($this->product->average_cost)->toBe('6750.0000')
        ->and($purchase->total)->toBe(210_000)
        ->and($purchase->supplier_invoice_no)->toBe('INV-778')
        ->and($purchase->isPaidOff())->toBeTrue();
});

test('only the owner records purchases', function () {
    expect(fn () => buy(admin(), $this->supplier, [($this->line)(1, 1_000)]))->toThrow(AuthorizationException::class)
        ->and(fn () => buy(cashier(), $this->supplier, [($this->line)(1, 1_000)]))->toThrow(AuthorizationException::class);
});

test('a credit purchase is owed until it is paid off', function () {
    $purchase = buy($this->owner, $this->supplier, [($this->line)(10, 5_000)], ['payment_type' => 'credit', 'due_on' => ymd(30)]);
    $pay = app(RecordSupplierPayment::class);

    expect($purchase->balance())->toBe(50_000);

    $pay->handle($this->owner, $purchase, ['amount' => 20_000, 'occurred_on' => ymd()]);
    expect($purchase->refresh()->balance())->toBe(30_000);

    expect(validationErrors(fn () => $pay->handle($this->owner, $purchase, ['amount' => 30_001, 'occurred_on' => ymd()])))->toHaveKey('amount');

    $pay->handle($this->owner, $purchase, ['amount' => 30_000, 'occurred_on' => ymd()]);
    expect($purchase->refresh()->isPaidOff())->toBeTrue();
});

// 2018 bug B15: the same purchased goods could be sent back again and again.
test('goods cannot be sent back to the supplier more often than they were bought', function () {
    $purchase = buy($this->owner, $this->supplier, [($this->line)(5, 5_000)]);
    $itemId = $purchase->items->first()->id;

    returnPurchase($this->owner, $purchase, [['purchase_item_id' => $itemId, 'quantity' => 5]]);
    buy($this->owner, $this->supplier, [($this->line)(5, 5_000)]);

    expect(validationErrors(fn () => returnPurchase($this->owner, $purchase, [['purchase_item_id' => $itemId, 'quantity' => 1]])))
        ->toHaveKey('items.0.quantity')
        ->and($this->product->refresh()->stock)->toBe(5);
});

test('goods that were already sold cannot be sent back', function () {
    $purchase = buy($this->owner, $this->supplier, [($this->line)(5, 5_000)]);
    sell(cashier(), [['product_id' => $this->product->id, 'quantity' => 4]]);

    expect(validationErrors(fn () => returnPurchase($this->owner, $purchase, [['purchase_item_id' => $purchase->items->first()->id, 'quantity' => 2]])))
        ->toHaveKey('items.0.quantity');
});

// 2018 bug B14: a purchase return checked the debt before its lines were saved.
test('a return that clears what the shop owes marks the purchase paid', function () {
    $purchase = buy($this->owner, $this->supplier, [($this->line)(10, 5_000)], ['payment_type' => 'credit', 'due_on' => ymd(30)]);
    app(RecordSupplierPayment::class)->handle($this->owner, $purchase, ['amount' => 30_000, 'occurred_on' => ymd()]);

    $return = returnPurchase($this->owner, $purchase, [['purchase_item_id' => $purchase->items->first()->id, 'quantity' => 6]]);

    expect($return->total)->toBe(30_000)
        ->and($return->offset_amount)->toBe(20_000)
        ->and($return->refund_amount)->toBe(10_000)
        ->and($purchase->refresh()->balance())->toBe(0)
        ->and($purchase->isPaidOff())->toBeTrue();
});

test('sending goods back works the average cost back', function () {
    buy($this->owner, $this->supplier, [($this->line)(10, 1_000)]);
    $second = buy($this->owner, $this->supplier, [($this->line)(10, 2_000)]);

    returnPurchase($this->owner, $second, [['purchase_item_id' => $second->items->first()->id, 'quantity' => 10]]);

    expect($this->product->refresh()->stock)->toBe(10)
        ->and($this->product->average_cost)->toBe('1000.0000');
});

// 2018 bug B12: deleting a purchase never took its goods back out.
test('voiding a purchase takes its goods back out of stock', function () {
    buy($this->owner, $this->supplier, [($this->line)(10, 1_000)]);
    $mistake = buy($this->owner, $this->supplier, [($this->line)(10, 2_000)]);

    app(VoidPurchase::class)->handle($this->owner, $mistake, ['reason' => 'Entered twice']);

    expect($this->product->refresh()->stock)->toBe(10)
        ->and($this->product->average_cost)->toBe('1000.0000')
        ->and($mistake->refresh()->isVoided())->toBeTrue()
        ->and($mistake->balance())->toBe(0)
        ->and(Purchase::count())->toBe(2);
});

test('a purchase whose goods were already sold cannot be voided', function () {
    $purchase = buy($this->owner, $this->supplier, [($this->line)(5, 5_000)]);
    sell(cashier(), [['product_id' => $this->product->id, 'quantity' => 1]]);

    expect(validationErrors(fn () => app(VoidPurchase::class)->handle($this->owner, $purchase, ['reason' => 'Mistake'])))
        ->toHaveKey('reason')
        ->and($this->product->refresh()->stock)->toBe(4);
});
