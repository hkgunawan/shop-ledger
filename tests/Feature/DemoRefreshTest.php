<?php

use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\DB;

/*
| demo:refresh. The demo image is seeded when it is built, and a demo can start
| weeks later, so each start moves the data forward to today.
*/

/**
 * Days from each sale to its due date: a move must keep every one of them.
 *
 * @return array<int, float>
 */
function daysUntilDue(): array
{
    return Sale::query()->whereNotNull('due_on')->orderBy('id')
        ->pluck(DB::raw('julianday(due_on) - julianday(occurred_on)'), 'id')
        ->map(fn (mixed $days): float => (float) $days)
        ->all();
}

test('demo data seeded weeks ago moves forward, so today has sales again', function () {
    config(['demo.enabled' => true]);

    $this->travelTo(now()->subDays(40));
    $this->seed(DemoSeeder::class);
    $this->travelBack();

    $sales = Sale::query()->count();
    $firstSale = Sale::query()->min('occurred_on');
    $dueGaps = daysUntilDue();

    $this->artisan('demo:refresh')
        ->expectsOutputToContain('forward by 40 days')
        ->assertSuccessful();

    expect(Sale::query()->max('occurred_on'))->toBe(today()->toDateString())
        ->and(Sale::query()->min('occurred_on'))->toBe(CarbonImmutable::parse($firstSale)->addDays(40)->toDateString())
        ->and(Sale::query()->count())->toBe($sales)
        ->and(Sale::query()->notVoided()->whereDate('occurred_on', today())->count())->toBeGreaterThanOrEqual(3)
        ->and(Purchase::query()->max('occurred_on'))->toBeLessThanOrEqual(today()->toDateString())
        ->and(daysUntilDue())->toBe($dueGaps);

    $dashboard = $this->actingAs(User::query()->where('username', 'pemilik')->sole())->get(route('dashboard'));
    expect($dashboard->getContent())->toMatch('/data-test="sales-today-count"[^>]*>\s*[1-9]\d* sales/');

    $this->artisan('demo:refresh')
        ->expectsOutputToContain('already up to date')
        ->assertSuccessful();

    expect(Sale::query()->max('occurred_on'))->toBe(today()->toDateString());
});

test('outside the demo it refuses, and no date moves', function () {
    $owner = owner();
    $product = Product::factory()->withStock(5, 1_000_000, $owner)->create();
    sell($owner, [['product_id' => $product->id, 'quantity' => 1]], ['occurred_on' => ymd(-5)]);

    $this->artisan('demo:refresh')->assertFailed();

    expect(Sale::query()->max('occurred_on'))->toBe(ymd(-5));
});
