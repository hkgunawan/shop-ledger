<?php

namespace App\Rules;

use App\Models\User;
use App\Support\CashierLimits;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A date no further back than the owner allows this user (see
 * CashierLimits). Goes after the date_format rule: anything that is not a
 * Y-m-d date is left to that rule.
 */
final readonly class WithinBackdateLimit implements ValidationRule
{
    public function __construct(private User $user) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $earliest = CashierLimits::current()->earliestDateFor($this->user);

        if ($earliest === null || ! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return;
        }

        if ($value < $earliest->toDateString()) {
            $fail($earliest->isToday()
                ? __('Only today\'s date can be used. Ask the owner to enter an earlier one.')
                : __('The earliest date you can use is :date. Ask the owner to enter an earlier one.', ['date' => $earliest->translatedFormat('j M Y')]));
        }
    }
}
