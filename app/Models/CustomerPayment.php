<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Enums\CustomerPaymentType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $sale_id
 * @property int $user_id
 * @property CarbonImmutable $occurred_on
 * @property int $amount
 * @property CustomerPaymentType $type
 * @property int|null $sale_return_id
 * @property string|null $notes
 * @property-read Sale $sale
 * @property-read User $user
 */
class CustomerPayment extends Model
{
    protected function casts(): array
    {
        return [
            'occurred_on' => DateOnly::class,
            'amount' => 'integer',
            'type' => CustomerPaymentType::class,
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
     * @return BelongsTo<SaleReturn, $this>
     */
    public function saleReturn(): BelongsTo
    {
        return $this->belongsTo(SaleReturn::class);
    }
}
