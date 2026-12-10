<?php

use App\Models\Product;
use App\Models\Purchase;
use App\Models\Supplier;
use Livewire\Livewire;

beforeEach(function () {
    $this->owner = owner();
    $this->supplier = Supplier::factory()->create(['name' => 'UD Pupuk Jaya']);
    $this->product = Product::factory()->create(['name' => 'NPK 16-16-16', 'sku' => 'NPK16']);
    $this->actingAs($this->owner);
});

test('a purchase can be entered from the screen, with the last cost filled in', function () {
    buy($this->owner, $this->supplier, [['product_id' => $this->product->id, 'quantity' => 1, 'unit_cost' => 250_000]]);

    Livewire::test('pages::purchases.create')
        ->call('addCode', 'NPK16')
        ->assertSet('lines.0.unit_cost', '250000')
        ->set('lines.0.quantity', 4)
        ->set('lines.0.unit_cost', '240.000')
        ->set('lines.0.expires_on', ymd(400))
        ->set('supplierId', (string) $this->supplier->id)
        ->set('paymentType', 'credit')
        ->set('invoiceNo', 'UPJ/0042')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect();

    $purchase = Purchase::query()->latest('id')->first();

    expect($purchase->total)->toBe(960_000)
        ->and($purchase->supplier_invoice_no)->toBe('UPJ/0042')
        ->and($purchase->items->first()->expires_on->toDateString())->toBe(ymd(400))
        ->and($this->product->refresh()->stock)->toBe(5);
});

test('a purchase needs a supplier', function () {
    Livewire::test('pages::purchases.create')
        ->call('add', $this->product->id)
        ->call('save')
        ->assertHasErrors('supplier_id');
});

test('a supplier payment and a send-back can be recorded from the purchase page', function () {
    $purchase = buy($this->owner, $this->supplier, [['product_id' => $this->product->id, 'quantity' => 10, 'unit_cost' => 5_000]], ['payment_type' => 'credit', 'due_on' => ymd(30)]);
    $itemId = $purchase->items->first()->id;

    Livewire::test('pages::purchases.show', ['purchase' => $purchase])
        ->assertSee('UD Pupuk Jaya')
        ->set('amount', '20.000')
        ->call('recordPayment')
        ->assertHasNoErrors()
        ->set('returnQuantities.'.$itemId, 11)
        ->call('recordReturn')
        ->assertHasErrors('returnQuantities.'.$itemId)
        ->set('returnQuantities.'.$itemId, 2)
        ->call('recordReturn')
        ->assertHasNoErrors();

    expect($purchase->refresh()->balance())->toBe(20_000)
        ->and($this->product->refresh()->stock)->toBe(8);
});

test('a purchase can be voided from its page', function () {
    $purchase = buy($this->owner, $this->supplier, [['product_id' => $this->product->id, 'quantity' => 3, 'unit_cost' => 5_000]]);

    Livewire::test('pages::purchases.show', ['purchase' => $purchase])
        ->set('voidReason', 'Entered twice')
        ->call('void')
        ->assertHasNoErrors();

    expect($purchase->refresh()->isVoided())->toBeTrue()
        ->and($this->product->refresh()->stock)->toBe(0);
});
