<?php

namespace App\Enums;

/**
 * What happens to a credit sale's debt after the sale.
 *
 * A payment, a write-off and a return offset settle the debt. A recovery is
 * money paid after the debt was written off: it settles nothing (the
 * write-off already did), it takes back that much of the write-off instead.
 * Only payments and recoveries are money in the till; the cash book must
 * never count a write-off or a return offset.
 */
enum CustomerPaymentType: string
{
    case Payment = 'payment';
    case WriteOff = 'write_off';
    case ReturnOffset = 'return_offset';
    case Recovery = 'recovery';

    public function label(): string
    {
        return match ($this) {
            self::Payment => __('Payment'),
            self::WriteOff => __('Write-off'),
            self::ReturnOffset => __('Return'),
            self::Recovery => __('Paid after write-off'),
        };
    }

    public function isCash(): bool
    {
        return $this === self::Payment || $this === self::Recovery;
    }

    /**
     * The types that lower what the customer still owes.
     *
     * @return list<self>
     */
    public static function settling(): array
    {
        return [self::Payment, self::WriteOff, self::ReturnOffset];
    }

    /**
     * The types that are money in the till.
     *
     * @return list<self>
     */
    public static function cash(): array
    {
        return array_values(array_filter(self::cases(), fn (self $type): bool => $type->isCash()));
    }
}
