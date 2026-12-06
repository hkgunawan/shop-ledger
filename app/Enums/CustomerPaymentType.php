<?php

namespace App\Enums;

/**
 * What lowers a credit sale's balance. Only `Payment` is money in the till;
 * the cash book must never count the other two.
 */
enum CustomerPaymentType: string
{
    case Payment = 'payment';
    case WriteOff = 'write_off';
    case ReturnOffset = 'return_offset';

    public function label(): string
    {
        return match ($this) {
            self::Payment => __('Payment'),
            self::WriteOff => __('Write-off'),
            self::ReturnOffset => __('Return'),
        };
    }

    public function isCash(): bool
    {
        return $this === self::Payment;
    }
}
