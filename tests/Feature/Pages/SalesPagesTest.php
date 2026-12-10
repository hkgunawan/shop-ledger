<?php

use App\Models\Customer;
use App\Models\Product;
use App\Support\ShopDefaults;
use Livewire\Livewire;

beforeEach(function () {
    $this->owner = owner();
    $this->cashier = cashier();
    $this->customer = Customer::factory()->create(['name' => 'Bu Sri']);
    $this->product = Product::factory()
        ->prices(retail: 10_000, trader: 9_000, credit: 11_000)
        ->withStock(20, 7_000, $this->owner)
        ->create(['name' => 'Rice seed 5 kg', 'sku' => 'RS5']);
});

test('the sales pages and the receipt load', function () {
    $sale = sellOnCredit($this->cashier, $this->customer, [['product_id' => $this->product->id, 'quantity' => 2]], ['due_on' => ymd(3)]);
    $this->actingAs($this->cashier);

    $this->get(route('dashboard'))->assertOk()->assertSee('Bu Sri');
    $this->get(route('sales.index'))->assertOk()->assertSee($sale->number());
    $this->get(route('sales.create'))->assertOk();
    $this->get(route('sales.show', $sale))->assertOk()->assertSee('Rice seed 5 kg');
    $this->get(route('sales.receipt', $sale))->assertOk()->assertSee($sale->number())->assertSee('22,000');
});

test('the counter screen sells at the right price and saves the sale', function () {
    $this->actingAs($this->cashier);

    $trader = Customer::factory()->trader()->create(['name' => 'Kios Tani Makmur']);

    Livewire::test('pages::sales.create')
        ->call('addCode', 'RS5')
        ->set('lines.0.quantity', 3)
        ->set('lines.0.discount', '1.000')
        ->assertSee('29,000')
        ->set('customerId', (string) $this->customer->id)
        ->assertSee('29,000')
        ->set('customerId', (string) $trader->id)
        ->assertSee('26,000')
        ->assertSee('Kios Tani Makmur · Trader')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect();

    expect($this->product->refresh()->stock)->toBe(17);
});

test('a scanned code adds the product, again and again, and says so when nothing matches', function () {
    $this->actingAs($this->cashier);
    Product::factory()->create(['name' => 'Watermelon seed', 'sku' => 'WM1', 'stock' => 0]);

    Livewire::test('pages::sales.create')
        ->call('addCode', ' RS5 ')
        ->call('addCode', 'RS5')
        ->call('addCode', 'RS5')
        ->assertSet('lines.0.quantity', 3)
        ->assertCount('lines', 1)
        ->call('addCode', 'NOPE-123')
        ->assertCount('lines', 1)
        ->call('addCode', 'WM1')
        ->assertCount('lines', 1)
        ->call('addCode', '')
        ->assertCount('lines', 1);
});

test('the suggested due date for credit follows the shop setting', function () {
    $this->actingAs($this->cashier);
    ShopDefaults::save(creditDays: 120, expiryWarningDays: 60);

    Livewire::test('pages::sales.create')->assertSet('dueOn', ymd(120));
});

test('the counter screen shows the stock error next to the line', function () {
    $this->actingAs($this->cashier);

    Livewire::test('pages::sales.create')
        ->call('add', $this->product->id)
        ->set('lines.0.quantity', 99)
        ->call('save')
        ->assertHasErrors('items.0.quantity');
});

test('a payment and a return can be recorded from the sale page', function () {
    $sale = sellOnCredit($this->cashier, $this->customer, [['product_id' => $this->product->id, 'quantity' => 2]]);
    $this->actingAs($this->cashier);

    Livewire::test('pages::sales.show', ['sale' => $sale])
        ->set('amount', 'Rp 5.000')
        ->call('recordPayment')
        ->assertHasNoErrors()
        ->set('returnQuantities.'.$sale->items->first()->id, 5)
        ->call('recordReturn')
        ->assertHasErrors('returnQuantities.'.$sale->items->first()->id)
        ->set('returnQuantities.'.$sale->items->first()->id, 1)
        ->call('recordReturn')
        ->assertHasNoErrors();

    expect($sale->refresh()->balance())->toBe(6_000);
});

test('a cashier sees no write-off or void buttons, and cannot call them', function () {
    $sale = sellOnCredit($this->cashier, $this->customer, [['product_id' => $this->product->id, 'quantity' => 1]]);
    $this->actingAs($this->cashier);

    Livewire::test('pages::sales.show', ['sale' => $sale])
        ->assertDontSee(__('Write off this debt'))
        ->set('writeOffReason', 'Sneaky')
        ->call('writeOff')
        ->assertForbidden();

    expect($sale->refresh()->balance())->toBe(11_000);
});
