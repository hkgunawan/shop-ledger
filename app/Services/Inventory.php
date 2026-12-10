<?php

namespace App\Services;

use App\Enums\StockMovementType;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\Decimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * The only code that changes a product's stock or average cost.
 *
 * Every change writes one stock_movements row, so a product's stock can
 * always be traced line by line. Callers must run inside a database
 * transaction and lock the products first with lock().
 */
final class Inventory
{
    /**
     * Lock the products for the rest of the transaction, always in id order,
     * so two transactions can never wait on each other in a circle.
     *
     * @param  array<int, int>  $productIds
     * @return Collection<int, Product> keyed by product id
     */
    public function lock(array $productIds): Collection
    {
        return Product::query()
            ->whereIn('id', array_values(array_unique($productIds)))
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');
    }

    /**
     * Goods come in: a purchase, a return from a customer, a voided sale,
     * opening stock or a count that found more than expected.
     *
     * The average cost moves the usual way:
     * (old average × old stock + quantity × unit cost) ÷ new stock.
     *
     * A delivery or opening stock may carry the expiry date printed on it.
     *
     * @param  int|numeric-string  $unitCost
     */
    public function receive(
        Product $product,
        int $quantity,
        int|string $unitCost,
        StockMovementType $type,
        CarbonImmutable $on,
        User $by,
        ?Model $reference = null,
        ?string $notes = null,
        ?CarbonImmutable $expiresOn = null,
    ): StockMovement {
        if ($quantity <= 0) {
            throw new LogicException('A stock movement needs a positive quantity.');
        }

        $unitCost = Decimal::of($unitCost);
        $oldStock = $product->stock;

        $product->average_cost = $oldStock <= 0
            ? $unitCost
            : Decimal::div(
                Decimal::add(Decimal::mul($product->average_cost, $oldStock), Decimal::mul($unitCost, $quantity)),
                $oldStock + $quantity,
            );
        $product->stock = $oldStock + $quantity;
        $product->save();

        return $this->record($product, $quantity, $unitCost, $type, $on, $by, $reference, $notes, $expiresOn);
    }

    /**
     * Goods go out: a sale, a return to a supplier, a voided purchase or a
     * count that found less than expected.
     *
     * A sale takes goods out at today's average cost and leaves the average
     * unchanged. A return to the supplier (or a voided purchase) takes them
     * out at the price they were bought for, so the average is worked back.
     *
     * @param  int|numeric-string|null  $atCost
     */
    public function issue(
        Product $product,
        int $quantity,
        StockMovementType $type,
        CarbonImmutable $on,
        User $by,
        ?Model $reference = null,
        int|string|null $atCost = null,
        ?string $notes = null,
    ): StockMovement {
        if ($quantity <= 0) {
            throw new LogicException('A stock movement needs a positive quantity.');
        }

        if ($product->stock < $quantity) {
            // Callers check this first and show a friendly message; this is the last line of defence.
            throw new LogicException("Not enough stock for product {$product->id}.");
        }

        $oldStock = $product->stock;
        $oldAverage = $product->average_cost;
        $newStock = $oldStock - $quantity;

        if ($atCost === null) {
            $unitCost = Decimal::of($oldAverage);
        } else {
            $unitCost = Decimal::of($atCost);
            $remainingValue = Decimal::sub(Decimal::mul($oldAverage, $oldStock), Decimal::mul($unitCost, $quantity));

            // With stock left and a positive value left, work the average back.
            // Otherwise keep the last average as the best guess for the next count.
            if ($newStock > 0 && Decimal::compare($remainingValue, 0) > 0) {
                $product->average_cost = Decimal::div($remainingValue, $newStock);
            }
        }

        $product->stock = $newStock;
        $product->save();

        return $this->record($product, -$quantity, $unitCost, $type, $on, $by, $reference, $notes);
    }

    /**
     * @param  numeric-string  $unitCost
     */
    private function record(
        Product $product,
        int $signedQuantity,
        string $unitCost,
        StockMovementType $type,
        CarbonImmutable $on,
        User $by,
        ?Model $reference,
        ?string $notes,
        ?CarbonImmutable $expiresOn = null,
    ): StockMovement {
        $movement = new StockMovement;
        $movement->product_id = $product->id;
        $movement->user_id = $by->id;
        $movement->occurred_on = $on;
        $movement->type = $type;
        $movement->quantity = $signedQuantity;
        $movement->unit_cost = $unitCost;
        $movement->stock_after = $product->stock;
        $movement->average_cost_after = $product->average_cost;
        $movement->notes = $notes;
        $movement->expires_on = $expiresOn;

        if ($reference !== null) {
            $movement->reference()->associate($reference);
        }

        $movement->save();

        return $movement;
    }
}
