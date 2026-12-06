<?php

namespace App\Enums;

/**
 * Money in or out that is not a sale or a purchase.
 *
 * Only other income and expenses count towards profit. The owner putting
 * money in (capital) or taking money home (drawings) changes the cash in
 * the drawer, but it is not income or an expense of the shop.
 */
enum CashEntryKind: string
{
    case Income = 'income';
    case Expense = 'expense';
    case OwnerIn = 'owner_in';
    case OwnerOut = 'owner_out';

    public function isMoneyIn(): bool
    {
        return $this === self::Income || $this === self::OwnerIn;
    }

    public function countsTowardsProfit(): bool
    {
        return $this === self::Income || $this === self::Expense;
    }

    public function label(): string
    {
        return match ($this) {
            self::Income => __('Other income'),
            self::Expense => __('Expense'),
            self::OwnerIn => __('Owner puts money in'),
            self::OwnerOut => __('Owner takes money out'),
        };
    }
}
