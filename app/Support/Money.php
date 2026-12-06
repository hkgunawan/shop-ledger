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
     * "10,000", "Rp 10 000", "Rp 15.000,-" or "15.000,00" (zero cents are
     * fine; a separator followed by three digits is always a thousands
     * separator). Anything else, such as real cents ("10.000,50"), is passed
     * through unchanged so validation rejects it with a message, instead of
     * being read as an amount a hundred times too big.
     */
    public static function parse(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        $text = (string) preg_replace(['/^\s*rp\.?\s*/i', '/[.,]-\s*$/'], '', trim($value));

        if (preg_match('/^(.*\d)[.,](\d{1,2})$/', $text, $match) === 1) {
            if ((int) $match[2] !== 0) {
                return $value;
            }

            $text = $match[1];
        }

        $digits = (string) preg_replace('/[\s.,]/', '', $text);

        if ($digits === '') {
            return null;
        }

        return ctype_digit($digits) ? (int) $digits : $value;
    }
}
