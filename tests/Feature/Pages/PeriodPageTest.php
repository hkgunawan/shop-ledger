<?php

use App\Models\Product;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

// Every page with From and To fields shows the period it is using, so
// nobody reads a report without knowing which days it covers.
dataset('period pages', [
    'sales' => ['pages::sales.index'],
    'purchases' => ['pages::purchases.index'],
    'cash book' => ['pages::cash.index'],
    'profit and loss' => ['pages::reports.profit'],
    'sales report' => ['pages::reports.sales'],
    'stock card' => ['pages::reports.stock-card'],
]);

function periodPage(string $page): Testable
{
    $parameters = $page === 'pages::reports.stock-card' ? ['product' => Product::factory()->create()] : [];

    return Livewire::test($page, $parameters);
}

test('the date fields start on this month', function (string $page) {
    $this->actingAs(owner());

    periodPage($page)
        ->assertSet('from', now()->startOfMonth()->toDateString())
        ->assertSet('to', ymd());
})->with('period pages');

test('a cleared or nonsense date goes back to this month', function (string $page) {
    $this->actingAs(owner());

    periodPage($page)
        ->set('from', '')
        ->assertSet('from', now()->startOfMonth()->toDateString())
        ->set('to', 'yesterday-ish')
        ->assertSet('to', ymd());
})->with('period pages');

test('a range typed backwards is put the right way round', function (string $page) {
    $this->actingAs(owner());
    $earlier = now()->startOfMonth()->subDays(10)->toDateString();

    periodPage($page)
        ->set('to', $earlier)
        ->assertSet('from', $earlier)
        ->assertSet('to', now()->startOfMonth()->toDateString());
})->with('period pages');

test('a period picked earlier is kept', function () {
    $this->actingAs(owner());
    $lastMonth = now()->subMonthNoOverflow();

    Livewire::withQueryParams(['from' => $lastMonth->startOfMonth()->toDateString(), 'to' => $lastMonth->endOfMonth()->toDateString()])
        ->test('pages::reports.profit')
        ->assertSet('from', $lastMonth->startOfMonth()->toDateString())
        ->assertSet('to', $lastMonth->endOfMonth()->toDateString())
        ->assertSee($lastMonth->startOfMonth()->translatedFormat('j M Y'));
});
