<?php

namespace App\Support;

/**
 * Exact decimal maths for costs (bcmath, 4 decimal places), so average costs
 * never pick up float rounding errors. Money amounts themselves are whole
 * rupiah and stay plain integers.
 */
final class Decimal
{
    public const SCALE = 4;

    /**
     * @param  int|numeric-string  $value
     * @return numeric-string
     */
    public static function of(int|string $value): string
    {
        return bcadd((string) $value, '0', self::SCALE);
    }

    /**
     * @param  int|numeric-string  $a
     * @param  int|numeric-string  $b
     * @return numeric-string
     */
    public static function add(int|string $a, int|string $b): string
    {
        return bcadd((string) $a, (string) $b, self::SCALE);
    }

    /**
     * @param  int|numeric-string  $a
     * @param  int|numeric-string  $b
     * @return numeric-string
     */
    public static function sub(int|string $a, int|string $b): string
    {
        return bcsub((string) $a, (string) $b, self::SCALE);
    }

    /**
     * @param  int|numeric-string  $a
     * @param  int|numeric-string  $b
     * @return numeric-string
     */
    public static function mul(int|string $a, int|string $b): string
    {
        return bcround(bcmul((string) $a, (string) $b, self::SCALE * 2), self::SCALE);
    }

    /**
     * @param  int|numeric-string  $a
     * @param  int|numeric-string  $b
     * @return numeric-string
     */
    public static function div(int|string $a, int|string $b): string
    {
        return bcround(bcdiv((string) $a, (string) $b, self::SCALE * 2), self::SCALE);
    }

    /**
     * @param  int|numeric-string  $a
     * @param  int|numeric-string  $b
     */
    public static function compare(int|string $a, int|string $b): int
    {
        return bccomp((string) $a, (string) $b, self::SCALE);
    }

    /**
     * Round to whole rupiah, half away from zero.
     *
     * @param  int|numeric-string  $value
     */
    public static function toRupiah(int|string $value): int
    {
        return (int) bcround((string) $value, 0);
    }
}
