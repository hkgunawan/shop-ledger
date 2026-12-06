<?php

use App\Enums\CashEntryKind;
use App\Enums\Role;
use App\Models\CashEntry;
use App\Models\Customer;
use App\Models\Product;
use App\Models\User;
use App\Support\ShopProfile;
use Livewire\Livewire;

test('an admin creates a cashier account, but cannot pick the owner role', function () {
    $this->actingAs(admin());

    Livewire::test('pages::users.index')
        ->call('edit')
        ->assertDontSee('<option value="owner"', false)
        ->set('name', 'Rina')
        ->set('username', 'Rina')
        ->set('password', 'kasir-rina-1')
        ->set('password_confirmation', 'kasir-rina-1')
        ->call('save')
        ->assertHasNoErrors();

    expect(User::query()->where('username', 'rina')->sole()->role)->toBe(Role::Cashier);
});

test('a password must be repeated correctly', function () {
    $this->actingAs(owner());

    Livewire::test('pages::users.index')
        ->call('edit')
        ->set('name', 'Rina')
        ->set('username', 'rina')
        ->set('password', 'kasir-rina-1')
        ->set('password_confirmation', 'something-else')
        ->call('save')
        ->assertHasErrors('password');
});

test('the owner adds an expense in the cash book and can void it', function () {
    $owner = owner();
    $this->actingAs($owner);

    $page = Livewire::test('pages::cash.index')
        ->set('kind', CashEntryKind::Expense->value)
        ->set('amount', '150.000')
        ->set('description', 'Electricity')
        ->call('addEntry')
        ->assertHasNoErrors()
        ->assertSee('Electricity');

    $entry = CashEntry::query()->sole();
    expect($entry->amount)->toBe(150_000);

    $page->call('startVoid', $entry->id)
        ->set('voidReason', 'Paid twice by mistake')
        ->call('voidEntry')
        ->assertHasNoErrors();

    expect($entry->refresh()->isVoided())->toBeTrue();
});

test('a cashier can read the cash book but cannot add to it', function () {
    $this->actingAs(cashier());

    Livewire::test('pages::cash.index')
        ->assertDontSee(__('Add income or expense'))
        ->set('amount', '1.000')
        ->set('description', 'Sneaky')
        ->call('addEntry')
        ->assertForbidden();

    expect(CashEntry::query()->count())->toBe(0);
});

test('the shop details are saved and printed on the receipt', function () {
    $owner = owner();
    $this->actingAs($owner);

    Livewire::test('pages::shop-settings')
        ->set('shopName', 'Toko Tani Sejahtera')
        ->set('shopAddress', 'Jl. Pasar 12, Malang')
        ->set('receiptFooter', 'Terima kasih')
        ->call('save')
        ->assertHasNoErrors();

    expect(ShopProfile::current()->name)->toBe('Toko Tani Sejahtera');

    $product = Product::factory()->withStock(5, 1_000, $owner)->create();
    $sale = sell($owner, [['product_id' => $product->id, 'quantity' => 1]]);

    $this->get(route('sales.receipt', $sale))
        ->assertSee('Toko Tani Sejahtera')
        ->assertSee('Jl. Pasar 12, Malang')
        ->assertSee('Terima kasih');
});

test('the report pages show their numbers', function () {
    $owner = owner();
    $this->actingAs($owner);
    $customer = Customer::factory()->create(['name' => 'Bu Wati']);
    $product = Product::factory()->prices(10_000, 9_000, 11_000)->withStock(10, 7_000, $owner)->create(['name' => 'Hand sprayer']);
    sellOnCredit($owner, $customer, [['product_id' => $product->id, 'quantity' => 2]]);
    sell($owner, [['product_id' => $product->id, 'quantity' => 1]]);

    $this->get(route('reports.receivables'))->assertSee('Bu Wati')->assertSee('22,000');
    $this->get(route('reports.profit'))->assertSee('32,000')->assertSee('11,000');
    $this->get(route('reports.sales'))->assertSee('Hand sprayer');
    $this->get(route('reports.stock'))->assertSee('49,000');
    $this->get(route('reports.stock-card', $product))->assertSee(__('Opening stock'))->assertSee(__('Closing stock'));
    $this->get(route('cash.index'))->assertSee('10,000');
});
