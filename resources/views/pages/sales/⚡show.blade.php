<?php

use App\Actions\Sales\RecordCustomerPayment;
use App\Actions\Sales\RecordSaleReturn;
use App\Actions\Sales\VoidSale;
use App\Actions\Sales\WriteOffSale;
use App\Models\Sale;
use App\Support\LineErrors;
use App\Support\Money;
use Flux\Flux;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Sale')] class extends Component {
    public Sale $sale;

    public string $amount = '';

    public string $paidOn = '';

    public string $paymentNotes = '';

    /** @var array<int|string, int|string> sale item id => quantity to return */
    public array $returnQuantities = [];

    public string $returnedOn = '';

    public string $returnNotes = '';

    public string $writeOffReason = '';

    public string $voidReason = '';

    public function mount(Sale $sale): void
    {
        $this->sale = $sale;
        $this->paidOn = $this->returnedOn = now()->toDateString();
    }

    #[Computed]
    public function record(): Sale
    {
        return Sale::query()
            ->with(['customer', 'user', 'voidedBy', 'items.product', 'items.returnItems', 'payments.user', 'recoveries.user', 'returns.user', 'returns.items.product'])
            ->withSum('payments', 'amount')
            ->findOrFail($this->sale->id);
    }

    public function recordPayment(RecordCustomerPayment $action): void
    {
        $this->resetErrorBag();

        $action->handle(auth()->user(), $this->sale, [
            'amount' => Money::parse($this->amount),
            'occurred_on' => $this->paidOn,
            'notes' => trim($this->paymentNotes) === '' ? null : $this->paymentNotes,
        ]);

        $this->reset('amount', 'paymentNotes');
        $this->done('payment', __('Payment saved.'));
    }

    public function recordReturn(RecordSaleReturn $action): void
    {
        $this->resetErrorBag();

        $items = collect($this->returnQuantities)
            ->filter(fn ($quantity) => $quantity !== '' && $quantity !== null && (int) $quantity !== 0)
            ->map(fn ($quantity, $itemId) => ['sale_item_id' => (int) $itemId, 'quantity' => $quantity])
            ->values()
            ->all();

        try {
            $action->handle(auth()->user(), $this->sale, [
                'occurred_on' => $this->returnedOn,
                'notes' => trim($this->returnNotes) === '' ? null : $this->returnNotes,
                'items' => $items,
            ]);
        } catch (ValidationException $e) {
            throw LineErrors::remap($e, array_column($items, 'sale_item_id'), 'returnQuantities');
        }

        $this->reset('returnQuantities', 'returnNotes');
        $this->done('return', __('Return saved.'));
    }

    public function writeOff(WriteOffSale $action): void
    {
        $this->resetErrorBag();

        $action->handle(auth()->user(), $this->sale, ['reason' => $this->writeOffReason, 'occurred_on' => now()->toDateString()]);

        $this->reset('writeOffReason');
        $this->done('write-off', __('The debt was written off.'));
    }

    public function void(VoidSale $action): void
    {
        $this->resetErrorBag();

        $action->handle(auth()->user(), $this->sale, ['reason' => $this->voidReason]);

        $this->reset('voidReason');
        $this->done('void', __('The sale is void and its goods are back in stock.'));
    }

    private function done(string $modal, string $message): void
    {
        unset($this->record);
        Flux::modal($modal)->close();
        Flux::toast(variant: 'success', text: $message);
    }
}; ?>

@php
    $sale = $this->record;
    $balance = $sale->balance();
    $writtenOff = $sale->isCredit() && ! $sale->isVoided() ? $sale->writtenOff() : 0;
    $hasActivity = $sale->payments->isNotEmpty() || $sale->returns->isNotEmpty();
    $returnable = $sale->items->filter(fn ($item) => $item->quantity - $item->returnItems->sum('quantity') > 0);
    // Payments and returns can't be dated before the sale, nor further back than a cashier may go.
    $earliest = \App\Support\CashierLimits::current()->earliestDateFor(auth()->user());
    $minDate = ($earliest !== null && $earliest->greaterThan($sale->occurred_on) ? $earliest : $sale->occurred_on)->toDateString();
@endphp

<div>
    <x-page-header :title="__('Sale :number', ['number' => $sale->number()])" :subtitle="$sale->occurred_on->translatedFormat('l, j F Y')">
        <x-slot:actions>
            <flux:button icon="printer" :href="route('sales.receipt', $sale)" target="_blank">{{ __('Receipt') }}</flux:button>
            @unless ($sale->isVoided())
                @if ($balance > 0 || $writtenOff > 0)
                    <flux:modal.trigger name="payment"><flux:button variant="primary" icon="banknotes">{{ __('Record payment') }}</flux:button></flux:modal.trigger>
                @endif
                @if ($returnable->isNotEmpty())
                    <flux:modal.trigger name="return"><flux:button icon="arrow-uturn-left">{{ __('Return items') }}</flux:button></flux:modal.trigger>
                @endif
                @if ($balance > 0)
                    @can('write-off')
                        <flux:modal.trigger name="write-off"><flux:button icon="hand-raised">{{ __('Write off') }}</flux:button></flux:modal.trigger>
                    @endcan
                @endif
                @if (! $hasActivity)
                    @can('void-transactions')
                        <flux:modal.trigger name="void"><flux:button variant="danger" icon="no-symbol">{{ __('Void') }}</flux:button></flux:modal.trigger>
                    @endcan
                @endif
            @endunless
        </x-slot:actions>
    </x-page-header>

    @if ($sale->isVoided())
        <flux:callout icon="no-symbol" color="zinc" class="mb-6"
            :heading="__('Voided by :name on :date', ['name' => $sale->voidedBy?->name, 'date' => $sale->voided_at?->translatedFormat('j M Y H:i')])"
            :text="$sale->void_reason" />
    @endif

    <div class="grid gap-8 lg:grid-cols-3">
        <div class="min-w-0 space-y-8 lg:col-span-2">
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>{{ __('Product') }}</flux:table.column>
                    <flux:table.column align="end">{{ __('Quantity') }}</flux:table.column>
                    <flux:table.column align="end">{{ __('Price') }}</flux:table.column>
                    <flux:table.column align="end">{{ __('Discount') }}</flux:table.column>
                    <flux:table.column align="end">{{ __('Line total') }}</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($sale->items as $item)
                        @php $returned = $item->returnItems->sum('quantity'); @endphp
                        <flux:table.row :key="$item->id">
                            <flux:table.cell class="whitespace-normal">
                                {{ $item->product->name }}
                                @if ($returned > 0)
                                    <flux:badge size="sm" color="amber" class="ms-1">{{ __(':count returned', ['count' => $returned]) }}</flux:badge>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums">{{ $item->quantity }} {{ $item->product->unit }}</flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums">@money($item->unit_price)</flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums">{{ $item->discount > 0 ? Money::format($item->discount) : '—' }}</flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums">@money($item->line_total)</flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>

            @if ($sale->payments->isNotEmpty())
                <section>
                    <flux:heading size="lg" class="mb-2">{{ __('Payments') }}</flux:heading>
                    <flux:table>
                        <flux:table.columns>
                            <flux:table.column>{{ __('Date') }}</flux:table.column>
                            <flux:table.column>{{ __('Type') }}</flux:table.column>
                            <flux:table.column>{{ __('Notes') }}</flux:table.column>
                            <flux:table.column>{{ __('By') }}</flux:table.column>
                            <flux:table.column align="end">{{ __('Amount') }}</flux:table.column>
                        </flux:table.columns>
                        <flux:table.rows>
                            @foreach ($sale->payments->concat($sale->recoveries)->sortBy('id') as $payment)
                                <flux:table.row :key="'pay-'.$payment->id">
                                    <flux:table.cell>{{ $payment->occurred_on->translatedFormat('j M Y') }}</flux:table.cell>
                                    <flux:table.cell>{{ $payment->type->label() }}</flux:table.cell>
                                    <flux:table.cell class="whitespace-normal">{{ $payment->notes }}</flux:table.cell>
                                    <flux:table.cell>{{ $payment->user->name }}</flux:table.cell>
                                    <flux:table.cell align="end" class="tabular-nums">@money($payment->amount)</flux:table.cell>
                                </flux:table.row>
                            @endforeach
                        </flux:table.rows>
                    </flux:table>
                </section>
            @endif

            @if ($sale->returns->isNotEmpty())
                <section>
                    <flux:heading size="lg" class="mb-2">{{ __('Returns') }}</flux:heading>
                    <flux:table>
                        <flux:table.columns>
                            <flux:table.column>{{ __('Date') }}</flux:table.column>
                            <flux:table.column>{{ __('Items') }}</flux:table.column>
                            <flux:table.column align="end">{{ __('Off the debt') }}</flux:table.column>
                            <flux:table.column align="end">{{ __('Paid back') }}</flux:table.column>
                        </flux:table.columns>
                        <flux:table.rows>
                            @foreach ($sale->returns as $return)
                                <flux:table.row :key="'ret-'.$return->id">
                                    <flux:table.cell>{{ $return->occurred_on->translatedFormat('j M Y') }}</flux:table.cell>
                                    <flux:table.cell class="whitespace-normal">
                                        {{ $return->items->map(fn ($item) => $item->quantity.' × '.$item->product->name)->implode(', ') }}
                                    </flux:table.cell>
                                    {{-- Off the debt: what was still owed, plus any written-off debt the goods took back. --}}
                                    <flux:table.cell align="end" class="tabular-nums">@money($return->offset_amount + $return->write_off_reversed)</flux:table.cell>
                                    <flux:table.cell align="end" class="tabular-nums">@money($return->refund_amount)</flux:table.cell>
                                </flux:table.row>
                            @endforeach
                        </flux:table.rows>
                    </flux:table>
                </section>
            @endif
        </div>

        <flux:card class="h-fit min-w-0 space-y-3">
            <div class="flex justify-between gap-4"><flux:text>{{ __('Customer') }}</flux:text><span class="text-end">{{ $sale->customer->name ?? __('Walk-in buyer') }}</span></div>
            <div class="flex justify-between gap-4"><flux:text>{{ __('Payment') }}</flux:text><span>{{ $sale->payment_type->label() }} · {{ $sale->price_tier->label() }}</span></div>
            @if ($sale->due_on)
                <div class="flex justify-between gap-4"><flux:text>{{ __('Due date') }}</flux:text><x-due-badge :date="$balance > 0 ? $sale->due_on : null" /></div>
            @endif
            <div class="flex justify-between gap-4"><flux:text>{{ __('Cashier') }}</flux:text><span>{{ $sale->user->name }}</span></div>
            <div class="flex justify-between gap-4"><flux:text>{{ __('Status') }}</flux:text><x-sale-status :record="$sale" /></div>
            @if ($sale->notes)
                <flux:text class="whitespace-pre-line">{{ $sale->notes }}</flux:text>
            @endif

            <flux:separator />

            @if ($sale->discount_total > 0)
                <div class="flex justify-between"><flux:text>{{ __('Subtotal') }}</flux:text><span class="tabular-nums">@money($sale->subtotal)</span></div>
                <div class="flex justify-between"><flux:text>{{ __('Discount') }}</flux:text><span class="tabular-nums">−@money($sale->discount_total)</span></div>
            @endif
            <div class="flex items-baseline justify-between"><flux:heading>{{ __('Total') }}</flux:heading><flux:heading size="lg" class="tabular-nums">@money($sale->total)</flux:heading></div>
            @if ($sale->isCredit() && ! $sale->isVoided())
                <div class="flex justify-between"><flux:text>{{ __('Paid or settled') }}</flux:text><span class="tabular-nums">@money((int) $sale->payments_sum_amount)</span></div>
                @if ($writtenOff > 0)
                    <div class="flex justify-between"><flux:text>{{ __('Of which written off') }}</flux:text><span class="tabular-nums">@money($writtenOff)</span></div>
                @endif
                <div class="flex items-baseline justify-between"><flux:heading>{{ __('Still owed') }}</flux:heading><flux:heading size="lg" class="tabular-nums">@money($balance)</flux:heading></div>
            @endif
        </flux:card>
    </div>

    <flux:modal name="payment" class="w-full max-w-md">
        <form wire:submit="recordPayment" class="space-y-5">
            <flux:heading size="lg">{{ __('Record payment') }}</flux:heading>
            @if ($balance > 0)
                <flux:text>{{ __('Still owed: :amount', ['amount' => Money::format($balance)]) }}</flux:text>
            @else
                <flux:text>{{ __('This debt was written off. If the customer pays after all, up to :amount, the payment takes back that much of the write-off.', ['amount' => Money::format($writtenOff)]) }}</flux:text>
            @endif
            <flux:input inputmode="numeric" wire:model="amount" :label="__('Amount')" required autofocus />
            <flux:input type="date" wire:model="paidOn" :label="__('Date')" :min="$minDate" :max="now()->toDateString()" />
            <flux:error name="occurred_on" />
            <flux:textarea wire:model="paymentNotes" :label="__('Notes')" rows="2" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Save payment') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="return" class="w-full max-w-lg">
        <form wire:submit="recordReturn" class="space-y-5">
            <flux:heading size="lg">{{ __('Return items') }}</flux:heading>
            <flux:text>{{ __('Goods go back into stock. The value first comes off what the customer still owes; the rest is paid back in cash.') }}</flux:text>
            <flux:error name="items" />
            @foreach ($returnable as $item)
                @php $left = $item->quantity - $item->returnItems->sum('quantity'); @endphp
                <div class="flex items-center justify-between gap-4" wire:key="return-{{ $item->id }}">
                    <div class="text-sm">
                        <div class="font-medium">{{ $item->product->name }}</div>
                        <div class="text-zinc-500">{{ __('Up to :count', ['count' => $left]) }}</div>
                        <flux:error :name="'returnQuantities.'.$item->id" />
                    </div>
                    <flux:input type="number" min="0" :max="$left" step="1" wire:model="returnQuantities.{{ $item->id }}" class="w-24" size="sm" placeholder="0" :aria-label="__('Quantity')" />
                </div>
            @endforeach
            <flux:input type="date" wire:model="returnedOn" :label="__('Date')" :min="$minDate" :max="now()->toDateString()" />
            <flux:error name="occurred_on" />
            <flux:textarea wire:model="returnNotes" :label="__('Notes')" rows="2" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Save return') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    @can('write-off')
    <flux:modal name="write-off" class="w-full max-w-md">
        <form wire:submit="writeOff" class="space-y-5">
            <flux:heading size="lg">{{ __('Write off this debt') }}</flux:heading>
            <flux:text>{{ __('The customer will no longer owe :amount. This is recorded with your name and the reason.', ['amount' => Money::format($balance)]) }}</flux:text>
            <flux:input wire:model="writeOffReason" :label="__('Reason')" required />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="danger">{{ __('Write off') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    @endcan

    @can('void-transactions')
    <flux:modal name="void" class="w-full max-w-md">
        <form wire:submit="void" class="space-y-5">
            <flux:heading size="lg">{{ __('Void this sale') }}</flux:heading>
            <flux:text>{{ __('Use this only for a sale entered by mistake. Its goods go back into stock, and the sale stays on record as void.') }}</flux:text>
            <flux:input wire:model="voidReason" :label="__('Reason')" required />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="danger">{{ __('Void sale') }}</flux:button>
            </div>
        </form>
    </flux:modal>
    @endcan
</div>
