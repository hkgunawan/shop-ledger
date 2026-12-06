<?php

namespace App\Reports;

use App\Models\Customer;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\Supplier;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * What customers still owe the shop, and what the shop still owes its
 * suppliers, as of today: one group per customer or supplier (largest
 * first), each with its open sales or purchases, oldest due date first.
 */
final class OpenBalances
{
    /**
     * @return list<array{customer: Customer, sales: Collection<int, Sale>, total: int, overdue: int}>
     */
    public function receivables(): array
    {
        $sales = Sale::query()->open()->withSum('payments', 'amount')->orderBy('due_on')->orderBy('id')->get();
        $customers = Customer::query()->whereIn('id', $sales->pluck('customer_id')->filter()->unique()->all())->get();

        $groups = [];

        foreach ($customers as $customer) {
            $owed = $sales->where('customer_id', $customer->id)->filter(fn (Sale $sale) => $sale->balance() > 0)->values();

            if ($owed->isNotEmpty()) {
                $groups[] = [
                    'customer' => $customer,
                    'sales' => $owed,
                    'total' => $this->owed($owed->all()),
                    'overdue' => $this->owed($owed->filter(fn (Sale $sale) => $this->isLate($sale->due_on))->all()),
                ];
            }
        }

        usort($groups, fn (array $a, array $b) => $b['total'] <=> $a['total']);

        return $groups;
    }

    /**
     * @return list<array{supplier: Supplier, purchases: Collection<int, Purchase>, total: int, overdue: int}>
     */
    public function payables(): array
    {
        $purchases = Purchase::query()->open()->withSum('payments', 'amount')->orderBy('due_on')->orderBy('id')->get();
        $suppliers = Supplier::query()->whereIn('id', $purchases->pluck('supplier_id')->unique()->all())->get();

        $groups = [];

        foreach ($suppliers as $supplier) {
            $owed = $purchases->where('supplier_id', $supplier->id)->filter(fn (Purchase $purchase) => $purchase->balance() > 0)->values();

            if ($owed->isNotEmpty()) {
                $groups[] = [
                    'supplier' => $supplier,
                    'purchases' => $owed,
                    'total' => $this->owed($owed->all()),
                    'overdue' => $this->owed($owed->filter(fn (Purchase $purchase) => $this->isLate($purchase->due_on))->all()),
                ];
            }
        }

        usort($groups, fn (array $a, array $b) => $b['total'] <=> $a['total']);

        return $groups;
    }

    /**
     * @param  array<int, Sale|Purchase>  $records
     */
    private function owed(array $records): int
    {
        return array_sum(array_map(fn (Sale|Purchase $record): int => $record->balance(), $records));
    }

    private function isLate(?CarbonImmutable $dueOn): bool
    {
        return $dueOn !== null && $dueOn->lessThan(CarbonImmutable::today());
    }
}
