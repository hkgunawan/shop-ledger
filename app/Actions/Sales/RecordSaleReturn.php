<?php

namespace App\Actions\Sales;

use App\Enums\Ability;
use App\Enums\CustomerPaymentType;
use App\Enums\StockMovementType;
use App\Models\CustomerPayment;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\SaleReturnItem;
use App\Models\User;
use App\Rules\WithinBackdateLimit;
use App\Services\Inventory;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * A customer brings goods back. The goods go back into stock at the cost
 * they left at. The value first lowers what the customer still owes, then
 * takes back any debt the owner wrote off, and only the rest is paid back
 * in cash: never more than the customer really paid.
 *
 * A line can be returned up to what was sold minus what came back before,
 * whatever the stock is now.
 */
final class RecordSaleReturn
{
    public function __construct(private readonly Inventory $inventory) {}

    /**
     * @param  array<string, mixed>  $input  occurred_on, notes, items: list of {sale_item_id, quantity}
     */
    public function handle(User $by, Sale $sale, array $input): SaleReturn
    {
        Gate::forUser($by)->authorize(Ability::Sell->value);

        /** @var array{occurred_on: string, notes: string|null, items: list<array{sale_item_id: int, quantity: int}>} $data */
        $data = Validator::make($input, [
            'occurred_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after_or_equal:'.$sale->occurred_on->toDateString(), new WithinBackdateLimit($by)],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.sale_item_id' => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
        ], [
            'items.required' => __('Choose at least one item to return.'),
        ])->validate();

        return DB::transaction(function () use ($by, $sale, $data): SaleReturn {
            $sale = Sale::query()->whereKey($sale->id)->lockForUpdate()->firstOrFail();

            if ($sale->isVoided()) {
                throw ValidationException::withMessages(['items' => __('A voided sale cannot take returns.')]);
            }

            $saleItems = $sale->items()->whereIn('id', array_column($data['items'], 'sale_item_id'))->get()->keyBy('id');
            $products = $this->inventory->lock($saleItems->pluck('product_id')->all());

            $lines = [];
            $errors = [];

            foreach ($data['items'] as $index => $input) {
                /** @var SaleItem|null $saleItem */
                $saleItem = $saleItems->get($input['sale_item_id']);

                if ($saleItem === null) {
                    $errors["items.{$index}.sale_item_id"] = __('This item is not part of the sale.');

                    continue;
                }

                $quantity = (int) $input['quantity'];
                $returnedBefore = $saleItem->returnedQuantity();
                $returnable = $saleItem->quantity - $returnedBefore;

                if ($quantity > $returnable) {
                    $errors["items.{$index}.quantity"] = __('Only :count can still be returned.', ['count' => $returnable]);

                    continue;
                }

                // The money back follows what the customer actually paid for the line
                // (after its discount). The last return of a line takes whatever is
                // left, so the parts always add up to the line total exactly.
                $value = $returnedBefore + $quantity === $saleItem->quantity
                    ? $saleItem->line_total - (int) $saleItem->returnItems()->sum('line_total')
                    : intdiv($saleItem->line_total * $quantity, $saleItem->quantity);

                $lines[] = [$saleItem, $quantity, $value];
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $occurredOn = CarbonImmutable::parse($data['occurred_on'])->startOfDay();
            $total = array_sum(array_column($lines, 2));
            $offset = $sale->isCredit() ? min($total, $sale->balance()) : 0;
            // After a write-off nothing is left owing, but the written-off part
            // was never paid: it comes back as a smaller write-off, not as cash.
            $writeOffReversed = $sale->isCredit() ? min($total - $offset, $sale->writtenOff()) : 0;

            $saleReturn = new SaleReturn;
            $saleReturn->sale_id = $sale->id;
            $saleReturn->user_id = $by->id;
            $saleReturn->occurred_on = $occurredOn;
            $saleReturn->total = $total;
            $saleReturn->offset_amount = $offset;
            $saleReturn->write_off_reversed = $writeOffReversed;
            $saleReturn->refund_amount = $total - $offset - $writeOffReversed;
            $saleReturn->notes = $data['notes'] ?? null;
            $saleReturn->save();

            foreach ($lines as [$saleItem, $quantity, $value]) {
                $returnItem = new SaleReturnItem;
                $returnItem->sale_return_id = $saleReturn->id;
                $returnItem->sale_item_id = $saleItem->id;
                $returnItem->product_id = $saleItem->product_id;
                $returnItem->quantity = $quantity;
                $returnItem->line_total = $value;
                $returnItem->unit_cost = $saleItem->unit_cost;
                $returnItem->save();

                /** @var Product $product */
                $product = $products[$saleItem->product_id];
                $this->inventory->receive($product, $quantity, $saleItem->unit_cost, StockMovementType::SaleReturn, $occurredOn, $by, $saleReturn);
            }

            if ($offset > 0) {
                $payment = new CustomerPayment;
                $payment->sale_id = $sale->id;
                $payment->user_id = $by->id;
                $payment->occurred_on = $occurredOn;
                $payment->amount = $offset;
                $payment->type = CustomerPaymentType::ReturnOffset;
                $payment->sale_return_id = $saleReturn->id;
                $payment->save();

                $sale->markPaidOffIfSettled($occurredOn);
            }

            return $saleReturn->load('items');
        });
    }
}
