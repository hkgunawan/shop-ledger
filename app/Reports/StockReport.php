<?php

namespace App\Reports;

use App\Models\Product;
use App\Models\StockMovement;
use App\Support\Decimal;
use Illuminate\Support\Collection;

/**
 * Stock on hand and what it is worth at average cost (the 2018 version had
 * this report but no route to reach it), plus each product's stock card.
 */
final class StockReport
{
    /**
     * @return array{products: Collection<int, Product>, value: int, below_minimum: int}
     */
    public function handle(?int $categoryId = null): array
    {
        $products = Product::query()->available()
            ->with('category')
            ->when($categoryId !== null, fn ($query) => $query->where('category_id', $categoryId))
            ->orderBy('name')
            ->get();

        $value = '0';

        foreach ($products as $product) {
            $value = Decimal::add($value, Decimal::mul($product->average_cost, $product->stock));
        }

        return [
            'products' => $products,
            'value' => Decimal::toRupiah($value),
            'below_minimum' => $products->filter(fn (Product $product) => $product->isBelowMinimum())->count(),
        ];
    }

    /**
     * A product's movements in a period. The running stock is worked out in
     * the card's own order (by date), so an entry dated in the past still
     * lands in the right place.
     *
     * @return array{opening: int, lines: list<array{movement: StockMovement, stock: int}>, closing: int}
     */
    public function card(Product $product, DateRange $range): array
    {
        $opening = (int) $product->stockMovements()
            ->where('occurred_on', '<', $range->from->toDateString())
            ->sum('quantity');

        $movements = $product->stockMovements()
            ->with(['user', 'reference'])
            ->whereBetween('occurred_on', $range->bounds())
            ->orderBy('occurred_on')
            ->orderBy('id')
            ->get();

        $running = $opening;
        $lines = [];

        foreach ($movements as $movement) {
            $running += $movement->quantity;
            $lines[] = ['movement' => $movement, 'stock' => $running];
        }

        return ['opening' => $opening, 'lines' => $lines, 'closing' => $running];
    }
}
