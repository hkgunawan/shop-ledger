<?php

use App\Actions\Sales\RecordCustomerPayment;
use App\Actions\Sales\WriteOffSale;
use App\Enums\CustomerPaymentType;
use App\Models\Customer;
use App\Models\Product;
use App\Reports\CashBook;
use App\Reports\DateRange;
use App\Reports\ProfitAndLoss;

/*
| A customer who paid after the debt was written off used to be turned
| away: the money had to go in the cash book as other income, and only the
| owner could do that. Now the payment is taken like any other, and it
| takes back that much of the write-off.
*/

beforeEach(function () {
    $this->owner = owner();
    $this->cashier = cashier();
    $product = Product::factory()
        ->prices(retail: 10_000, trader: 9_000, credit: 11_000)
        ->withStock(50, 7_000, $this->owner)
        ->create();

    // 2 × 11 000 on credit, never paid, then written off.
    $this->sale = sellOnCredit($this->cashier, Customer::factory()->create(['name' => 'Pak Darto']), [['product_id' => $product->id, 'quantity' => 2]]);
    app(WriteOffSale::class)->handle($this->owner, $this->sale, ['reason' => 'Moved away', 'occurred_on' => ymd()]);

    $this->pay = fn (int $amount) => app(RecordCustomerPayment::class)->handle($this->cashier, $this->sale, ['amount' => $amount, 'occurred_on' => ymd()]);
});

test('a payment after a write-off is cash, and takes back that much of the write-off', function () {
    $payment = ($this->pay)(10_000);

    $book = app(CashBook::class)->handle(DateRange::today());
    $report = app(ProfitAndLoss::class)->handle(DateRange::today());

    expect($payment->type)->toBe(CustomerPaymentType::Recovery)
        ->and($this->sale->balance())->toBe(0)
        ->and($this->sale->writtenOff())->toBe(12_000)
        ->and($book['total_in'])->toBe(10_000)
        ->and($book['lines']->pluck('description')->all())->toBe(['Payment after write-off from Pak Darto for '.$this->sale->number()])
        ->and($report['write_offs'])->toBe(22_000)
        ->and($report['write_offs_recovered'])->toBe(10_000)
        // 22 000 sold at a cost of 14 000, 22 000 written off, 10 000 of it paid after all.
        ->and($report['net_profit'])->toBe(22_000 - 14_000 - 22_000 + 10_000);
});

test('it can be no more than what is still written off', function () {
    ($this->pay)(20_000);

    expect(validationErrors(fn () => ($this->pay)(2_001))['amount'])->toBe(['The amount is more than what was written off (Rp 2,000).']);

    ($this->pay)(2_000);

    expect($this->sale->writtenOff())->toBe(0)
        ->and(validationErrors(fn () => ($this->pay)(1))['amount'])->toBe(['This sale is already paid off.']);
});

test('goods brought back after a late payment give back what was paid, and no more', function () {
    ($this->pay)(10_000);

    $return = returnSale($this->cashier, $this->sale, [['sale_item_id' => $this->sale->items->first()->id, 'quantity' => 2]]);
    $book = app(CashBook::class)->handle(DateRange::today());

    expect($return->offset_amount)->toBe(0)
        ->and($return->write_off_reversed)->toBe(12_000)
        ->and($return->refund_amount)->toBe(10_000)
        ->and($this->sale->writtenOff())->toBe(0)
        ->and($book['closing'])->toBe(0);
});

test('the sale page shows the late payment, and what is still written off', function () {
    ($this->pay)(10_000);

    $this->actingAs($this->cashier)
        ->get(route('sales.show', $this->sale))
        ->assertOk()
        ->assertSeeInOrder([__('Write-off'), __('Paid after write-off')])
        ->assertSeeInOrder([__('Of which written off'), 'Rp 12,000'])
        ->assertSee(__('This debt was written off. If the customer pays after all, up to :amount, the payment takes back that much of the write-off.', ['amount' => 'Rp 12,000']));
});
