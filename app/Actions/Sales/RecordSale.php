<?php

namespace App\Actions\Sales;

use App\Enums\Ability;
use App\Enums\PaymentType;
use App\Enums\PriceTier;
use App\Enums\StockMovementType;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use App\Rules\WithinBackdateLimit;
use App\Services\Inventory;
use App\Support\CashierLimits;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Saves a sale. Prices come from the product and the price tier, never from
 * the browser; stock is checked under a row lock, and everything is saved in
 * one transaction or not at all. A cashier's discounts and dates stay within
 * the limits the owner set (see CashierLimits).
 */
final class RecordSale
{
    public function __construct(private readonly Inventory $inventory) {}

    /**
     * @param  array<string, mixed>  $input  customer_id, payment_type, occurred_on, due_on, notes,
     *                                       items: list of {product_id, quantity, discount}
     */
    public function handle(User $by, array $input): Sale
    {
        Gate::forUser($by)->authorize(Ability::Sell->value);

        /** @var array{customer_id: int|null, payment_type: string, occurred_on: string, due_on: string|null, notes: string|null, items: list<array{product_id: int, quantity: int, discount?: int|null}>} $data */
        $data = Validator::make($input, [
            'customer_id' => ['nullable', 'integer', Rule::exists('customers', 'id')->whereNull('archived_at')],
            'payment_type' => ['required', Rule::enum(PaymentType::class)],
            'occurred_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', new WithinBackdateLimit($by)],
            'due_on' => ['nullable', 'required_if:payment_type,credit', 'date_format:Y-m-d', 'after_or_equal:occurred_on'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => ['required', 'integer', 'distinct', Rule::exists('products', 'id')->whereNull('archived_at')],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'items.*.discount' => ['nullable', 'integer', 'min:0'],
        ], [
            'items.required' => __('Add at least one product.'),
            'items.*.product_id.distinct' => __('This product is already in the list.'),
        ])->validate();

        $paymentType = PaymentType::from($data['payment_type']);
        $customerId = $data['customer_id'] ?? null;

        if ($paymentType === PaymentType::Credit && $customerId === null) {
            throw ValidationException::withMessages([
                'customer_id' => __('A credit sale needs a customer.'),
            ]);
        }

        $tier = PriceTier::for($customerId === null ? null : Customer::query()->find($customerId), $paymentType);
        $occurredOn = CarbonImmutable::parse($data['occurred_on'])->startOfDay();
        $limits = CashierLimits::current();

        return DB::transaction(function () use ($by, $data, $paymentType, $customerId, $tier, $occurredOn, $limits): Sale {
            $products = $this->inventory->lock(array_column($data['items'], 'product_id'));

            $lines = [];
            $errors = [];

            foreach ($data['items'] as $index => $item) {
                /** @var Product $product */
                $product = $products[$item['product_id']];
                $quantity = (int) $item['quantity'];
                $discount = (int) ($item['discount'] ?? 0);
                $unitPrice = $product->priceFor($tier);

                if ($quantity > $product->stock) {
                    $errors["items.{$index}.quantity"] = __('Only :stock :unit of :product left in stock.', [
                        'stock' => $product->stock,
                        'unit' => $product->unit,
                        'product' => $product->name,
                    ]);
                }

                $lineValue = $quantity * $unitPrice;
                $maxDiscount = $limits->maxDiscountFor($by, $lineValue);

                if ($discount > $lineValue) {
                    $errors["items.{$index}.discount"] = __('The discount is bigger than the line total.');
                } elseif ($discount > $maxDiscount) {
                    $errors["items.{$index}.discount"] = $limits->discountPercent === 0
                        ? __('Only the owner can give a discount.')
                        : __('Up to :amount (:percent%). Ask the owner for more.', [
                            'amount' => Money::format($maxDiscount),
                            'percent' => $limits->discountPercent,
                        ]);
                }

                $lines[] = [$product, $quantity, $unitPrice, $discount];
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $subtotal = array_sum(array_map(fn (array $line): int => $line[1] * $line[2], $lines));
            $discountTotal = array_sum(array_map(fn (array $line): int => $line[3], $lines));

            $sale = new Sale;
            $sale->customer_id = $customerId;
            $sale->user_id = $by->id;
            $sale->occurred_on = $occurredOn;
            $sale->payment_type = $paymentType;
            $sale->price_tier = $tier;
            $sale->due_on = $paymentType === PaymentType::Credit && $data['due_on'] !== null
                ? CarbonImmutable::parse($data['due_on'])->startOfDay()
                : null;
            $sale->subtotal = $subtotal;
            $sale->discount_total = $discountTotal;
            $sale->total = $subtotal - $discountTotal;
            // A cash sale is paid at the counter.
            $sale->paid_off_on = ($paymentType === PaymentType::Cash || $sale->total === 0) ? $occurredOn : null;
            $sale->notes = $data['notes'] ?? null;
            $sale->save();

            foreach ($lines as [$product, $quantity, $unitPrice, $discount]) {
                $item = new SaleItem;
                $item->sale_id = $sale->id;
                $item->product_id = $product->id;
                $item->quantity = $quantity;
                $item->unit_price = $unitPrice;
                $item->discount = $discount;
                $item->line_total = $quantity * $unitPrice - $discount;
                $item->unit_cost = $product->average_cost;
                $item->save();

                $this->inventory->issue($product, $quantity, StockMovementType::Sale, $occurredOn, $by, $sale);
            }

            return $sale->load('items');
        });
    }
}
