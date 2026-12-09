<?php

namespace App\Actions\Cash;

use App\Enums\Ability;
use App\Enums\CashEntryKind;
use App\Models\CashEntry;
use App\Models\User;
use App\Rules\WithinBackdateLimit;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Money in or out that is not a sale or a purchase: other income, rent,
 * wages, electricity, the owner putting money in or taking it home. Saved
 * with who entered it, so it always shows in the cash book.
 */
final class RecordCashEntry
{
    /**
     * @param  array<string, mixed>  $input  occurred_on, kind, amount, description
     */
    public function handle(User $by, array $input): CashEntry
    {
        Gate::forUser($by)->authorize(Ability::ManageCash->value);

        /** @var array{occurred_on: string, kind: string, amount: int, description: string} $data */
        $data = Validator::make($input, [
            'occurred_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', new WithinBackdateLimit($by)],
            'kind' => ['required', Rule::enum(CashEntryKind::class)],
            'amount' => ['required', 'integer', 'min:1', 'max:10000000000'],
            'description' => ['required', 'string', 'max:255'],
        ])->validate();

        $entry = new CashEntry($data);
        $entry->user_id = $by->id;
        $entry->save();

        return $entry;
    }
}
