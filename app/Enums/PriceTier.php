<?php

namespace App\Enums;

use App\Models\Customer;

/**
 * Every product has three prices. Which one applies is decided on the server
 * from who buys and how they pay, never taken from the browser.
 */
enum PriceTier: string
{
    /** Anyone paying cash: a walk-in buyer, or a customer who isn't a trader. */
    case Retail = 'retail';

    /** A customer marked as a trader (who resells), paying cash. */
    case Trader = 'trader';

    /** A customer buying on credit ("bon"). */
    case Credit = 'credit';

    public static function for(?Customer $customer, PaymentType $paymentType): self
    {
        if ($customer === null) {
            return self::Retail;
        }

        if ($paymentType === PaymentType::Credit) {
            return self::Credit;
        }

        return $customer->is_trader ? self::Trader : self::Retail;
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
