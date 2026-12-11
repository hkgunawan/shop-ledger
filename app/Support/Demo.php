<?php

namespace App\Support;

use App\Models\Setting;
use Flux\Flux;

/**
 * The public demo (DEMO_MODE=true). Every visitor shares the same logins, so
 * the demo refuses changes that would lock out or confuse the next visitor.
 */
final class Demo
{
    /** The setting DemoSeeder leaves behind; a real shop never has it. */
    public const DATA_SETTING = 'demo_data';

    /**
     * On only with DEMO_MODE=true and a database made by DemoSeeder. Switched
     * on by mistake in a real shop, it does nothing: no one-click logins on
     * the shop's own "admin" or "cashier", and no reset that wipes real data.
     */
    public static function enabled(): bool
    {
        return config('demo.enabled') === true
            && once(fn (): bool => Setting::get(self::DATA_SETTING) === '1');
    }

    /**
     * Minutes between demo resets, or null when there is no snapshot to go
     * back to (the demo image always has one, made when it is built).
     */
    public static function resetMinutes(): ?int
    {
        return is_file((string) config('demo.snapshot')) ? max(1, (int) config('demo.reset_every')) : null;
    }

    /**
     * In the demo: tells the visitor this change is turned off, and returns
     * true so the caller stops. Outside the demo: returns false.
     */
    public static function refuses(): bool
    {
        if (! self::enabled()) {
            return false;
        }

        Flux::toast(variant: 'warning', text: __('This is turned off in the demo.'));

        return true;
    }
}
