<?php

namespace App\Reports;

use App\Enums\CashEntryKind;
use App\Enums\CustomerPaymentType;
use App\Enums\StockMovementType;
use App\Models\CashEntry;
use App\Models\CustomerPayment;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\SaleReturnItem;
use App\Models\StockMovement;
use App\Support\Decimal;

/**
 * Profit and loss for a period, built straight from the sales, returns and
 * cash tables.
 *
 * The 2018 version ignored returns and other income. Here the cost of goods
 * uses the cost saved on each sale line (not today's price), and goods that
 * came back are taken off both the sales and their cost. Goods that came back
 * after a write-off also take back that part of the write-off, so the same
 * loss is never counted twice, and so does money paid after a write-off.
 * Both count in the period they happen in: a closed month never changes.
 */
final class ProfitAndLoss
{
    /**
     * @return array{gross_sales: int, discounts: int, returns: int, net_sales: int, cost_of_sales: int, returned_cost: int, net_cost: int, gross_profit: int, other_income: int, expenses: int, write_offs: int, write_offs_reversed: int, write_offs_recovered: int, stock_adjustments: int, net_profit: int}
     */
    public function handle(DateRange $range): array
    {
        $bounds = $range->bounds();

        $sales = Sale::query()->notVoided()->whereBetween('occurred_on', $bounds);
        $grossSales = (int) (clone $sales)->sum('subtotal');
        $discounts = (int) (clone $sales)->sum('discount_total');

        $returns = (int) SaleReturn::query()
            ->whereBetween('occurred_on', $bounds)
            ->whereHas('sale', fn ($query) => $query->whereNull('voided_at'))
            ->sum('total');

        $costOfSales = Decimal::toRupiah($this->numeric(
            SaleItem::query()
                ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                ->whereNull('sales.voided_at')
                ->whereBetween('sales.occurred_on', $bounds)
                ->selectRaw('COALESCE(SUM(sale_items.quantity * sale_items.unit_cost), 0) AS cost')
                ->value('cost'),
        ));

        $returnedCost = Decimal::toRupiah($this->numeric(
            SaleReturnItem::query()
                ->join('sale_returns', 'sale_returns.id', '=', 'sale_return_items.sale_return_id')
                ->whereBetween('sale_returns.occurred_on', $bounds)
                ->selectRaw('COALESCE(SUM(sale_return_items.quantity * sale_return_items.unit_cost), 0) AS cost')
                ->value('cost'),
        ));

        $otherIncome = (int) CashEntry::query()->notVoided()->where('kind', CashEntryKind::Income)->whereBetween('occurred_on', $bounds)->sum('amount');
        $expenses = (int) CashEntry::query()->notVoided()->where('kind', CashEntryKind::Expense)->whereBetween('occurred_on', $bounds)->sum('amount');
        $writeOffs = (int) CustomerPayment::query()->where('type', CustomerPaymentType::WriteOff)->whereBetween('occurred_on', $bounds)->sum('amount');
        $writeOffsReversed = (int) SaleReturn::query()->whereBetween('occurred_on', $bounds)->sum('write_off_reversed');
        $writeOffsRecovered = (int) CustomerPayment::query()->where('type', CustomerPaymentType::Recovery)->whereBetween('occurred_on', $bounds)->sum('amount');

        // Stock counts: goods found (positive) or lost (negative), at the cost they were booked at.
        $stockAdjustments = Decimal::toRupiah($this->numeric(
            StockMovement::query()
                ->where('type', StockMovementType::Adjustment)
                ->whereBetween('occurred_on', $bounds)
                ->selectRaw('COALESCE(SUM(quantity * unit_cost), 0) AS value')
                ->value('value'),
        ));

        $netSales = $grossSales - $discounts - $returns;
        $netCost = $costOfSales - $returnedCost;
        $grossProfit = $netSales - $netCost;

        return [
            'gross_sales' => $grossSales,
            'discounts' => $discounts,
            'returns' => $returns,
            'net_sales' => $netSales,
            'cost_of_sales' => $costOfSales,
            'returned_cost' => $returnedCost,
            'net_cost' => $netCost,
            'gross_profit' => $grossProfit,
            'other_income' => $otherIncome,
            'expenses' => $expenses,
            'write_offs' => $writeOffs,
            'write_offs_reversed' => $writeOffsReversed,
            'write_offs_recovered' => $writeOffsRecovered,
            'stock_adjustments' => $stockAdjustments,
            'net_profit' => $grossProfit + $otherIncome - $expenses - $writeOffs + $writeOffsReversed + $writeOffsRecovered + $stockAdjustments,
        ];
    }

    /**
     * Databases hand sums back as int, float or string; make it a plain decimal string.
     *
     * @return numeric-string
     */
    private function numeric(mixed $value): string
    {
        if (is_int($value)) {
            return (string) $value;
        }

        if (is_float($value)) {
            return number_format($value, Decimal::SCALE, '.', '');
        }

        return is_string($value) && is_numeric($value) ? $value : '0';
    }
}
