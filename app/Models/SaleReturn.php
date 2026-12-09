<?php

namespace App\Models;

use App\Casts\DateOnly;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $sale_id
 * @property int $user_id
 * @property CarbonImmutable $occurred_on
 * @property int $total
 * @property int $offset_amount what came off the debt still owed
 * @property int $write_off_reversed what took back a written-off debt
 * @property int $refund_amount what was paid back in cash
 * @property string|null $notes
 * @property-read Sale $sale
 * @property-read User $user
 */
class SaleReturn extends Model
{
    protected function casts(): array
    {
        return [
            'occurred_on' => DateOnly::class,
            'total' => 'integer',
            'offset_amount' => 'integer',
            'write_off_reversed' => 'integer',
            'refund_amount' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Sale, $this>
     */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<SaleReturnItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(SaleReturnItem::class);
    }
}
