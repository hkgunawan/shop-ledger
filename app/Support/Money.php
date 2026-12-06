<?php

namespace App\Support;

final class Money
{
    /**
     * Whole rupiah, written the local way: "Rp 1.250.000" in Indonesian,
     * "Rp 1,250,000" in English.
     */
    public static function format(int|string|null $amount): string
    {
        $amount = (int) ($amount ?? 0);
        $thousands = app()->getLocale() === 'id' ? '.' : ',';
        $sign = $amount < 0 ? '-' : '';

        return $sign.'Rp '.number_format(abs($amount), 0, '', $thousands);
    }

    /**
     * Read an amount typed into a form the way people write it: "10.000",
     * "10,000", "Rp 10 000". Anything that is not a plain whole number is
     * passed through unchanged, so validation can reject it with a message.
     */
    public static function parse(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        $digits = preg_replace('/^\s*rp\.?|[\s.,]/i', '', $value) ?? '';

        if ($digits === '') {
            return null;
        }

        return ctype_digit($digits) ? (int) $digits : $value;
    }
}
