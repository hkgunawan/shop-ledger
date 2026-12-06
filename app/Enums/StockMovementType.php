<?php

namespace App\Enums;

enum StockMovementType: string
{
    case Opening = 'opening';
    case Purchase = 'purchase';
    case Sale = 'sale';
    case SaleReturn = 'sale_return';
    case PurchaseReturn = 'purchase_return';
    case Adjustment = 'adjustment';
    case SaleVoid = 'sale_void';
    case PurchaseVoid = 'purchase_void';

    public function label(): string
    {
        return match ($this) {
            self::Opening => __('Opening stock'),
            self::Purchase => __('Purchase'),
            self::Sale => __('Sale'),
            self::SaleReturn => __('Sales return'),
            self::PurchaseReturn => __('Purchase return'),
            self::Adjustment => __('Stock count'),
            self::SaleVoid => __('Voided sale'),
            self::PurchaseVoid => __('Voided purchase'),
        };
    }
}
