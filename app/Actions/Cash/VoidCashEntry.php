<?php

namespace App\Actions\Cash;

use App\Enums\Ability;
use App\Models\CashEntry;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Cash entries are never edited or deleted: a mistake is voided, and stays
 * on record with who voided it and why.
 */
final class VoidCashEntry
{
    /**
     * @param  array<string, mixed>  $input  reason
     */
    public function handle(User $by, CashEntry $entry, array $input): CashEntry
    {
        Gate::forUser($by)->authorize(Ability::VoidTransactions->value);

        /** @var array{reason: string} $data */
        $data = Validator::make($input, [
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ])->validate();

        return DB::transaction(function () use ($by, $entry, $data): CashEntry {
            $entry = CashEntry::query()->whereKey($entry->id)->lockForUpdate()->firstOrFail();

            if ($entry->isVoided()) {
                throw ValidationException::withMessages(['reason' => __('This entry is already void.')]);
            }

            $entry->voided_at = now();
            $entry->voided_by = $by->id;
            $entry->void_reason = $data['reason'];
            $entry->save();

            return $entry;
        });
    }
}
