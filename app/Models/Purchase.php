<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Enums\PaymentType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Like a sale, a purchase is never edited or deleted: it is voided and entered again.
 *
 * @property int $id
 * @property int $supplier_id
 * @property int $user_id
 * @property CarbonImmutable $occurred_on
 * @property string|null $supplier_invoice_no
 * @property PaymentType $payment_type
 * @property CarbonImmutable|null $due_on
 * @property int $total
 * @property CarbonImmutable|null $paid_off_on
 * @property string|null $notes
 * @property CarbonImmutable|null $voided_at
 * @property int|null $voided_by
 * @property string|null $void_reason
 * @property-read Supplier $supplier
 * @property-read User $user
 */
class Purchase extends Model
{
    protected function casts(): array
    {
        return [
            'occurred_on' => DateOnly::class,
            'due_on' => DateOnly::class,
            'paid_off_on' => DateOnly::class,
            'voided_at' => 'datetime',
            'payment_type' => PaymentType::class,
            'total' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function voidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    /**
     * @return HasMany<PurchaseItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(PurchaseItem::class);
    }

    /**
     * @return HasMany<SupplierPayment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(SupplierPayment::class);
    }

    /**
     * @return HasMany<PurchaseReturn, $this>
     */
    public function returns(): HasMany
    {
        return $this->hasMany(PurchaseReturn::class);
    }

    /**
     * The number printed on receipts and lists, e.g. P-00042.
     */
    public function number(): string
    {
        return sprintf('P-%05d', $this->id);
    }

    public function isCredit(): bool
    {
        return $this->payment_type === PaymentType::Credit;
    }

    public function isVoided(): bool
    {
        return $this->voided_at !== null;
    }

    public function isPaidOff(): bool
    {
        return $this->paid_off_on !== null;
    }

    /**
     * What the shop still owes the supplier, read fresh from the database.
     */
    public function balance(): int
    {
        if (! $this->isCredit() || $this->isVoided()) {
            return 0;
        }

        $paid = array_key_exists('payments_sum_amount', $this->attributes)
            ? (int) $this->attributes['payments_sum_amount']
            : (int) $this->payments()->sum('amount');

        return max(0, $this->total - $paid);
    }

    /**
     * Mark the purchase paid once nothing is left owing.
     */
    public function markPaidOffIfSettled(CarbonImmutable $on): void
    {
        if ($this->paid_off_on === null && $this->total - (int) $this->payments()->sum('amount') <= 0) {
            $this->paid_off_on = $on;
            $this->save();
        }
    }

    /**
     * @param  Builder<Purchase>  $query
     */
    public function scopeNotVoided(Builder $query): void
    {
        $query->whereNull('voided_at');
    }

    /**
     * Credit purchases that still have money owing.
     *
     * @param  Builder<Purchase>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('voided_at')
            ->where('payment_type', PaymentType::Credit)
            ->whereNull('paid_off_on');
    }
}
