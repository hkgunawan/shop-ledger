<?php

namespace App\Actions\Sales;

use App\Enums\Ability;
use App\Enums\CustomerPaymentType;
use App\Models\CustomerPayment;
use App\Models\Sale;
use App\Models\User;
use App\Rules\WithinBackdateLimit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * The owner gives up on what a customer still owes. Only the owner may do
 * it, a reason is required, and it is recorded (never a silent "mark paid").
 */
final class WriteOffSale
{
    /**
     * @param  array<string, mixed>  $input  reason, occurred_on
     */
    public function handle(User $by, Sale $sale, array $input): CustomerPayment
    {
        Gate::forUser($by)->authorize(Ability::WriteOff->value);

        /** @var array{reason: string, occurred_on: string} $data */
        $data = Validator::make($input, [
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'occurred_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after_or_equal:'.$sale->occurred_on->toDateString(), new WithinBackdateLimit($by)],
        ])->validate();

        return DB::transaction(function () use ($by, $sale, $data): CustomerPayment {
            $sale = Sale::query()->whereKey($sale->id)->lockForUpdate()->firstOrFail();
            $balance = $sale->balance();

            if (! $sale->isCredit() || $sale->isVoided() || $balance === 0) {
                throw ValidationException::withMessages(['reason' => __('There is nothing left to write off.')]);
            }

            $occurredOn = CarbonImmutable::parse($data['occurred_on'])->startOfDay();

            $writeOff = new CustomerPayment;
            $writeOff->sale_id = $sale->id;
            $writeOff->user_id = $by->id;
            $writeOff->occurred_on = $occurredOn;
            $writeOff->amount = $balance;
            $writeOff->type = CustomerPaymentType::WriteOff;
            $writeOff->notes = $data['reason'];
            $writeOff->save();

            $sale->markPaidOffIfSettled($occurredOn);

            return $writeOff;
        });
    }
}
