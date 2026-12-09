<?php

namespace App\Actions\Sales;

use App\Enums\Ability;
use App\Enums\CustomerPaymentType;
use App\Models\CustomerPayment;
use App\Models\Sale;
use App\Models\User;
use App\Rules\WithinBackdateLimit;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * A customer pays part (or the rest) of a credit sale. The payment is tied
 * to its sale, and the sale is marked paid when nothing is left owing.
 *
 * A customer who pays after the debt was written off is not turned away:
 * the money goes in the till like any payment, and it takes back that much
 * of the write-off (a recovery), so the profit gets it back too.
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
            'occurred_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after_or_equal:'.$sale->occurred_on->toDateString(), new WithinBackdateLimit($by)],
            'notes' => ['nullable', 'string', 'max:1000'],
        ])->validate();

        return DB::transaction(function () use ($by, $sale, $data): CustomerPayment {
            $sale = Sale::query()->whereKey($sale->id)->lockForUpdate()->firstOrFail();

            if (! $sale->isCredit() || $sale->isVoided()) {
                throw ValidationException::withMessages(['amount' => __('Only credit sales take payments.')]);
            }

            $amount = (int) $data['amount'];
            $type = $this->typeFor($sale, $amount);
            $occurredOn = CarbonImmutable::parse($data['occurred_on'])->startOfDay();

            $payment = new CustomerPayment;
            $payment->sale_id = $sale->id;
            $payment->user_id = $by->id;
            $payment->occurred_on = $occurredOn;
            $payment->amount = $amount;
            $payment->type = $type;
            $payment->notes = $data['notes'] ?? null;
            $payment->save();

            $sale->markPaidOffIfSettled($occurredOn);

            return $payment;
        });
    }

    /**
     * A payment while money is owed; a recovery once the debt was written off.
     */
    private function typeFor(Sale $sale, int $amount): CustomerPaymentType
    {
        $balance = $sale->balance();

        if ($balance > 0) {
            if ($amount > $balance) {
                throw ValidationException::withMessages([
                    'amount' => __('The amount is more than what is still owed (:balance).', ['balance' => Money::format($balance)]),
                ]);
            }

            return CustomerPaymentType::Payment;
        }

        $writtenOff = $sale->writtenOff();

        if ($writtenOff === 0) {
            throw ValidationException::withMessages(['amount' => __('This sale is already paid off.')]);
        }

        if ($amount > $writtenOff) {
            throw ValidationException::withMessages([
                'amount' => __('The amount is more than what was written off (:amount).', ['amount' => Money::format($writtenOff)]),
            ]);
        }

        return CustomerPaymentType::Recovery;
    }
}
