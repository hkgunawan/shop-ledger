<?php

namespace App\Enums;

/**
 * What lowers a credit purchase's balance. Only `Payment` leaves the till.
 */
enum SupplierPaymentType: string
{
    case Payment = 'payment';
    case ReturnOffset = 'return_offset';

    public function label(): string
    {
        return match ($this) {
            self::Payment => __('Payment'),
            self::ReturnOffset => __('Return'),
        };
    }

    public function isCash(): bool
    {
        return $this === self::Payment;
    }
}
