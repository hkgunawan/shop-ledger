<?php

use App\Actions\Cash\RecordCashEntry;
use App\Actions\Sales\RecordCustomerPayment;
use App\Actions\Sales\RecordSaleReturn;
use App\Enums\CashEntryKind;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Supplier;
use App\Support\CashierLimits;
use Livewire\Livewire;

/*
| The shop rules settled after the December review: a cashier sees only
| today's cash, may date a sale, payment or return at most a day back, and
| may take at most 10% off a line. The owner is never limited, and sets
| both limits on the shop details page.
*/

beforeEach(function () {
    $this->owner = owner();
    $this->cashier = cashier();
    $this->product = Product::factory()
        ->prices(retail: 10_000, trader: 9_000, credit: 11_000)
        ->withStock(50, 7_000, $this->owner)
        ->create();
    $this->line = fn (int $quantity, array $extra = []): array => ['product_id' => $this->product->id, 'quantity' => $quantity] + $extra;
    $this->takenHome = fn () => app(RecordCashEntry::class)->handle($this->owner, [
        'occurred_on' => ymd(-3),
        'kind' => CashEntryKind::OwnerOut->value,
        'amount' => 500_000,
        'description' => 'Taken home',
    ]);
});

test('a cashier sees only today in the cash book, whatever dates are asked for', function () {
    ($this->takenHome)();
    sell($this->cashier, [($this->line)(1)]);
    $this->actingAs($this->cashier);

    Livewire::withQueryParams(['from' => ymd(-30), 'to' => ymd()])
        ->test('pages::cash.index')
        ->assertSet('from', ymd())
        ->assertSee(__('Today only, to check the drawer. Earlier days are for the owner.'))
        ->assertSee('Cash sale S-')
        ->assertDontSee('Taken home')
        ->set('from', ymd(-30))
        ->assertSet('from', ymd())
        ->assertDontSee('Taken home');
});

test('the owner sees the cash book for any period', function () {
    ($this->takenHome)();
    $this->actingAs($this->owner);

    Livewire::withQueryParams(['from' => ymd(-30), 'to' => ymd()])
        ->test('pages::cash.index')
        ->assertSet('from', ymd(-30))
        ->assertSee('Taken home')
        ->assertDontSee(__('Today only, to check the drawer. Earlier days are for the owner.'));
});

test('a cash purchase is in the cashier\'s cash book, without a link to a page the cashier cannot open', function () {
    $purchase = buy($this->owner, Supplier::factory()->create(), [['product_id' => $this->product->id, 'quantity' => 1, 'unit_cost' => 5_000]]);

    $this->actingAs($this->cashier)
        ->get(route('cash.index'))
        ->assertOk()
        ->assertSee('Cash purchase '.$purchase->number())
        ->assertDontSee(route('purchases.show', $purchase));

    $this->actingAs($this->owner)
        ->get(route('cash.index'))
        ->assertSee(route('purchases.show', $purchase));
});

test('a cashier can date a sale today or yesterday, but no further back', function () {
    expect(sell($this->cashier, [($this->line)(1)], ['occurred_on' => ymd(-1)])->occurred_on->toDateString())->toBe(ymd(-1));

    $errors = validationErrors(fn () => sell($this->cashier, [($this->line)(1)], ['occurred_on' => ymd(-2)]));

    expect($errors['occurred_on'])->toBe(['The earliest date you can use is '.now()->subDay()->translatedFormat('j M Y').'. Ask the owner to enter an earlier one.']);
});

test('the owner can date a sale any day in the past', function () {
    expect(sell($this->owner, [($this->line)(1)], ['occurred_on' => ymd(-90)])->occurred_on->toDateString())->toBe(ymd(-90));
});

test('the same limit holds for a customer payment and a return', function () {
    $sale = sellOnCredit($this->owner, Customer::factory()->create(), [($this->line)(2)], ['occurred_on' => ymd(-10)]);
    $item = ['sale_item_id' => $sale->items->first()->id, 'quantity' => 1];

    expect(validationErrors(fn () => app(RecordCustomerPayment::class)->handle($this->cashier, $sale, ['amount' => 1_000, 'occurred_on' => ymd(-2)])))->toHaveKey('occurred_on')
        ->and(validationErrors(fn () => app(RecordSaleReturn::class)->handle($this->cashier, $sale, ['occurred_on' => ymd(-2), 'items' => [$item]])))->toHaveKey('occurred_on');

    app(RecordCustomerPayment::class)->handle($this->cashier, $sale, ['amount' => 1_000, 'occurred_on' => ymd(-1)]);
    app(RecordSaleReturn::class)->handle($this->cashier, $sale, ['occurred_on' => ymd(-1), 'items' => [$item]]);

    expect($sale->returns()->count())->toBe(1)
        ->and($sale->balance())->toBe(22_000 - 1_000 - 11_000);
});

test('the owner sets how far back a cashier may go, and 0 means today only', function () {
    CashierLimits::save(discountPercent: 10, daysBack: 0);

    expect(validationErrors(fn () => sell($this->cashier, [($this->line)(1)], ['occurred_on' => ymd(-1)]))['occurred_on'])
        ->toBe(["Only today's date can be used. Ask the owner to enter an earlier one."]);

    CashierLimits::save(discountPercent: 10, daysBack: 7);

    expect(sell($this->cashier, [($this->line)(1)], ['occurred_on' => ymd(-7)])->occurred_on->toDateString())->toBe(ymd(-7));
});

test('a cashier can take up to 10% off a line, and the owner the whole line', function () {
    // 3 × 10 000 = 30 000, so 10% is 3 000.
    expect(sell($this->cashier, [($this->line)(3, ['discount' => 3_000])])->total)->toBe(27_000);

    expect(validationErrors(fn () => sell($this->cashier, [($this->line)(3, ['discount' => 3_001])]))['items.0.discount'])
        ->toBe(['Up to Rp 3,000 (10%). Ask the owner for more.']);

    expect(sell($this->owner, [($this->line)(3, ['discount' => 30_000])])->total)->toBe(0);
});

test('the owner sets the discount limit, and 0 means only the owner gives discounts', function () {
    CashierLimits::save(discountPercent: 0, daysBack: 1);

    expect(validationErrors(fn () => sell($this->cashier, [($this->line)(1, ['discount' => 1])]))['items.0.discount'])
        ->toBe(['Only the owner can give a discount.']);

    CashierLimits::save(discountPercent: 25, daysBack: 1);

    expect(sell($this->cashier, [($this->line)(4, ['discount' => 10_000])])->total)->toBe(30_000);
});

test('the counter screen tells a cashier the limits, and not the owner', function () {
    $this->actingAs($this->cashier)
        ->get(route('sales.create'))
        ->assertSee(__('You can take up to :percent% off each line.', ['percent' => 10]))
        ->assertSee('min="'.ymd(-1).'"', escape: false);

    $this->actingAs($this->owner)
        ->get(route('sales.create'))
        ->assertDontSee(__('You can take up to :percent% off each line.', ['percent' => 10]))
        ->assertDontSee('min="'.ymd(-1).'"', escape: false);
});

test('the owner changes both limits on the shop details page, within sensible bounds', function () {
    $this->actingAs($this->owner);

    Livewire::test('pages::shop-settings')
        ->assertSet('discountPercent', '10')
        ->assertSet('daysBack', '1')
        ->set('discountPercent', '101')
        ->set('daysBack', '32')
        ->call('saveLimits')
        ->assertHasErrors(['discountPercent', 'daysBack']);

    expect(CashierLimits::current())->toEqual(new CashierLimits(discountPercent: 10, daysBack: 1));

    Livewire::test('pages::shop-settings')
        ->set('discountPercent', '5')
        ->set('daysBack', '3')
        ->call('saveLimits')
        ->assertHasNoErrors();

    expect(CashierLimits::current())->toEqual(new CashierLimits(discountPercent: 5, daysBack: 3));
});

test('a cashier cannot change the limits', function () {
    $this->actingAs($this->cashier);

    Livewire::test('pages::shop-settings')
        ->set('discountPercent', '100')
        ->call('saveLimits')
        ->assertForbidden();

    expect(CashierLimits::current()->discountPercent)->toBe(10);
});
