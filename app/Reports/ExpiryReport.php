<?php

namespace App\Reports;

use App\Enums\StockMovementType;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\StockMovement;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Which stock on the shelf expires when, for seed and farm chemicals.
 *
 * The shop does not count stock per delivery, so this is an estimate: the
 * oldest goods are taken to be sold first, which means the newest deliveries
 * (and opening stock) are what is left. Each delivery counts what was
 * received less anything sent back to the supplier; voided purchases do not
 * count. Stock from a delivery without an expiry date is left out.
 */
final class ExpiryReport
{
    /**
     * @return Collection<int, array{product: Product, quantity: int, expires_on: CarbonImmutable, days_left: int}>
     */
    public function onShelf(): Collection
    {
        $productIds = StockMovement::query()->whereNotNull('expires_on')->distinct()->pluck('product_id');

        $products = Product::query()->available()->where('stock', '>', 0)->whereIn('id', $productIds)->get()->keyBy('id');

        if ($products->isEmpty()) {
            return collect();
        }

        $deliveries = StockMovement::query()
            ->whereIn('product_id', $products->keys())
            ->whereIn('type', [StockMovementType::Opening, StockMovementType::Purchase])
            ->where('quantity', '>', 0)
            ->whereNot(fn ($query) => $query
                ->where('reference_type', 'purchase')
                ->whereIn('reference_id', Purchase::query()->whereNotNull('voided_at')->select('id')))
            ->orderByDesc('occurred_on')
            ->orderByDesc('id')
            ->get()
            ->groupBy('product_id');

        /** @var Collection<string, int> $sentBack purchase id-product id => quantity sent back */
        $sentBack = DB::table('purchase_return_items')
            ->join('purchase_items', 'purchase_items.id', '=', 'purchase_return_items.purchase_item_id')
            ->whereIn('purchase_return_items.product_id', $products->keys())
            ->groupBy('purchase_items.purchase_id', 'purchase_return_items.product_id')
            ->selectRaw('purchase_items.purchase_id as purchase_id, purchase_return_items.product_id as product_id, sum(purchase_return_items.quantity) as quantity')
            ->get()
            ->mapWithKeys(fn (object $row): array => [$row->purchase_id.'-'.$row->product_id => (int) $row->quantity]);

        $today = CarbonImmutable::today();
        $batches = [];

        foreach ($products as $product) {
            $left = $product->stock;

            /** @var StockMovement $delivery */
            foreach ($deliveries->get($product->id, collect()) as $delivery) {
                if ($left <= 0) {
                    break;
                }

                $received = $delivery->quantity;

                if ($delivery->reference_type === 'purchase') {
                    $received -= $sentBack->get($delivery->reference_id.'-'.$product->id, 0);
                }

                $quantity = max(0, min($left, $received));
                $left -= $quantity;

                if ($quantity === 0 || $delivery->expires_on === null) {
                    continue;
                }

                $key = $product->id.'-'.$delivery->expires_on->toDateString();

                if (isset($batches[$key])) {
                    $batches[$key]['quantity'] += $quantity;

                    continue;
                }

                $batches[$key] = [
                    'product' => $product,
                    'quantity' => $quantity,
                    'expires_on' => $delivery->expires_on,
                    'days_left' => (int) round($today->diffInDays($delivery->expires_on, false)),
                ];
            }
        }

        return collect(array_values($batches))
            ->sortBy([['days_left', 'asc'], fn (array $a, array $b) => strcmp($a['product']->name, $b['product']->name)])
            ->values();
    }

    /**
     * Stock that expires within the given number of days, or already has.
     *
     * @return Collection<int, array{product: Product, quantity: int, expires_on: CarbonImmutable, days_left: int}>
     */
    public function expiringWithin(int $days): Collection
    {
        return $this->onShelf()->filter(fn (array $batch) => $batch['days_left'] <= $days)->values();
    }
}
