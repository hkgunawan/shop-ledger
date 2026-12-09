<?php

namespace App\Enums;

enum Role: string
{
    /** Keeps the catalog (products, categories, customers, suppliers) and the user list. */
    case Admin = 'admin';

    /**
     * Sells: sales, customer payments, sales returns, and today's cash book.
     * The owner sets how big a discount and how old a date a cashier may use
     * (see CashierLimits).
     */
    case Cashier = 'cashier';

    /** Runs the shop: everything, including purchases, money and reports. */
    case Owner = 'owner';

    public function label(): string
    {
        return match ($this) {
            self::Admin => __('Admin'),
            self::Cashier => __('Cashier'),
            self::Owner => __('Owner'),
        };
    }

    /**
     * @return list<Ability>
     */
    public function abilities(): array
    {
        return match ($this) {
            self::Owner => Ability::cases(),
            self::Admin => [Ability::ManageCatalog, Ability::ManageUsers],
            self::Cashier => [Ability::Sell, Ability::ViewCashBook],
        };
    }

    public function can(Ability $ability): bool
    {
        return in_array($ability, $this->abilities(), true);
    }
}
