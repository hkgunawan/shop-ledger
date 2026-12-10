<?php

namespace App\Actions\Purchases;

use App\Enums\Ability;
use App\Enums\PaymentType;
use App\Enums\StockMovementType;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\User;
use App\Rules\WithinBackdateLimit;
use App\Services\Inventory;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Saves a purchase from a supplier: stock goes up and each product's average
 * cost is updated, all in one transaction.
 */
final class RecordPurchase
{
    public function __construct(private readonly Inventory $inventory) {}

    /**
     * @param  array<string, mixed>  $input  supplier_id, payment_type, occurred_on, due_on, supplier_invoice_no, notes,
     *                                       items: list of {product_id, quantity, unit_cost, expires_on (optional)}
     */
    public function handle(User $by, array $input): Purchase
    {
        Gate::forUser($by)->authorize(Ability::Buy->value);

        /** @var array{supplier_id: int, payment_type: string, occurred_on: string, due_on: string|null, supplier_invoice_no: string|null, notes: string|null, items: list<array{product_id: int, quantity: int, unit_cost: int, expires_on?: string|null}>} $data */
        $data = Validator::make($input, [
            'supplier_id' => ['required', 'integer', Rule::exists('suppliers', 'id')->whereNull('archived_at')],
            'payment_type' => ['required', Rule::enum(PaymentType::class)],
            'occurred_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', new WithinBackdateLimit($by)],
            'due_on' => ['nullable', 'required_if:payment_type,credit', 'date_format:Y-m-d', 'after_or_equal:occurred_on'],
            'supplier_invoice_no' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => ['required', 'integer', 'distinct', Rule::exists('products', 'id')->whereNull('archived_at')],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'items.*.unit_cost' => ['required', 'integer', 'min:0', 'max:10000000000'],
            'items.*.expires_on' => ['nullable', 'date_format:Y-m-d', 'after:occurred_on'],
        ], [
            'items.required' => __('Add at least one product.'),
            'items.*.product_id.distinct' => __('This product is already in the list.'),
        ])->validate();

        $paymentType = PaymentType::from($data['payment_type']);
        $occurredOn = CarbonImmutable::parse($data['occurred_on'])->startOfDay();

        return DB::transaction(function () use ($by, $data, $paymentType, $occurredOn): Purchase {
            $products = $this->inventory->lock(array_column($data['items'], 'product_id'));

            $total = array_sum(array_map(
                fn (array $item): int => (int) $item['quantity'] * (int) $item['unit_cost'],
                $data['items'],
            ));

            $purchase = new Purchase;
            $purchase->supplier_id = (int) $data['supplier_id'];
            $purchase->user_id = $by->id;
            $purchase->occurred_on = $occurredOn;
            $purchase->supplier_invoice_no = $data['supplier_invoice_no'] ?? null;
            $purchase->payment_type = $paymentType;
            $purchase->due_on = $paymentType === PaymentType::Credit && $data['due_on'] !== null
                ? CarbonImmutable::parse($data['due_on'])->startOfDay()
                : null;
            $purchase->total = $total;
            $purchase->paid_off_on = ($paymentType === PaymentType::Cash || $total === 0) ? $occurredOn : null;
            $purchase->notes = $data['notes'] ?? null;
            $purchase->save();

            foreach ($data['items'] as $line) {
                $item = new PurchaseItem;
                $item->purchase_id = $purchase->id;
                $item->product_id = (int) $line['product_id'];
                $item->quantity = (int) $line['quantity'];
                $item->unit_cost = (int) $line['unit_cost'];
                $item->line_total = $item->quantity * $item->unit_cost;
                $item->expires_on = isset($line['expires_on']) ? CarbonImmutable::parse($line['expires_on'])->startOfDay() : null;
                $item->save();

                /** @var Product $product */
                $product = $products[$item->product_id];
                $this->inventory->receive($product, $item->quantity, $item->unit_cost, StockMovementType::Purchase, $occurredOn, $by, $purchase, expiresOn: $item->expires_on);
            }

            return $purchase->load('items');
        });
    }
}
