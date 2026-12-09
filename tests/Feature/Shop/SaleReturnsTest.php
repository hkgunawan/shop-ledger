<?php

use App\Actions\Purchases\RecordPurchase;
use App\Actions\Sales\RecordCustomerPayment;
use App\Actions\Sales\VoidSale;
use App\Actions\Sales\WriteOffSale;
use App\Enums\CustomerPaymentType;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Supplier;
use App\Reports\CashBook;
use App\Reports\DateRange;
use App\Reports\ProfitAndLoss;

beforeEach(function () {
    $this->owner = owner();
    $this->cashier = cashier();
    $this->customer = Customer::factory()->create();
    $this->product = Product::factory()
        ->prices(retail: 10_000, trader: 9_000, credit: 11_000)
        ->withStock(10, 7_000, $this->owner)
        ->create();
    $this->line = fn (int $quantity, array $extra = []): array => ['product_id' => $this->product->id, 'quantity' => $quantity] + $extra;
});

// 2018 bug B15: a sales return was capped by today's stock, so a sold-out item could not come back.
test('a sold-out item can still be returned', function () {
    $sale = sell($this->cashier, [($this->line)(10)]);
    expect($this->product->refresh()->stock)->toBe(0);

    $return = returnSale($this->cashier, $sale, [['sale_item_id' => $sale->items->first()->id, 'quantity' => 2]]);

    expect($this->product->refresh()->stock)->toBe(2)
        ->and($return->total)->toBe(20_000)
        ->and($return->offset_amount)->toBe(0)
        ->and($return->refund_amount)->toBe(20_000);
});

test('a line cannot be returned more often than it was sold', function () {
    $sale = sell($this->cashier, [($this->line)(3)]);
    $itemId = $sale->items->first()->id;

    returnSale($this->cashier, $sale, [['sale_item_id' => $itemId, 'quantity' => 2]]);

    expect(validationErrors(fn () => returnSale($this->cashier, $sale, [['sale_item_id' => $itemId, 'quantity' => 2]])))
        ->toHaveKey('items.0.quantity');

    returnSale($this->cashier, $sale, [['sale_item_id' => $itemId, 'quantity' => 1]]);

    expect($this->product->refresh()->stock)->toBe(10);
});

test('a return on a credit sale first lowers the debt, and only the rest is paid back', function () {
    $sale = sellOnCredit($this->cashier, $this->customer, [($this->line)(3)]);
    app(RecordCustomerPayment::class)->handle($this->cashier, $sale, ['amount' => 25_000, 'occurred_on' => ymd()]);

    $return = returnSale($this->cashier, $sale, [['sale_item_id' => $sale->items->first()->id, 'quantity' => 1]]);

    expect($return->total)->toBe(11_000)
        ->and($return->offset_amount)->toBe(8_000)
        ->and($return->refund_amount)->toBe(3_000)
        ->and($sale->payments()->where('type', CustomerPaymentType::ReturnOffset)->sum('amount'))->toBe(8_000);
});

// 2018 bug B14: a return that cleared the whole debt did not mark the sale as paid.
test('a return that clears the whole debt marks the sale paid', function () {
    $sale = sellOnCredit($this->cashier, $this->customer, [($this->line)(2)]);

    $return = returnSale($this->cashier, $sale, [['sale_item_id' => $sale->items->first()->id, 'quantity' => 2]]);

    expect($return->offset_amount)->toBe(22_000)
        ->and($return->refund_amount)->toBe(0)
        ->and($sale->refresh()->balance())->toBe(0)
        ->and($sale->paid_off_on?->toDateString())->toBe(ymd());
});

test('money back follows the discount, and the parts add up to the line exactly', function () {
    $sale = sell($this->cashier, [($this->line)(3, ['discount' => 1_000])]);
    $itemId = $sale->items->first()->id;

    $values = collect([1, 1, 1])->map(
        fn (int $quantity) => returnSale($this->cashier, $sale, [['sale_item_id' => $itemId, 'quantity' => $quantity]])->total,
    );

    expect($values->all())->toBe([9_666, 9_666, 9_668])
        ->and($values->sum())->toBe(29_000);
});

test('returned goods go back into stock at the cost they left at', function () {
    $sale = sell($this->cashier, [($this->line)(4)]);
    app(RecordPurchase::class)->handle($this->owner, [
        'supplier_id' => Supplier::factory()->create()->id,
        'payment_type' => 'cash',
        'occurred_on' => ymd(),
        'items' => [['product_id' => $this->product->id, 'quantity' => 6, 'unit_cost' => 10_000]],
    ]);
    expect($this->product->refresh()->average_cost)->toBe('8500.0000');

    returnSale($this->cashier, $sale, [['sale_item_id' => $sale->items->first()->id, 'quantity' => 4]]);

    // (12 × 8 500 + 4 × 7 000) / 16
    expect($this->product->refresh()->stock)->toBe(16)
        ->and($this->product->average_cost)->toBe('8125.0000');
});

test('items from another sale cannot be returned', function () {
    $sale = sell($this->cashier, [($this->line)(1)]);
    $other = sell($this->cashier, [($this->line)(1)]);

    expect(validationErrors(fn () => returnSale($this->cashier, $sale, [['sale_item_id' => $other->items->first()->id, 'quantity' => 1]])))
        ->toHaveKey('items.0.sale_item_id');
});

test('a voided sale cannot take returns', function () {
    $sale = sell($this->cashier, [($this->line)(1)]);
    app(VoidSale::class)->handle($this->owner, $sale, ['reason' => 'Mistake']);

    expect(validationErrors(fn () => returnSale($this->cashier, $sale, [['sale_item_id' => $sale->items->first()->id, 'quantity' => 1]])))
        ->toHaveKey('items');
});

test('goods returned after a write-off take back the write-off, and no cash is paid out', function () {
    // 2 × 11 000 on credit, nothing paid, the owner writes the debt off, then the goods come back.
    $sale = sellOnCredit($this->cashier, $this->customer, [($this->line)(2)]);
    app(WriteOffSale::class)->handle($this->owner, $sale, ['reason' => 'Customer moved away', 'occurred_on' => ymd()]);

    $return = returnSale($this->cashier, $sale, [['sale_item_id' => $sale->items->first()->id, 'quantity' => 2]]);

    $today = DateRange::fromInput(ymd(), ymd());
    $profit = app(ProfitAndLoss::class)->handle($today);

    expect($return->total)->toBe(22_000)
        ->and($return->offset_amount)->toBe(0)
        ->and($return->write_off_reversed)->toBe(22_000)
        ->and($return->refund_amount)->toBe(0)
        ->and(app(CashBook::class)->handle($today)['closing'])->toBe(0)
        ->and($profit['write_offs_reversed'])->toBe(22_000)
        // The goods came back and no money moved: nothing was gained or lost.
        ->and($profit['net_profit'])->toBe(0)
        ->and($sale->refresh()->balance())->toBe(0)
        ->and($sale->writtenOff())->toBe(0);
});

test('after a write-off, cash comes back only for what the customer really paid', function () {
    $sale = sellOnCredit($this->cashier, $this->customer, [($this->line)(4)]); // 44 000
    app(RecordCustomerPayment::class)->handle($this->cashier, $sale, ['amount' => 10_000, 'occurred_on' => ymd()]);
    app(WriteOffSale::class)->handle($this->owner, $sale, ['reason' => 'Gave up on the rest', 'occurred_on' => ymd()]); // 34 000
    $itemId = $sale->items->first()->id;

    // Half comes back: it all goes against the write-off.
    $first = returnSale($this->cashier, $sale, [['sale_item_id' => $itemId, 'quantity' => 2]]);
    // The other half: the rest of the write-off, then the 10 000 really paid, in cash.
    $second = returnSale($this->cashier, $sale, [['sale_item_id' => $itemId, 'quantity' => 2]]);

    expect([$first->write_off_reversed, $first->refund_amount])->toBe([22_000, 0])
        ->and([$second->write_off_reversed, $second->refund_amount])->toBe([12_000, 10_000])
        ->and($sale->refresh()->writtenOff())->toBe(0);
});
