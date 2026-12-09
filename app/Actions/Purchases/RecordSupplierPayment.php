<?php

namespace App\Actions\Purchases;

use App\Enums\Ability;
use App\Enums\SupplierPaymentType;
use App\Models\Purchase;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Rules\WithinBackdateLimit;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class RecordSupplierPayment
{
    /**
     * @param  array<string, mixed>  $input  amount, occurred_on, notes
     */
    public function handle(User $by, Purchase $purchase, array $input): SupplierPayment
    {
        Gate::forUser($by)->authorize(Ability::Buy->value);

        /** @var array{amount: int, occurred_on: string, notes: string|null} $data */
        $data = Validator::make($input, [
            'amount' => ['required', 'integer', 'min:1'],
            'occurred_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after_or_equal:'.$purchase->occurred_on->toDateString(), new WithinBackdateLimit($by)],
            'notes' => ['nullable', 'string', 'max:1000'],
        ])->validate();

        return DB::transaction(function () use ($by, $purchase, $data): SupplierPayment {
            $purchase = Purchase::query()->whereKey($purchase->id)->lockForUpdate()->firstOrFail();

            if (! $purchase->isCredit() || $purchase->isVoided()) {
                throw ValidationException::withMessages(['amount' => __('Only credit purchases take payments.')]);
            }

            $balance = $purchase->balance();

            if ($balance === 0) {
                throw ValidationException::withMessages(['amount' => __('This purchase is already paid off.')]);
            }

            if ((int) $data['amount'] > $balance) {
                throw ValidationException::withMessages([
                    'amount' => __('The amount is more than what is still owed (:balance).', ['balance' => Money::format($balance)]),
                ]);
            }

            $occurredOn = CarbonImmutable::parse($data['occurred_on'])->startOfDay();

            $payment = new SupplierPayment;
            $payment->purchase_id = $purchase->id;
            $payment->user_id = $by->id;
            $payment->occurred_on = $occurredOn;
            $payment->amount = (int) $data['amount'];
            $payment->type = SupplierPaymentType::Payment;
            $payment->notes = $data['notes'] ?? null;
            $payment->save();

            $purchase->markPaidOffIfSettled($occurredOn);

            return $payment;
        });
    }
}
