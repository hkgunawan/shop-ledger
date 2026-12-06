<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Enums\CashDirection;
use Carbon\CarbonImmutable;
use Database\Factories\CashEntryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property CarbonImmutable $occurred_on
 * @property CashDirection $direction
 * @property int $amount
 * @property string $description
 * @property-read User $user
 */
#[Fillable(['occurred_on', 'direction', 'amount', 'description'])]
class CashEntry extends Model
{
    /** @use HasFactory<CashEntryFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'occurred_on' => DateOnly::class,
            'direction' => CashDirection::class,
            'amount' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
