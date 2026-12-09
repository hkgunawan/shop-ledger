<?php

namespace App\Reports;

use App\Enums\CashEntryKind;
use App\Enums\CustomerPaymentType;
use App\Enums\PaymentType;
use App\Enums\SupplierPaymentType;
use App\Models\CashEntry;
use App\Models\CustomerPayment;
use App\Models\Purchase;
use App\Models\PurchaseReturn;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\SupplierPayment;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Every rupiah that went into or out of the drawer, with the opening and
 * closing balance.
 *
 * Fixes three 2018 bugs: hand-typed income and expenses always show (they
 * used to be dropped by a join on users); write-offs and return offsets are
 * not cash, so they are left out; and a return on a credit purchase only
 * counts the part that came back as cash. Money a customer pays after a
 * write-off is real cash, so it is in.
 */
final class CashBook
{
    /**
     * $linkPurchases: false for a reader who can't open purchases (a
     * cashier), so their lines show without a link to a page that refuses.
     *
     * @return array{opening: int, lines: Collection<int, CashBookLine>, total_in: int, total_out: int, closing: int}
     */
    public function handle(DateRange $range, bool $linkPurchases = true): array
    {
        $opening = $this->balanceBefore($range->from);

        $balance = $opening;
        $lines = $this->lines($range, $linkPurchases)
            ->sortBy([
                fn (CashBookLine $a, CashBookLine $b) => $a->date <=> $b->date,
                fn (CashBookLine $a, CashBookLine $b) => $a->enteredAt <=> $b->enteredAt,
                // Entered in the same second: money in first, so the running balance never dips for nothing.
                fn (CashBookLine $a, CashBookLine $b) => ($a->in > 0 ? 0 : 1) <=> ($b->in > 0 ? 0 : 1),
            ])
            ->values()
            ->map(function (CashBookLine $line) use (&$balance): CashBookLine {
                $balance += $line->in - $line->out;

                return $line->withBalance($balance);
            });

        $totalIn = (int) $lines->sum('in');
        $totalOut = (int) $lines->sum('out');

        return [
            'opening' => $opening,
            'lines' => $lines,
            'total_in' => $totalIn,
            'total_out' => $totalOut,
            'closing' => $opening + $totalIn - $totalOut,
        ];
    }

    /**
     * Cash in hand at the start of a day: everything in minus everything out before it.
     */
    public function balanceBefore(CarbonImmutable $day): int
    {
        $before = fn (Builder $query): Builder => $query->where('occurred_on', '<', $day->toDateString());

        $in = (int) $before(Sale::query()->notVoided()->where('payment_type', PaymentType::Cash))->sum('total')
            + (int) $before(CustomerPayment::query()->whereIn('type', CustomerPaymentType::cash()))->sum('amount')
            + (int) $before(PurchaseReturn::query())->sum('refund_amount')
            + (int) $before(CashEntry::query()->notVoided()->whereIn('kind', [CashEntryKind::Income, CashEntryKind::OwnerIn]))->sum('amount');

        $out = (int) $before(Purchase::query()->notVoided()->where('payment_type', PaymentType::Cash))->sum('total')
            + (int) $before(SupplierPayment::query()->where('type', SupplierPaymentType::Payment))->sum('amount')
            + (int) $before(SaleReturn::query())->sum('refund_amount')
            + (int) $before(CashEntry::query()->notVoided()->whereIn('kind', [CashEntryKind::Expense, CashEntryKind::OwnerOut]))->sum('amount');

        return $in - $out;
    }

    /**
     * @return Collection<int, CashBookLine>
     */
    private function lines(DateRange $range, bool $linkPurchases): Collection
    {
        $bounds = $range->bounds();
        $walkIn = __('walk-in buyer');
        $purchaseUrl = fn (int $purchaseId): ?string => $linkPurchases ? route('purchases.show', $purchaseId) : null;

        $cashSales = Sale::query()->notVoided()->where('payment_type', PaymentType::Cash)
            ->whereBetween('occurred_on', $bounds)->with('customer')->get()
            ->map(fn (Sale $sale) => new CashBookLine(
                $sale->occurred_on,
                $sale->created_at ?? $sale->occurred_on,
                __('Cash sale :number (:customer)', ['number' => $sale->number(), 'customer' => $sale->customer->name ?? $walkIn]),
                in: $sale->total,
                out: 0,
                url: route('sales.show', $sale),
            ));

        $customerPayments = CustomerPayment::query()->whereIn('type', CustomerPaymentType::cash())
            ->whereBetween('occurred_on', $bounds)->with('sale.customer')->get()
            ->map(fn (CustomerPayment $payment) => new CashBookLine(
                $payment->occurred_on,
                $payment->created_at ?? $payment->occurred_on,
                $payment->type === CustomerPaymentType::Recovery
                    ? __('Payment after write-off from :customer for :number', ['customer' => $payment->sale->customer->name ?? $walkIn, 'number' => $payment->sale->number()])
                    : __('Payment from :customer for :number', ['customer' => $payment->sale->customer->name ?? $walkIn, 'number' => $payment->sale->number()]),
                in: $payment->amount,
                out: 0,
                url: route('sales.show', $payment->sale_id),
            ));

        $saleRefunds = SaleReturn::query()->where('refund_amount', '>', 0)
            ->whereBetween('occurred_on', $bounds)->with('sale.customer')->get()
            ->map(fn (SaleReturn $return) => new CashBookLine(
                $return->occurred_on,
                $return->created_at ?? $return->occurred_on,
                __('Money back to :customer for a return on :number', ['customer' => $return->sale->customer->name ?? $walkIn, 'number' => $return->sale->number()]),
                in: 0,
                out: $return->refund_amount,
                url: route('sales.show', $return->sale_id),
            ));

        $cashPurchases = Purchase::query()->notVoided()->where('payment_type', PaymentType::Cash)
            ->whereBetween('occurred_on', $bounds)->with('supplier')->get()
            ->map(fn (Purchase $purchase) => new CashBookLine(
                $purchase->occurred_on,
                $purchase->created_at ?? $purchase->occurred_on,
                __('Cash purchase :number from :supplier', ['number' => $purchase->number(), 'supplier' => $purchase->supplier->name]),
                in: 0,
                out: $purchase->total,
                url: $purchaseUrl($purchase->id),
            ));

        $supplierPayments = SupplierPayment::query()->where('type', SupplierPaymentType::Payment)
            ->whereBetween('occurred_on', $bounds)->with('purchase.supplier')->get()
            ->map(fn (SupplierPayment $payment) => new CashBookLine(
                $payment->occurred_on,
                $payment->created_at ?? $payment->occurred_on,
                __('Payment to :supplier for :number', ['supplier' => $payment->purchase->supplier->name, 'number' => $payment->purchase->number()]),
                in: 0,
                out: $payment->amount,
                url: $purchaseUrl($payment->purchase_id),
            ));

        $purchaseRefunds = PurchaseReturn::query()->where('refund_amount', '>', 0)
            ->whereBetween('occurred_on', $bounds)->with('purchase.supplier')->get()
            ->map(fn (PurchaseReturn $return) => new CashBookLine(
                $return->occurred_on,
                $return->created_at ?? $return->occurred_on,
                __('Money back from :supplier for a return on :number', ['supplier' => $return->purchase->supplier->name, 'number' => $return->purchase->number()]),
                in: $return->refund_amount,
                out: 0,
                url: $purchaseUrl($return->purchase_id),
            ));

        $entries = CashEntry::query()->notVoided()
            ->whereBetween('occurred_on', $bounds)->get()
            ->map(fn (CashEntry $entry) => new CashBookLine(
                $entry->occurred_on,
                $entry->created_at ?? $entry->occurred_on,
                $entry->kind->label().': '.$entry->description,
                in: $entry->kind->isMoneyIn() ? $entry->amount : 0,
                out: $entry->kind->isMoneyIn() ? 0 : $entry->amount,
            ));

        return collect()
            ->concat($cashSales)
            ->concat($customerPayments)
            ->concat($saleRefunds)
            ->concat($cashPurchases)
            ->concat($supplierPayments)
            ->concat($purchaseRefunds)
            ->concat($entries);
    }
}
