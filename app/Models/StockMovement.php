<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Enums\StockMovementType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * One line of a product's stock card. Written only by App\Services\Inventory.
 *
 * @property int $id
 * @property int $product_id
 * @property int $user_id
 * @property CarbonImmutable $occurred_on
 * @property StockMovementType $type
 * @property int $quantity
 * @property numeric-string $unit_cost
 * @property int $stock_after
 * @property numeric-string $average_cost_after
 * @property CarbonImmutable|null $expires_on
 * @property string|null $reference_type
 * @property int|null $reference_id
 * @property string|null $notes
 * @property CarbonImmutable|null $created_at
 * @property-read Product $product
 * @property-read User $user
 */
class StockMovement extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'occurred_on' => DateOnly::class,
            'type' => StockMovementType::class,
            'quantity' => 'integer',
            'unit_cost' => 'decimal:4',
            'stock_after' => 'integer',
            'average_cost_after' => 'decimal:4',
            'expires_on' => DateOnly::class,
        ];
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function reference(): MorphTo
    {
        return $this->morphTo();
    }
}
