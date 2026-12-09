<?php

namespace App\Support;

use App\Enums\Ability;
use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;

/**
 * How far a cashier may go, set by the owner on the shop details page: the
 * biggest discount on one sale line, and how many days back a sale, payment
 * or return may be dated (so yesterday's paper notes can be typed in, but
 * last month's books, which the owner has already checked, stay as they
 * are). The owner is never limited.
 */
final readonly class CashierLimits
{
    public const DISCOUNT_SETTING = 'cashier_discount_percent';

    public const DAYS_BACK_SETTING = 'cashier_days_back';

    public const DEFAULT_DISCOUNT_PERCENT = 10;

    public const DEFAULT_DAYS_BACK = 1;

    public const MAX_DAYS_BACK = 31;

    public function __construct(
        public int $discountPercent,
        public int $daysBack,
    ) {}

    public static function current(): self
    {
        $values = Setting::query()->whereIn('key', [self::DISCOUNT_SETTING, self::DAYS_BACK_SETTING])->pluck('value', 'key');

        return new self(
            discountPercent: self::number($values->get(self::DISCOUNT_SETTING), self::DEFAULT_DISCOUNT_PERCENT, 100),
            daysBack: self::number($values->get(self::DAYS_BACK_SETTING), self::DEFAULT_DAYS_BACK, self::MAX_DAYS_BACK),
        );
    }

    public static function save(int $discountPercent, int $daysBack): void
    {
        Setting::put(self::DISCOUNT_SETTING, (string) $discountPercent);
        Setting::put(self::DAYS_BACK_SETTING, (string) $daysBack);
    }

    /**
     * The earliest date this user may give a sale, payment or return, or
     * null when any past date is fine.
     */
    public function earliestDateFor(User $user): ?CarbonImmutable
    {
        return Gate::forUser($user)->allows(Ability::Backdate->value)
            ? null
            : CarbonImmutable::today()->subDays($this->daysBack);
    }

    /**
     * The most this user may take off a sale line worth $lineValue.
     */
    public function maxDiscountFor(User $user, int $lineValue): int
    {
        return Gate::forUser($user)->allows(Ability::GiveAnyDiscount->value)
            ? $lineValue
            : intdiv($lineValue * $this->discountPercent, 100);
    }

    private static function number(mixed $value, int $default, int $max): int
    {
        return is_string($value) && ctype_digit($value) ? min((int) $value, $max) : $default;
    }
}
