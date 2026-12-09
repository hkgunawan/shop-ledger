<?php

use App\Models\Product;
use App\Models\User;
use App\Reports\CashBook;
use App\Reports\DateRange;
use App\Reports\Reminders;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;

// The demo covers the two months before the day it is seeded, so the day
// changes which weekdays, paydays and restocks fall inside it.
test('the demo shop adds up, whatever day it is seeded on', function (?string $day) {
    if ($day !== null) {
        CarbonImmutable::setTestNow($day.' 14:00:00');
    }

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

    expect(app(Reminders::class)->salesToday()['count'])->toBeGreaterThanOrEqual(3);
})->with([
    'today' => [null],
    'a Sunday' => ['2027-01-03'],
    'a Monday, the 1st' => ['2027-02-01'],
    'payday, the 25th' => ['2027-03-25'],
]);

test('the demo data is never mixed into a database in use', function () {
    owner();

    expect(fn () => $this->seed(DemoSeeder::class))->toThrow(RuntimeException::class, 'empty database');
});
