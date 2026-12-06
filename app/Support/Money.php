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
}
