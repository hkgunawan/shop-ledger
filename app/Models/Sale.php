<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Enums\CustomerPaymentType;
use App\Enums\PaymentType;
use App\Enums\PriceTier;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A sale is never edited or deleted once saved: a mistake is undone by
 * voiding it (which puts the stock back) and entering it again.
 *
 * @property int $id
 * @property int|null $customer_id
 * @property int $user_id
 * @property CarbonImmutable $occurred_on
 * @property PaymentType $payment_type
 * @property PriceTier $price_tier
 * @property CarbonImmutable|null $due_on
 * @property int $subtotal
 * @property int $discount_total
 * @property int $total
 * @property CarbonImmutable|null $paid_off_on
 * @property string|null $notes
 * @property CarbonImmutable|null $voided_at
 * @property int|null $voided_by
 * @property string|null $void_reason
 * @property-read Customer|null $customer
 * @property-read User $user
 */
class Sale extends Model
{
    protected function casts(): array
    {
        return [
            'occurred_on' => DateOnly::class,
            'due_on' => DateOnly::class,
            'paid_off_on' => DateOnly::class,
            'voided_at' => 'datetime',
            'payment_type' => PaymentType::class,
            'price_tier' => PriceTier::class,
            'subtotal' => 'integer',
            'discount_total' => 'integer',
            'total' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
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
     * @return HasMany<SaleItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    /**
     * What settles the debt: payments, write-offs and amounts a return took
     * off it. Every balance is worked out from these. Money paid after a
     * write-off is in recoveries() instead: the write-off already settled
     * the debt.
     *
     * @return HasMany<CustomerPayment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(CustomerPayment::class)->whereIn('type', CustomerPaymentType::settling());
    }

    /**
     * Money the customer paid after the debt was written off: real cash,
     * and it takes back that much of the write-off.
     *
     * @return HasMany<CustomerPayment, $this>
     */
    public function recoveries(): HasMany
    {
        return $this->hasMany(CustomerPayment::class)->where('type', CustomerPaymentType::Recovery);
    }

    /**
     * @return HasMany<SaleReturn, $this>
     */
    public function returns(): HasMany
    {
        return $this->hasMany(SaleReturn::class);
    }

    /**
     * The number printed on receipts and lists, e.g. S-00042.
     */
    public function number(): string
    {
        return sprintf('S-%05d', $this->id);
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
     * What the customer still owes, read fresh from the database. A cash
     * sale is paid at the counter, so it never has a balance.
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
     * What was written off and not yet taken back by a return or a later
     * payment, read fresh from the database. balance() counts a write-off as
     * settled, but the customer never paid it, so a return must never pay it
     * out in cash.
     */
    public function writtenOff(): int
    {
        $writtenOff = (int) $this->payments()->where('type', CustomerPaymentType::WriteOff)->sum('amount');
        $takenBack = (int) $this->returns()->sum('write_off_reversed') + (int) $this->recoveries()->sum('amount');

        return max(0, $writtenOff - $takenBack);
    }

    /**
     * Mark the sale paid once nothing is left owing. The date is the day of
     * the payment, return or write-off that settled it.
     */
    public function markPaidOffIfSettled(CarbonImmutable $on): void
    {
        if ($this->paid_off_on === null && $this->total - (int) $this->payments()->sum('amount') <= 0) {
            $this->paid_off_on = $on;
            $this->save();
        }
    }

    /**
     * @param  Builder<Sale>  $query
     */
    public function scopeNotVoided(Builder $query): void
    {
        $query->whereNull('voided_at');
    }

    /**
     * Credit sales that still have money owing.
     *
     * @param  Builder<Sale>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('voided_at')
            ->where('payment_type', PaymentType::Credit)
            ->whereNull('paid_off_on');
    }
}
