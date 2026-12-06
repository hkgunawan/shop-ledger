<?php

namespace App\Actions\Stock;

use App\Enums\Ability;
use App\Enums\StockMovementType;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Inventory;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/**
 * Stock count ("stock opname"): the owner enters what is really on the shelf.
 * The difference is booked at today's average cost, with a reason. Stock is
 * never typed straight into the product form.
 */
final class CountStock
{
    public function __construct(private readonly Inventory $inventory) {}

    /**
     * @param  array<string, mixed>  $input  counted_quantity, occurred_on, notes
     */
    public function handle(User $by, Product $product, array $input): ?StockMovement
    {
        Gate::forUser($by)->authorize(Ability::AdjustStock->value);

        /** @var array{counted_quantity: int, occurred_on: string, notes: string} $data */
        $data = Validator::make($input, [
            'counted_quantity' => ['required', 'integer', 'min:0', 'max:100000000'],
            'occurred_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'notes' => ['required', 'string', 'min:3', 'max:255'],
        ])->validate();

        return DB::transaction(function () use ($by, $product, $data): ?StockMovement {
            /** @var Product $product */
            $product = $this->inventory->lock([$product->id])->first();
            $difference = (int) $data['counted_quantity'] - $product->stock;
            $occurredOn = CarbonImmutable::parse($data['occurred_on'])->startOfDay();

            if ($difference === 0) {
                return null;
            }

            return $difference > 0
                ? $this->inventory->receive($product, $difference, $product->average_cost, StockMovementType::Adjustment, $occurredOn, $by, notes: $data['notes'])
                : $this->inventory->issue($product, -$difference, StockMovementType::Adjustment, $occurredOn, $by, notes: $data['notes']);
        });
    }
}
