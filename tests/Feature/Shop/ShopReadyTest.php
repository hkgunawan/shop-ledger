<?php

use App\Actions\Catalog\SaveProduct;
use App\Actions\Purchases\VoidPurchase;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Reports\ExpiryReport;
use App\Support\ShopDefaults;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;

/*
| What the real shop needed before it could run on Shop Ledger: traders
| marked by hand, the shop's own credit term, and expiry dates on seed and
| farm chemicals.
*/

beforeEach(function () {
    $this->owner = owner();
    $this->supplier = Supplier::factory()->create();
    $this->product = Product::factory()->create(['name' => 'Benih Jagung Hibrida 1 kg', 'unit' => 'bungkus']);
});

/**
 * @return list<array{product: string, quantity: int, expires_on: string}>
 */
function shelf(?int $within = null): array
{
    $report = app(ExpiryReport::class);
    $batches = $within === null ? $report->onShelf() : $report->expiringWithin($within);

    return $batches->map(fn (array $batch) => [
        'product' => $batch['product']->name,
        'quantity' => $batch['quantity'],
        'expires_on' => $batch['expires_on']->toDateString(),
    ])->all();
}

test('a customer is marked as a trader from the customers page', function () {
    $this->actingAs(admin());

    Livewire::test('pages::catalog.customers')
        ->call('edit')
        ->set('name', 'Kios Tani Makmur')
        ->set('isTrader', true)
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('Trader');

    $customer = Customer::query()->sole();
    expect($customer->is_trader)->toBeTrue();

    Livewire::test('pages::catalog.customers')
        ->call('edit', $customer->id)
        ->assertSet('isTrader', true)
        ->set('isTrader', false)
        ->call('save');

    expect($customer->refresh()->is_trader)->toBeFalse();
});

test('the owner sets the credit term and the expiry warning', function () {
    $this->actingAs($this->owner);

    Livewire::test('pages::shop-settings')
        ->assertSet('creditDays', '30')
        ->assertSet('expiryWarningDays', '60')
        ->set('creditDays', '0')
        ->call('saveDefaults')
        ->assertHasErrors('creditDays')
        ->set('creditDays', '120')
        ->set('expiryWarningDays', '90')
        ->call('saveDefaults')
        ->assertHasNoErrors();

    expect(ShopDefaults::current())->creditDays->toBe(120)->expiryWarningDays->toBe(90);
});

test('a delivery keeps its expiry date, which cannot be before the delivery', function () {
    $purchase = buy($this->owner, $this->supplier, [['product_id' => $this->product->id, 'quantity' => 10, 'unit_cost' => 80_000, 'expires_on' => ymd(200)]]);

    expect($purchase->items->first()->expires_on->toDateString())->toBe(ymd(200))
        ->and(StockMovement::query()->sole()->expires_on->toDateString())->toBe(ymd(200));

    expect(validationErrors(fn () => buy($this->owner, $this->supplier, [['product_id' => $this->product->id, 'quantity' => 1, 'unit_cost' => 1, 'expires_on' => ymd(-1)]])))
        ->toHaveKey('items.0.expires_on');
});

test('opening stock can carry an expiry date', function () {
    $product = app(SaveProduct::class)->handle($this->owner, null, [
        'category_id' => Category::factory()->create()->id,
        'name' => 'Benih Semangka 20 g',
        'sku' => null,
        'unit' => 'sachet',
        'description' => null,
        'retail_price' => 60_000,
        'trader_price' => 56_000,
        'credit_price' => 64_000,
        'min_stock' => 5,
        'opening_quantity' => 12,
        'opening_unit_cost' => 45_000,
        'opening_expires_on' => ymd(240),
    ]);

    expect(shelf())->toBe([['product' => 'Benih Semangka 20 g', 'quantity' => 12, 'expires_on' => ymd(240)]]);
});

test('the oldest stock is taken to be sold first, so the newest deliveries are what is left', function () {
    $this->product->update(['retail_price' => 95_000]);
    buy($this->owner, $this->supplier, [['product_id' => $this->product->id, 'quantity' => 10, 'unit_cost' => 80_000, 'expires_on' => ymd(20)]], ['occurred_on' => ymd(-1)]);
    buy($this->owner, $this->supplier, [['product_id' => $this->product->id, 'quantity' => 5, 'unit_cost' => 80_000, 'expires_on' => ymd(150)]]);
    sell($this->owner, [['product_id' => $this->product->id, 'quantity' => 8]]);

    expect(shelf())->toBe([
        ['product' => 'Benih Jagung Hibrida 1 kg', 'quantity' => 2, 'expires_on' => ymd(20)],
        ['product' => 'Benih Jagung Hibrida 1 kg', 'quantity' => 5, 'expires_on' => ymd(150)],
    ])->and(shelf(within: 60))->toBe([
        ['product' => 'Benih Jagung Hibrida 1 kg', 'quantity' => 2, 'expires_on' => ymd(20)],
    ]);
});

test('voided deliveries and goods sent back do not count as on the shelf', function () {
    buy($this->owner, $this->supplier, [['product_id' => $this->product->id, 'quantity' => 6, 'unit_cost' => 80_000, 'expires_on' => ymd(20)]], ['occurred_on' => ymd(-2)]);
    $sentBack = buy($this->owner, $this->supplier, [['product_id' => $this->product->id, 'quantity' => 4, 'unit_cost' => 80_000, 'expires_on' => ymd(90)]], ['occurred_on' => ymd(-1)]);
    $voided = buy($this->owner, $this->supplier, [['product_id' => $this->product->id, 'quantity' => 3, 'unit_cost' => 80_000, 'expires_on' => ymd(300)]]);

    returnPurchase($this->owner, $sentBack, [['purchase_item_id' => $sentBack->items->first()->id, 'quantity' => 1]]);
    app(VoidPurchase::class)->handle($this->owner, $voided, ['reason' => 'Wrong supplier']);

    expect($this->product->refresh()->stock)->toBe(9)
        ->and(shelf())->toBe([
            ['product' => 'Benih Jagung Hibrida 1 kg', 'quantity' => 6, 'expires_on' => ymd(20)],
            ['product' => 'Benih Jagung Hibrida 1 kg', 'quantity' => 3, 'expires_on' => ymd(90)],
        ]);
});

test('stock from a delivery without a date is left out', function () {
    buy($this->owner, $this->supplier, [['product_id' => $this->product->id, 'quantity' => 4, 'unit_cost' => 80_000, 'expires_on' => ymd(30)]], ['occurred_on' => ymd(-1)]);
    buy($this->owner, $this->supplier, [['product_id' => $this->product->id, 'quantity' => 4, 'unit_cost' => 80_000]]);
    sell($this->owner, [['product_id' => $this->product->id, 'quantity' => 5]]);

    expect(shelf())->toBe([]);
});

test('the dashboard warns the owner about stock that expires soon, and the expiry page lists it', function () {
    ShopDefaults::save(creditDays: 30, expiryWarningDays: 60);
    buy($this->owner, $this->supplier, [['product_id' => $this->product->id, 'quantity' => 4, 'unit_cost' => 80_000, 'expires_on' => ymd(10)]]);

    $this->actingAs($this->owner)->get(route('dashboard'))
        ->assertSee('Stock expiring within 60 days')
        ->assertSee('Benih Jagung Hibrida 1 kg')
        ->assertSee('10 days left');

    $this->actingAs(admin())->get(route('products.expiry'))->assertOk()->assertSee('Benih Jagung Hibrida 1 kg');

    $this->actingAs(cashier())->get(route('dashboard'))->assertDontSee('Stock expiring within');
});

test('a form sent after the session ended goes back with a message, not an error page', function () {
    Route::middleware('web')->post('/_expired-form', fn () => throw new TokenMismatchException('CSRF token mismatch.'));

    $this->from(route('login'))
        ->post('/_expired-form', ['username' => 'kasir', 'password' => 'secret'])
        ->assertRedirect(route('login'))
        ->assertSessionHas('status', 'The page was open a long time, so nothing was sent. Please try again.')
        ->assertSessionHasInput('username', 'kasir')
        ->assertSessionHasNoErrors();

    expect(session()->getOldInput('password'))->toBeNull();

    // Livewire's requests keep the 419: the page's script reloads it.
    $this->post('/_expired-form', [], ['X-Livewire' => '1'])->assertStatus(419);
    $this->postJson('/_expired-form')->assertStatus(419);
});

test('the sign-in page can say the session ended', function () {
    $this->get(route('login'))->assertOk()->assertSee('id="session-ended"', false)
        ->assertSee('You were signed out because the page was open a long time.');
});
