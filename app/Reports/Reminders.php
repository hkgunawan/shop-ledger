<?php

namespace App\Reports;

use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * What needs attention today: debts due within ten days (or already late)
 * and products under their minimum stock.
 *
 * The 2018 reminders were always empty: they used `!= null`, which is never
 * true in SQL, instead of IS NULL.
 */
final class Reminders
{
    public const DAYS_AHEAD = 10;

    /**
     * @return Collection<int, Sale>
     */
    public function customerDebtsDue(): Collection
    {
        return Sale::query()->open()
            ->whereNotNull('due_on')
            ->where('due_on', '<=', CarbonImmutable::today()->addDays(self::DAYS_AHEAD)->toDateString())
            ->with('customer')
            ->withSum('payments', 'amount')
            ->orderBy('due_on')
            ->get()
            ->filter(fn (Sale $sale) => $sale->balance() > 0)
            ->values();
    }

    /**
     * @return Collection<int, Purchase>
     */
    public function supplierDebtsDue(): Collection
    {
        return Purchase::query()->open()
            ->whereNotNull('due_on')
            ->where('due_on', '<=', CarbonImmutable::today()->addDays(self::DAYS_AHEAD)->toDateString())
            ->with('supplier')
            ->withSum('payments', 'amount')
            ->orderBy('due_on')
            ->get()
            ->filter(fn (Purchase $purchase) => $purchase->balance() > 0)
            ->values();
    }

    /**
     * @return Collection<int, Product>
     */
    public function lowStock(): Collection
    {
        return Product::query()->available()->belowMinimum()->orderBy('name')->get();
    }

    /**
     * @return array{count: int, total: int}
     */
    public function salesToday(): array
    {
        $sales = Sale::query()->notVoided()->where('occurred_on', CarbonImmutable::today()->toDateString());

        return ['count' => (clone $sales)->count(), 'total' => (int) (clone $sales)->sum('total')];
    }
}
