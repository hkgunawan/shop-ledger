<?php

use App\Enums\CashEntryKind;
use App\Models\CashEntry;
use App\Models\Product;
use Livewire\Livewire;

// 2018 bug A1: detail and print pages put the id from the URL straight into
// SQL, and the cash book and debt reports did the same with the dates.
test('an id from the URL is only ever a number', function (string $path) {
    $this->actingAs(owner());

    $this->get($path)->assertNotFound();
})->with([
    'sale' => ['/sales/1%20OR%201=1'],
    'receipt' => ['/sales/1%20OR%201=1/receipt'],
    'purchase' => ["/purchases/1'%20OR%20'1'='1"],
    'stock card' => ['/reports/stock/1;DROP%20TABLE%20products'],
]);

test('dates from the URL that are not real dates are ignored, not passed on', function () {
    $this->actingAs(owner());

    $from = "2026-01-01' OR '1'='1";

    $this->get(route('cash.index', ['from' => $from, 'to' => ymd()]))->assertOk();

    $page = Livewire::withQueryParams(['from' => $from, 'to' => ymd()])->test('pages::cash.index');
    expect($page->instance()->range->bounds())->toBe([now()->startOfMonth()->toDateString(), ymd()]);
});

// 2018 bug A6: income and expense notes were printed without escaping, and
// product names went straight into HTML built by the return pages.
test('text people type is always escaped', function () {
    $owner = owner();
    $this->actingAs($owner);
    $script = '<script>alert("x")</script>';

    CashEntry::factory()->kind(CashEntryKind::Expense)->create(['description' => $script, 'user_id' => $owner->id]);
    $product = Product::factory()->withStock(5, 1_000, $owner)->create(['name' => $script]);
    $sale = sell($owner, [['product_id' => $product->id, 'quantity' => 1]]);

    foreach ([route('cash.index'), route('sales.show', $sale), route('sales.receipt', $sale), route('products.index')] as $page) {
        $this->get($page)
            ->assertOk()
            ->assertDontSee($script, false)
            ->assertSee(e($script), false);
    }
});
