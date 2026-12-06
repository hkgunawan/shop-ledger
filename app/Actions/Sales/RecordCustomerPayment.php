<?php

namespace App\Actions\Sales;

use App\Enums\Ability;
use App\Enums\CustomerPaymentType;
use App\Models\CustomerPayment;
use App\Models\Sale;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * A customer pays part (or the rest) of a credit sale. The payment is tied
 * to its sale, and the sale is marked paid when nothing is left owing.
 */
final class RecordCustomerPayment
{
    /**
     * @param  array<string, mixed>  $input  amount, occurred_on, notes
     */
    public function handle(User $by, Sale $sale, array $input): CustomerPayment
    {
        Gate::forUser($by)->authorize(Ability::Sell->value);

        /** @var array{amount: int, occurred_on: string, notes: string|null} $data */
        $data = Validator::make($input, [
            'amount' => ['required', 'integer', 'min:1'],
            'occurred_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after_or_equal:'.$sale->occurred_on->toDateString()],
            'notes' => ['nullable', 'string', 'max:1000'],
        ])->validate();

        return DB::transaction(function () use ($by, $sale, $data): CustomerPayment {
            $sale = Sale::query()->whereKey($sale->id)->lockForUpdate()->firstOrFail();

            if (! $sale->isCredit() || $sale->isVoided()) {
                throw ValidationException::withMessages(['amount' => __('Only credit sales take payments.')]);
            }

            $balance = $sale->balance();

            if ($balance === 0) {
                throw ValidationException::withMessages(['amount' => __('This sale is already paid off.')]);
            }

            if ((int) $data['amount'] > $balance) {
                throw ValidationException::withMessages([
                    'amount' => __('The amount is more than what is still owed (:balance).', ['balance' => Money::format($balance)]),
                ]);
            }

            $occurredOn = CarbonImmutable::parse($data['occurred_on'])->startOfDay();

            $payment = new CustomerPayment;
            $payment->sale_id = $sale->id;
            $payment->user_id = $by->id;
            $payment->occurred_on = $occurredOn;
            $payment->amount = (int) $data['amount'];
            $payment->type = CustomerPaymentType::Payment;
            $payment->notes = $data['notes'] ?? null;
            $payment->save();

            $sale->markPaidOffIfSettled($occurredOn);

            return $payment;
        });
    }
}
