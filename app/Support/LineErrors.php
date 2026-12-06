<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

/**
 * Actions report line errors by position ("items.2.quantity"). A form that
 * only sends some of its lines needs them under its own field names, so the
 * message shows next to the right line.
 */
final class LineErrors
{
    /**
     * @param  list<int>  $lineIds  the id of the line sent at each position
     */
    public static function remap(ValidationException $exception, array $lineIds, string $prefix): ValidationException
    {
        $errors = [];

        foreach ($exception->errors() as $key => $messages) {
            if (preg_match('/^items\.(\d+)\.\w+$/', $key, $match) === 1 && isset($lineIds[(int) $match[1]])) {
                $key = $prefix.'.'.$lineIds[(int) $match[1]];
            }

            $errors[$key] = array_merge($errors[$key] ?? [], $messages);
        }

        return ValidationException::withMessages($errors);
    }
}
