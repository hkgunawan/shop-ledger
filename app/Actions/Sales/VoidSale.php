<?php

namespace App\Actions\Sales;

use App\Enums\Ability;
use App\Enums\StockMovementType;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Services\Inventory;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Undoes a sale that was entered by mistake: the goods go back into stock
 * and the sale stays on record, marked void, with who did it and why.
 * A sale that already has payments or returns cannot be voided.
 */
final class VoidSale
{
    public function __construct(private readonly Inventory $inventory) {}

    /**
     * @param  array<string, mixed>  $input  reason
     */
    public function handle(User $by, Sale $sale, array $input): Sale
    {
        Gate::forUser($by)->authorize(Ability::VoidTransactions->value);

        /** @var array{reason: string} $data */
        $data = Validator::make($input, [
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ])->validate();

        return DB::transaction(function () use ($by, $sale, $data): Sale {
            $sale = Sale::query()->whereKey($sale->id)->lockForUpdate()->firstOrFail();

            if ($sale->isVoided()) {
                throw ValidationException::withMessages(['reason' => __('This sale is already void.')]);
            }

            if ($sale->payments()->exists() || $sale->returns()->exists()) {
                throw ValidationException::withMessages(['reason' => __('This sale already has payments or returns, so it cannot be voided.')]);
            }

            $items = $sale->items()->get();
            $products = $this->inventory->lock($items->pluck('product_id')->all());
            $today = CarbonImmutable::today();

            foreach ($items as $item) {
                /** @var Product $product */
                $product = $products[$item->product_id];
                $this->inventory->receive($product, $item->quantity, $item->unit_cost, StockMovementType::SaleVoid, $today, $by, $sale);
            }

            $sale->voided_at = now();
            $sale->voided_by = $by->id;
            $sale->void_reason = $data['reason'];
            $sale->paid_off_on = null;
            $sale->save();

            return $sale;
        });
    }
}
