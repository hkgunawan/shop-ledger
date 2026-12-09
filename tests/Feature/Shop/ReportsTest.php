<?php

use App\Actions\Cash\RecordCashEntry;
use App\Actions\Cash\VoidCashEntry;
use App\Actions\Purchases\RecordSupplierPayment;
use App\Actions\Sales\RecordCustomerPayment;
use App\Actions\Sales\VoidSale;
use App\Actions\Sales\WriteOffSale;
use App\Actions\Stock\CountStock;
use App\Enums\CashEntryKind;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Supplier;
use App\Reports\CashBook;
use App\Reports\DateRange;
use App\Reports\OpenBalances;
use App\Reports\ProfitAndLoss;
use App\Reports\Reminders;
use App\Reports\StockReport;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->owner = owner();
    $this->cashier = cashier();
    $this->customer = Customer::factory()->create(['name' => 'Pak Darto']);
    $this->supplier = Supplier::factory()->create(['name' => 'CV Tani Makmur']);
    $this->product = Product::factory()
        ->prices(retail: 10_000, trader: 9_000, credit: 11_000)
        ->withStock(50, 7_000, $this->owner)
        ->create();
    $this->line = fn (int $quantity, array $extra = []): array => ['product_id' => $this->product->id, 'quantity' => $quantity] + $extra;
    $this->cash = fn (CashEntryKind $kind, int $amount, string $description, int $daysAgo = 0) => app(RecordCashEntry::class)->handle($this->owner, [
        'occurred_on' => ymd(-$daysAgo),
        'kind' => $kind->value,
        'amount' => $amount,
        'description' => $description,
    ]);
});

// 2018 bug B18: every report opened on Nov 2017 – Feb 2018.
test('reports open on the current month and refuse bad dates', function (mixed $from, mixed $to) {
    $range = DateRange::fromInput($from, $to);

    expect($range->from->toDateString())->toBe(CarbonImmutable::today()->startOfMonth()->toDateString())
        ->and($range->to->toDateString())->toBe(ymd());
})->with([
    'nothing given' => [null, null],
    'not dates' => ['yesterday', "2026-12-01' OR 1=1 --"],
    'impossible dates' => ['2026-02-31', '2026-13-01'],
    'arrays' => [['2026-01-01'], ['x']],
]);

test('a range given backwards is turned around', function () {
    $range = DateRange::fromInput('2026-03-31', '2026-03-01');

    expect($range->bounds())->toBe(['2026-03-01', '2026-03-31']);
});

// 2018 bug B16: the cash book dropped hand-typed entries, counted write-offs and
// return offsets as cash, and counted returns on credit purchases as cash.
test('the cash book holds only real cash, with opening and closing balances', function () {
    // Before the period: the owner's starting cash and one cash sale.
    ($this->cash)(CashEntryKind::OwnerIn, 1_000_000, 'Starting cash', daysAgo: 10);
    sell($this->owner, [($this->line)(1)], ['occurred_on' => ymd(-10)]);

    // In the period.
    $cashSale = sell($this->cashier, [($this->line)(2)]);                                   // +20 000
    $credit = sellOnCredit($this->cashier, $this->customer, [($this->line)(2)]);             // not cash
    app(RecordCustomerPayment::class)->handle($this->cashier, $credit, ['amount' => 5_000, 'occurred_on' => ymd()]); // +5 000
    app(WriteOffSale::class)->handle($this->owner, $credit, ['reason' => 'Moved away', 'occurred_on' => ymd()]);      // not cash
    ($this->cash)(CashEntryKind::Expense, 3_000, 'Plastic bags');                            // -3 000
    ($this->cash)(CashEntryKind::OwnerOut, 100_000, 'Taken home');                           // -100 000
    $mistake = ($this->cash)(CashEntryKind::Income, 999, 'Typo');
    app(VoidCashEntry::class)->handle($this->owner, $mistake, ['reason' => 'Typo']);         // left out

    $purchase = buy($this->owner, $this->supplier, [['product_id' => $this->product->id, 'quantity' => 10, 'unit_cost' => 5_000]], ['payment_type' => 'credit', 'due_on' => ymd(30)]);
    app(RecordSupplierPayment::class)->handle($this->owner, $purchase, ['amount' => 40_000, 'occurred_on' => ymd()]); // -40 000
    returnPurchase($this->owner, $purchase, [['purchase_item_id' => $purchase->items->first()->id, 'quantity' => 4]]); // 10 000 offset, +10 000 cash
    returnSale($this->cashier, $cashSale, [['sale_item_id' => $cashSale->items->first()->id, 'quantity' => 1]]);       // -10 000

    $book = app(CashBook::class)->handle(new DateRange(CarbonImmutable::today()->subDays(5), CarbonImmutable::today()));

    expect($book['opening'])->toBe(1_010_000)
        ->and($book['total_in'])->toBe(35_000)
        ->and($book['total_out'])->toBe(153_000)
        ->and($book['closing'])->toBe(892_000)
        ->and($book['lines'])->toHaveCount(7)
        ->and($book['lines']->last()->balance)->toBe(892_000)
        ->and($book['lines']->pluck('description')->implode(' | '))
        ->toContain('Plastic bags')
        ->not->toContain('Typo')
        ->not->toContain('Moved away');
});

// 2018 bug B17: profit and loss ignored returns and other income.
test('profit and loss counts discounts, returns, their cost, other income, expenses, write-offs and stock counts', function () {
    $sale = sell($this->cashier, [($this->line)(3, ['discount' => 1_000])]);          // 30 000 − 1 000, cost 21 000
    returnSale($this->cashier, $sale, [['sale_item_id' => $sale->items->first()->id, 'quantity' => 1]]); // −9 666, cost back 7 000
    $credit = sellOnCredit($this->cashier, $this->customer, [($this->line)(2)]);       // 22 000, cost 14 000
    app(WriteOffSale::class)->handle($this->owner, $credit, ['reason' => 'Gone', 'occurred_on' => ymd()]); // write-off 22 000
    $voided = sell($this->cashier, [($this->line)(1)]);
    app(VoidSale::class)->handle($this->owner, $voided, ['reason' => 'Mistake']);       // left out
    ($this->cash)(CashEntryKind::Income, 5_000, 'Sold empty sacks');
    ($this->cash)(CashEntryKind::Expense, 2_000, 'Electricity');
    ($this->cash)(CashEntryKind::OwnerOut, 50_000, 'Taken home');                       // not an expense
    ($this->cash)(CashEntryKind::OwnerIn, 70_000, 'Capital');                           // not income
    app(CountStock::class)->handle($this->owner, $this->product, ['counted_quantity' => 45, 'notes' => 'One bag torn']); // −1 × 7 000

    $report = app(ProfitAndLoss::class)->handle(DateRange::thisMonth());

    expect($report)->toBe([
        'gross_sales' => 52_000,
        'discounts' => 1_000,
        'returns' => 9_666,
        'net_sales' => 41_334,
        'cost_of_sales' => 35_000,
        'returned_cost' => 7_000,
        'net_cost' => 28_000,
        'gross_profit' => 13_334,
        'other_income' => 5_000,
        'expenses' => 2_000,
        'write_offs' => 22_000,
        'write_offs_reversed' => 0,
        'write_offs_recovered' => 0,
        'stock_adjustments' => -7_000,
        'net_profit' => -12_666,
    ]);
});

test('receivables list what each customer still owes, with the late part', function () {
    $other = Customer::factory()->create();
    $late = sellOnCredit($this->owner, $this->customer, [($this->line)(1)], ['occurred_on' => ymd(-10), 'due_on' => ymd(-3)]); // 11 000, late
    $soon = sellOnCredit($this->cashier, $this->customer, [($this->line)(2)], ['due_on' => ymd(5)]);                            // 22 000
    app(RecordCustomerPayment::class)->handle($this->cashier, $soon, ['amount' => 2_000, 'occurred_on' => ymd()]);
    $paid = sellOnCredit($this->cashier, $other, [($this->line)(1)]);
    app(RecordCustomerPayment::class)->handle($this->cashier, $paid, ['amount' => 11_000, 'occurred_on' => ymd()]);
    sell($this->cashier, [($this->line)(1)]);

    $receivables = app(OpenBalances::class)->receivables();

    expect($receivables)->toHaveCount(1)
        ->and($receivables[0]['customer']->is($this->customer))->toBeTrue()
        ->and($receivables[0]['total'])->toBe(31_000)
        ->and($receivables[0]['overdue'])->toBe(11_000)
        ->and($receivables[0]['sales']->pluck('id')->all())->toBe([$late->id, $soon->id]);
});

test('payables list what the shop still owes each supplier', function () {
    $purchase = buy($this->owner, $this->supplier, [['product_id' => $this->product->id, 'quantity' => 10, 'unit_cost' => 5_000]], ['payment_type' => 'credit', 'due_on' => ymd(30)]);
    app(RecordSupplierPayment::class)->handle($this->owner, $purchase, ['amount' => 15_000, 'occurred_on' => ymd()]);

    $payables = app(OpenBalances::class)->payables();

    expect($payables)->toHaveCount(1)
        ->and($payables[0]['total'])->toBe(35_000)
        ->and($payables[0]['overdue'])->toBe(0);
});

// 2018 bug B10: the debt reminders were always empty.
test('the dashboard reminds about debts due within ten days, late debts and low stock', function () {
    $late = sellOnCredit($this->owner, $this->customer, [($this->line)(1)], ['occurred_on' => ymd(-10), 'due_on' => ymd(-1)]);
    $soon = sellOnCredit($this->cashier, $this->customer, [($this->line)(1)], ['due_on' => ymd(10)]);
    sellOnCredit($this->cashier, $this->customer, [($this->line)(1)], ['due_on' => ymd(11)]);
    $paid = sellOnCredit($this->cashier, $this->customer, [($this->line)(1)], ['due_on' => ymd(2)]);
    app(RecordCustomerPayment::class)->handle($this->cashier, $paid, ['amount' => 11_000, 'occurred_on' => ymd()]);

    $supplierDebt = buy($this->owner, $this->supplier, [['product_id' => $this->product->id, 'quantity' => 1, 'unit_cost' => 5_000]], ['payment_type' => 'credit', 'due_on' => ymd(3)]);

    $low = Product::factory()->withStock(5, 1_000, $this->owner)->create(['min_stock' => 10]);
    Product::factory()->withStock(20, 1_000, $this->owner)->create(['min_stock' => 10]);
    Product::factory()->archived()->create(['min_stock' => 10]);

    $reminders = app(Reminders::class);

    expect($reminders->customerDebtsDue()->pluck('id')->all())->toBe([$late->id, $soon->id])
        ->and($reminders->supplierDebtsDue()->pluck('id')->all())->toBe([$supplierDebt->id])
        ->and($reminders->lowStock()->pluck('id')->all())->toBe([$low->id]);
});

test('stock is valued at average cost, exact to the rupiah', function () {
    $other = Product::factory()->withStock(1, 1_000, $this->owner)->create();
    buy($this->owner, $this->supplier, [['product_id' => $other->id, 'quantity' => 2, 'unit_cost' => 1_001]]);

    // 50 × 7 000 + 3 × 1 000.6667
    expect(app(StockReport::class)->handle()['value'])->toBe(353_002);
});

test('the stock card runs in date order, even for entries dated in the past', function () {
    $product = Product::factory()->create();
    buy($this->owner, $this->supplier, [['product_id' => $product->id, 'quantity' => 10, 'unit_cost' => 1_000]], ['occurred_on' => ymd(-4)]);
    sell($this->cashier, [['product_id' => $product->id, 'quantity' => 3]]);
    buy($this->owner, $this->supplier, [['product_id' => $product->id, 'quantity' => 5, 'unit_cost' => 1_000]], ['occurred_on' => ymd(-2)]);

    $card = app(StockReport::class)->card($product, new DateRange(CarbonImmutable::today()->subDays(3), CarbonImmutable::today()));

    expect($card['opening'])->toBe(10)
        ->and(array_column($card['lines'], 'stock'))->toBe([15, 12])
        ->and($card['closing'])->toBe($product->refresh()->stock);
});
