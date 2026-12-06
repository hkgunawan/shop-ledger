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
        'occurred_on' => ymd(),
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
    $movement = app(CountStock::class)->handle($this->owner, $this->product, ['counted_quantity' => 10, 'occurred_on' => ymd(), 'notes' => 'Monthly count']);

    expect($movement)->toBeNull()
        ->and($this->product->stockMovements()->count())->toBe(1);
});

test('a count needs a reason and only the owner can make one', function () {
    expect(validationErrors(fn () => app(CountStock::class)->handle($this->owner, $this->product, ['counted_quantity' => 9, 'occurred_on' => ymd(), 'notes' => ''])))
        ->toHaveKey('notes');

    expect(fn () => app(CountStock::class)->handle(admin(), $this->product, ['counted_quantity' => 9, 'occurred_on' => ymd(), 'notes' => 'Broken bag']))
        ->toThrow(AuthorizationException::class);
});
