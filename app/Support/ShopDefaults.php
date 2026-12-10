<?php

namespace App\Support;

use App\Models\Setting;

/**
 * Numbers the owner sets for the whole shop on the shop details page:
 *
 * - how many days a credit sale gets to be paid, as the date the counter
 *   screen suggests (pay-after-harvest credit runs for months, not weeks);
 *   the cashier can still change it on each sale;
 * - how many days before a delivery expires the owner is warned about it.
 */
final readonly class ShopDefaults
{
    public const CREDIT_DAYS_SETTING = 'credit_days';

    public const EXPIRY_WARNING_SETTING = 'expiry_warning_days';

    public const DEFAULT_CREDIT_DAYS = 30;

    public const DEFAULT_EXPIRY_WARNING_DAYS = 60;

    public const MAX_DAYS = 365;

    public function __construct(
        public int $creditDays,
        public int $expiryWarningDays,
    ) {}

    public static function current(): self
    {
        $values = Setting::query()->whereIn('key', [self::CREDIT_DAYS_SETTING, self::EXPIRY_WARNING_SETTING])->pluck('value', 'key');

        return new self(
            creditDays: self::number($values->get(self::CREDIT_DAYS_SETTING), self::DEFAULT_CREDIT_DAYS),
            expiryWarningDays: self::number($values->get(self::EXPIRY_WARNING_SETTING), self::DEFAULT_EXPIRY_WARNING_DAYS),
        );
    }

    public static function save(int $creditDays, int $expiryWarningDays): void
    {
        Setting::put(self::CREDIT_DAYS_SETTING, (string) $creditDays);
        Setting::put(self::EXPIRY_WARNING_SETTING, (string) $expiryWarningDays);
    }

    private static function number(mixed $value, int $default): int
    {
        return is_string($value) && ctype_digit($value) ? max(1, min((int) $value, self::MAX_DAYS)) : $default;
    }
}
