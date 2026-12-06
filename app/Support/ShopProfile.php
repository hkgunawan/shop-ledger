<?php

namespace App\Support;

use App\Models\Setting;

/**
 * The shop's own details, printed on receipts: set by the owner on the
 * shop settings page.
 */
final readonly class ShopProfile
{
    public const KEYS = ['shop_name', 'shop_address', 'shop_phone', 'receipt_footer'];

    public function __construct(
        public string $name,
        public ?string $address,
        public ?string $phone,
        public ?string $receiptFooter,
    ) {}

    public static function current(): self
    {
        $values = Setting::query()->whereIn('key', self::KEYS)->pluck('value', 'key');

        return new self(
            name: self::text($values->get('shop_name')) ?? (string) config('app.name'),
            address: self::text($values->get('shop_address')),
            phone: self::text($values->get('shop_phone')),
            receiptFooter: self::text($values->get('receipt_footer')),
        );
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? $value : null;
    }
}
