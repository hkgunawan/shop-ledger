<?php

namespace App\Actions\Purchases;

use App\Enums\Ability;
use App\Enums\StockMovementType;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\User;
use App\Services\Inventory;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Undoes a purchase entered by mistake. Only possible while it has no
 * payments or returns and its goods are all still in stock.
 */
final class VoidPurchase
{
    public function __construct(private readonly Inventory $inventory) {}

    /**
     * @param  array<string, mixed>  $input  reason
     */
    public function handle(User $by, Purchase $purchase, array $input): Purchase
    {
        Gate::forUser($by)->authorize(Ability::VoidTransactions->value);

        /** @var array{reason: string} $data */
        $data = Validator::make($input, [
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ])->validate();

        return DB::transaction(function () use ($by, $purchase, $data): Purchase {
            $purchase = Purchase::query()->whereKey($purchase->id)->lockForUpdate()->firstOrFail();

            if ($purchase->isVoided()) {
                throw ValidationException::withMessages(['reason' => __('This purchase is already void.')]);
            }

            if ($purchase->payments()->exists() || $purchase->returns()->exists()) {
                throw ValidationException::withMessages(['reason' => __('This purchase already has payments or returns, so it cannot be voided.')]);
            }

            $items = $purchase->items()->get();
            $products = $this->inventory->lock($items->pluck('product_id')->all());

            foreach ($items as $item) {
                /** @var Product $product */
                $product = $products[$item->product_id];

                if ($product->stock < $item->quantity) {
                    throw ValidationException::withMessages([
                        'reason' => __('Some of these goods were already sold (:product), so the purchase cannot be voided.', ['product' => $product->name]),
                    ]);
                }
            }

            $today = CarbonImmutable::today();

            foreach ($items as $item) {
                /** @var Product $product */
                $product = $products[$item->product_id];
                $this->inventory->issue($product, $item->quantity, StockMovementType::PurchaseVoid, $today, $by, $purchase, atCost: $item->unit_cost);
            }

            $purchase->voided_at = now();
            $purchase->voided_by = $by->id;
            $purchase->void_reason = $data['reason'];
            $purchase->paid_off_on = null;
            $purchase->save();

            return $purchase;
        });
    }
}
