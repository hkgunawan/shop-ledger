<?php

namespace App\Actions\Purchases;

use App\Enums\Ability;
use App\Enums\StockMovementType;
use App\Enums\SupplierPaymentType;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PurchaseReturn;
use App\Models\PurchaseReturnItem;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Rules\WithinBackdateLimit;
use App\Services\Inventory;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * The shop sends goods back to a supplier. A line can be returned up to what
 * was bought minus what went back before, and never more than is in stock.
 * The value first lowers what the shop owes; the rest comes back in cash.
 */
final class RecordPurchaseReturn
{
    public function __construct(private readonly Inventory $inventory) {}

    /**
     * @param  array<string, mixed>  $input  occurred_on, notes, items: list of {purchase_item_id, quantity}
     */
    public function handle(User $by, Purchase $purchase, array $input): PurchaseReturn
    {
        Gate::forUser($by)->authorize(Ability::Buy->value);

        /** @var array{occurred_on: string, notes: string|null, items: list<array{purchase_item_id: int, quantity: int}>} $data */
        $data = Validator::make($input, [
            'occurred_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after_or_equal:'.$purchase->occurred_on->toDateString(), new WithinBackdateLimit($by)],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.purchase_item_id' => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
        ], [
            'items.required' => __('Choose at least one item to return.'),
        ])->validate();

        return DB::transaction(function () use ($by, $purchase, $data): PurchaseReturn {
            $purchase = Purchase::query()->whereKey($purchase->id)->lockForUpdate()->firstOrFail();

            if ($purchase->isVoided()) {
                throw ValidationException::withMessages(['items' => __('A voided purchase cannot take returns.')]);
            }

            $purchaseItems = $purchase->items()->whereIn('id', array_column($data['items'], 'purchase_item_id'))->get()->keyBy('id');
            $products = $this->inventory->lock($purchaseItems->pluck('product_id')->all());

            $lines = [];
            $errors = [];

            foreach ($data['items'] as $index => $input) {
                /** @var PurchaseItem|null $purchaseItem */
                $purchaseItem = $purchaseItems->get($input['purchase_item_id']);

                if ($purchaseItem === null) {
                    $errors["items.{$index}.purchase_item_id"] = __('This item is not part of the purchase.');

                    continue;
                }

                /** @var Product $product */
                $product = $products[$purchaseItem->product_id];
                $quantity = (int) $input['quantity'];
                $limit = min($purchaseItem->returnableQuantity(), $product->stock);

                if ($quantity > $limit) {
                    $errors["items.{$index}.quantity"] = __('Only :count can still be returned.', ['count' => max(0, $limit)]);

                    continue;
                }

                $lines[] = [$purchaseItem, $product, $quantity];
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $occurredOn = CarbonImmutable::parse($data['occurred_on'])->startOfDay();
            $total = array_sum(array_map(fn (array $line): int => $line[2] * $line[0]->unit_cost, $lines));
            $offset = $purchase->isCredit() ? min($total, $purchase->balance()) : 0;

            $purchaseReturn = new PurchaseReturn;
            $purchaseReturn->purchase_id = $purchase->id;
            $purchaseReturn->user_id = $by->id;
            $purchaseReturn->occurred_on = $occurredOn;
            $purchaseReturn->total = $total;
            $purchaseReturn->offset_amount = $offset;
            $purchaseReturn->refund_amount = $total - $offset;
            $purchaseReturn->notes = $data['notes'] ?? null;
            $purchaseReturn->save();

            foreach ($lines as [$purchaseItem, $product, $quantity]) {
                $returnItem = new PurchaseReturnItem;
                $returnItem->purchase_return_id = $purchaseReturn->id;
                $returnItem->purchase_item_id = $purchaseItem->id;
                $returnItem->product_id = $product->id;
                $returnItem->quantity = $quantity;
                $returnItem->unit_cost = $purchaseItem->unit_cost;
                $returnItem->line_total = $quantity * $purchaseItem->unit_cost;
                $returnItem->save();

                $this->inventory->issue($product, $quantity, StockMovementType::PurchaseReturn, $occurredOn, $by, $purchaseReturn, atCost: $purchaseItem->unit_cost);
            }

            if ($offset > 0) {
                $payment = new SupplierPayment;
                $payment->purchase_id = $purchase->id;
                $payment->user_id = $by->id;
                $payment->occurred_on = $occurredOn;
                $payment->amount = $offset;
                $payment->type = SupplierPaymentType::ReturnOffset;
                $payment->purchase_return_id = $purchaseReturn->id;
                $payment->save();

                $purchase->markPaidOffIfSettled($occurredOn);
            }

            return $purchaseReturn->load('items');
        });
    }
}
