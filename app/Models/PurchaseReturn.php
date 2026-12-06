<?php

namespace App\Models;

use App\Casts\DateOnly;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $purchase_id
 * @property int $user_id
 * @property CarbonImmutable $occurred_on
 * @property int $total
 * @property int $offset_amount
 * @property int $refund_amount
 * @property string|null $notes
 * @property-read Purchase $purchase
 * @property-read User $user
 */
class PurchaseReturn extends Model
{
    protected function casts(): array
    {
        return [
            'occurred_on' => DateOnly::class,
            'total' => 'integer',
            'offset_amount' => 'integer',
            'refund_amount' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Purchase, $this>
     */
    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<PurchaseReturnItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(PurchaseReturnItem::class);
    }
}
