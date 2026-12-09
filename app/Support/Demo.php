<?php

namespace App\Support;

use Flux\Flux;

/**
 * The public demo (DEMO_MODE=true). Every visitor shares the same logins, so
 * the demo refuses changes that would lock out or confuse the next visitor.
 */
final class Demo
{
    public static function enabled(): bool
    {
        return config('demo.enabled') === true;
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
