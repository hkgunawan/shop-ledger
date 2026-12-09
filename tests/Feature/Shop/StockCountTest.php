<?php

use App\Actions\Stock\CountStock;
use App\Enums\StockMovementType;
use App\Models\Product;
use Illuminate\Auth\Access\AuthorizationException;

beforeEach(function () {
    $this->owner = owner();
    $this->product = Product::factory()->withStock(10, 2_000, $this->owner)->create();
});

test('a count books the difference at the average cost, with a reason', function (int $counted, int $quantity) {
    $movement = app(CountStock::class)->handle($this->owner, $this->product, [
        'counted_quantity' => $counted,
        'notes' => 'Monthly count',
    ]);

    expect($this->product->refresh()->stock)->toBe($counted)
        ->and($this->product->average_cost)->toBe('2000.0000')
        ->and($movement->type)->toBe(StockMovementType::Adjustment)
        ->and($movement->quantity)->toBe($quantity)
        ->and($movement->notes)->toBe('Monthly count');
})->with([
    'found less' => [7, -3],
    'found more' => [12, 2],
]);

test('a count that matches books nothing', function () {
    $movement = app(CountStock::class)->handle($this->owner, $this->product, ['counted_quantity' => 10, 'notes' => 'Monthly count']);

    expect($movement)->toBeNull()
        ->and($this->product->stockMovements()->count())->toBe(1);
});

test('a count is always dated today, because it is compared with today\'s stock', function () {
    // Saturday: 10 on the shelf. Monday: 3 sold, 7 left. A count dated Saturday
    // would still be compared with Monday's stock and invent 3 bags.
    sell($this->owner, [['product_id' => $this->product->id, 'quantity' => 3]]);

    $movement = app(CountStock::class)->handle($this->owner, $this->product, [
        'counted_quantity' => 6,
        'occurred_on' => ymd(-2),
        'notes' => 'One bag torn',
    ]);

    expect($movement->occurred_on->toDateString())->toBe(ymd())
        ->and($movement->quantity)->toBe(-1)
        ->and($this->product->refresh()->stock)->toBe(6);
});

test('a count needs a reason and only the owner can make one', function () {
    expect(validationErrors(fn () => app(CountStock::class)->handle($this->owner, $this->product, ['counted_quantity' => 9, 'notes' => ''])))
        ->toHaveKey('notes');

    expect(fn () => app(CountStock::class)->handle(admin(), $this->product, ['counted_quantity' => 9, 'notes' => 'Broken bag']))
        ->toThrow(AuthorizationException::class);
});
