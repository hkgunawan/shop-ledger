<?php

namespace App\Reports;

use App\Enums\PaymentType;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use Illuminate\Support\Collection;

/**
 * Sales for a period: totals, cash against credit, each day, and the
 * products that sold best (voided sales left out).
 */
final class SalesSummary
{
    /**
     * @return array{count: int, gross: int, discounts: int, total: int, cash: int, credit: int, returns: int, days: Collection<int, array{date: string, count: int, total: int}>, top_products: Collection<int, array{name: string, unit: string, quantity: int, revenue: int}>}
     */
    public function handle(DateRange $range): array
    {
        $bounds = $range->bounds();
        $sales = fn () => Sale::query()->notVoided()->whereBetween('occurred_on', $bounds);

        $days = $sales()->toBase()
            ->selectRaw('occurred_on, COUNT(*) AS sales_count, SUM(total) AS sales_total')
            ->groupBy('occurred_on')
            ->orderBy('occurred_on')
            ->get()
            ->map(fn (object $row) => [
                'date' => substr((string) $row->occurred_on, 0, 10),
                'count' => (int) $row->sales_count,
                'total' => (int) $row->sales_total,
            ]);

        $topProducts = SaleItem::query()->toBase()
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->join('products', 'products.id', '=', 'sale_items.product_id')
            ->whereNull('sales.voided_at')
            ->whereBetween('sales.occurred_on', $bounds)
            ->groupBy('sale_items.product_id', 'products.name', 'products.unit')
            ->selectRaw('products.name AS name, products.unit AS unit, SUM(sale_items.quantity) AS quantity, SUM(sale_items.line_total) AS revenue')
            ->orderByDesc('revenue')
            ->limit(10)
            ->get()
            ->map(fn (object $row) => [
                'name' => (string) $row->name,
                'unit' => (string) $row->unit,
                'quantity' => (int) $row->quantity,
                'revenue' => (int) $row->revenue,
            ]);

        return [
            'count' => $sales()->count(),
            'gross' => (int) $sales()->sum('subtotal'),
            'discounts' => (int) $sales()->sum('discount_total'),
            'total' => (int) $sales()->sum('total'),
            'cash' => (int) $sales()->where('payment_type', PaymentType::Cash)->sum('total'),
            'credit' => (int) $sales()->where('payment_type', PaymentType::Credit)->sum('total'),
            'returns' => (int) SaleReturn::query()->whereBetween('occurred_on', $bounds)->sum('total'),
            'days' => $days,
            'top_products' => $topProducts,
        ];
    }
}
