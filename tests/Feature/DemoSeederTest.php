<?php

use App\Models\Product;
use App\Models\User;
use App\Reports\CashBook;
use App\Reports\DateRange;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;

test('the demo shop adds up', function () {
    $this->seed(DemoSeeder::class);

    foreach (Product::all() as $product) {
        expect($product->stock)
            ->toBeGreaterThanOrEqual(0)
            ->toBe((int) $product->stockMovements()->sum('quantity'), "{$product->name}: stock and stock card differ");
    }

    $book = app(CashBook::class)->handle(DateRange::fromInput(CarbonImmutable::today()->subDays(61)->toDateString(), null));
    expect($book['lines']->min('balance'))->toBeGreaterThan(0);

    $this->actingAs(User::query()->where('username', 'pemilik')->sole());
    foreach (['dashboard', 'sales.index', 'purchases.index', 'cash.index', 'reports.profit', 'reports.receivables', 'reports.payables', 'reports.sales', 'reports.stock'] as $page) {
        $this->get(route($page))->assertOk();
    }
});

test('the demo data is never mixed into a database in use', function () {
    owner();

    expect(fn () => $this->seed(DemoSeeder::class))->toThrow(RuntimeException::class, 'empty database');
});
