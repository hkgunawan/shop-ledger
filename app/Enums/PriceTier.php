<?php

namespace App\Enums;

/**
 * Every product has three prices. Which one applies is decided on the server
 * from who buys and how they pay, never taken from the browser.
 */
enum PriceTier: string
{
    /** Walk-in buyer, no customer record: always cash. */
    case Retail = 'retail';

    /** Known customer paying cash (traders who resell). */
    case Trader = 'trader';

    /** Known customer buying on credit ("bon"). */
    case Credit = 'credit';

    public static function for(bool $hasCustomer, PaymentType $paymentType): self
    {
        if (! $hasCustomer) {
            return self::Retail;
        }

        return $paymentType === PaymentType::Credit ? self::Credit : self::Trader;
    }

    public function priceColumn(): string
    {
        return $this->value.'_price';
    }

    public function label(): string
    {
        return match ($this) {
            self::Retail => __('Retail price'),
            self::Trader => __('Trader price'),
            self::Credit => __('Credit price'),
        };
    }
}
