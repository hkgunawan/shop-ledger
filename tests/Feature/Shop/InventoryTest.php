<?php

use App\Enums\StockMovementType;
use App\Models\Product;
use App\Services\Inventory;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->owner = owner();
    $this->inventory = app(Inventory::class);
    $this->today = CarbonImmutable::today();
});

test('the first goods into an empty product set its average cost', function () {
    $product = Product::factory()->create();

    $this->inventory->receive($product, 5, 1_200, StockMovementType::Purchase, $this->today, $this->owner);

    expect($product->refresh()->stock)->toBe(5)
        ->and($product->average_cost)->toBe('1200.0000');
});

test('new goods move the average cost', function () {
    $product = Product::factory()->withStock(10, 1_000, $this->owner)->create();

    $this->inventory->receive($product, 10, 2_000, StockMovementType::Purchase, $this->today, $this->owner);

    expect($product->refresh()->stock)->toBe(20)
        ->and($product->average_cost)->toBe('1500.0000');
});

test('the average is exact to four decimals, with no float drift', function () {
    $product = Product::factory()->withStock(1, 1_000, $this->owner)->create();

    $this->inventory->receive($product, 2, 1_001, StockMovementType::Purchase, $this->today, $this->owner);

    // (1 000 + 2 002) / 3 = 1 000.666…
    expect($product->refresh()->average_cost)->toBe('1000.6667');
});

test('a sale takes goods out at the average and leaves the average alone', function () {
    $product = Product::factory()->withStock(10, 1_500, $this->owner)->create();

    $movement = $this->inventory->issue($product, 4, StockMovementType::Sale, $this->today, $this->owner);

    expect($product->refresh()->stock)->toBe(6)
        ->and($product->average_cost)->toBe('1500.0000')
        ->and($movement->unit_cost)->toBe('1500.0000')
        ->and($movement->quantity)->toBe(-4);
});

test('sending goods back to the supplier works the average back', function () {
    $product = Product::factory()->withStock(10, 1_000, $this->owner)->create();
    $this->inventory->receive($product, 10, 2_000, StockMovementType::Purchase, $this->today, $this->owner);

    $this->inventory->issue($product, 10, StockMovementType::PurchaseReturn, $this->today, $this->owner, atCost: 2_000);

    expect($product->refresh()->stock)->toBe(10)
        ->and($product->average_cost)->toBe('1000.0000');
});

// 2018 bug B13: negative stock broke the average and could divide by zero.
test('stock can never go below zero', function () {
    $product = Product::factory()->withStock(5, 1_000, $this->owner)->create();

    expect(fn () => $this->inventory->issue($product, 6, StockMovementType::Sale, $this->today, $this->owner))
        ->toThrow(LogicException::class);

    expect($product->refresh()->stock)->toBe(5);
});

test('goods coming into a sold-out product start a fresh average', function () {
    $product = Product::factory()->withStock(5, 1_000, $this->owner)->create();
    $this->inventory->issue($product, 5, StockMovementType::Sale, $this->today, $this->owner);

    $this->inventory->receive($product, 3, 1_400, StockMovementType::Purchase, $this->today, $this->owner);

    expect($product->refresh()->average_cost)->toBe('1400.0000');
});

test('every change leaves a line on the stock card that adds up to the stock', function () {
    $product = Product::factory()->withStock(10, 1_000, $this->owner)->create();
    $this->inventory->receive($product, 5, 1_300, StockMovementType::Purchase, $this->today, $this->owner);
    $this->inventory->issue($product, 7, StockMovementType::Sale, $this->today, $this->owner);

    $movements = $product->stockMovements()->orderBy('id')->get();

    expect($movements)->toHaveCount(3)
        ->and($movements->pluck('type')->all())->toBe([StockMovementType::Opening, StockMovementType::Purchase, StockMovementType::Sale])
        ->and($movements->sum('quantity'))->toBe($product->refresh()->stock)
        ->and($movements->last()->stock_after)->toBe(8)
        ->and($movements->last()->average_cost_after)->toBe('1100.0000');
});
