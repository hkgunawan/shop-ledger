<?php

namespace App\Models;

use App\Enums\PriceTier;
use Carbon\CarbonImmutable;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $category_id
 * @property string $name
 * @property string|null $sku
 * @property string $unit
 * @property string|null $description
 * @property int $retail_price
 * @property int $trader_price
 * @property int $credit_price
 * @property int $stock
 * @property numeric-string $average_cost
 * @property int $min_stock
 * @property string|null $image_path
 * @property CarbonImmutable|null $archived_at
 * @property-read Category $category
 */
#[Fillable(['category_id', 'name', 'sku', 'unit', 'description', 'retail_price', 'trader_price', 'credit_price', 'min_stock', 'image_path'])]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory;

    /**
     * Same defaults as the database, so a new product has them before it is saved.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'unit' => 'pcs',
        'stock' => 0,
        'average_cost' => '0.0000',
        'min_stock' => 0,
    ];

    protected function casts(): array
    {
        return [
            'retail_price' => 'integer',
            'trader_price' => 'integer',
            'credit_price' => 'integer',
            'stock' => 'integer',
            'average_cost' => 'decimal:4',
            'min_stock' => 'integer',
            'archived_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return HasMany<StockMovement, $this>
     */
    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function priceFor(PriceTier $tier): int
    {
        return match ($tier) {
            PriceTier::Retail => $this->retail_price,
            PriceTier::Trader => $this->trader_price,
            PriceTier::Credit => $this->credit_price,
        };
    }

    public function isBelowMinimum(): bool
    {
        return $this->stock < $this->min_stock;
    }

    /**
     * @param  Builder<Product>  $query
     */
    public function scopeAvailable(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    /**
     * @param  Builder<Product>  $query
     */
    public function scopeBelowMinimum(Builder $query): void
    {
        $query->whereColumn('stock', '<', 'min_stock');
    }
}
