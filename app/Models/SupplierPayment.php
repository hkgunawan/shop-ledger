<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Enums\SupplierPaymentType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $purchase_id
 * @property int $user_id
 * @property CarbonImmutable $occurred_on
 * @property int $amount
 * @property SupplierPaymentType $type
 * @property int|null $purchase_return_id
 * @property string|null $notes
 * @property-read Purchase $purchase
 * @property-read User $user
 */
class SupplierPayment extends Model
{
    protected function casts(): array
    {
        return [
            'occurred_on' => DateOnly::class,
            'amount' => 'integer',
            'type' => SupplierPaymentType::class,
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
     * @return BelongsTo<PurchaseReturn, $this>
     */
    public function purchaseReturn(): BelongsTo
    {
        return $this->belongsTo(PurchaseReturn::class);
    }
}
