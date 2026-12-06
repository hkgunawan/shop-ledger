<?php

use App\Models\Purchase;
use App\Reports\DateRange;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Purchases')] class extends Component {
    use WithPagination;

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    #[Url]
    public string $status = '';

    #[Url]
    public string $search = '';

    public function updated(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function range(): DateRange
    {
        return DateRange::fromInput($this->from, $this->to);
    }

    /**
     * @return LengthAwarePaginator<int, Purchase>
     */
    #[Computed]
    public function purchases(): LengthAwarePaginator
    {
        $search = trim($this->search);
        $number = (int) preg_replace('/\D/', '', $search);

        return Purchase::query()
            ->with('supplier')
            ->withSum('payments', 'amount')
            ->whereBetween('occurred_on', $this->range->bounds())
            ->when($this->status === 'owed', fn ($query) => $query->open())
            ->when($this->status === 'paid', fn ($query) => $query->notVoided()->whereNotNull('paid_off_on'))
            ->when($this->status === 'void', fn ($query) => $query->whereNotNull('voided_at'))
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search, $number) {
                $query->whereHas('supplier', fn ($supplier) => $supplier->where('name', 'like', '%'.$search.'%'))
                    ->orWhere('supplier_invoice_no', $search);

                if ($number > 0) {
                    $query->orWhere('id', $number);
                }
            }))
            ->latest('occurred_on')
            ->latest('id')
            ->paginate(25);
    }
}; ?>

<div>
    <x-page-header :title="__('Purchases')">
        <x-slot:actions>
            <flux:button variant="primary" icon="plus" :href="route('purchases.create')" wire:navigate>{{ __('New purchase') }}</flux:button>
        </x-slot:actions>
    </x-page-header>

    <div class="mb-4 flex flex-wrap items-end gap-3">
        <x-date-range />
        <flux:select wire:model.live="status" :label="__('Status')" class="max-w-44">
            <flux:select.option value="">{{ __('All') }}</flux:select.option>
            <flux:select.option value="owed">{{ __('Owed') }}</flux:select.option>
            <flux:select.option value="paid">{{ __('Paid') }}</flux:select.option>
            <flux:select.option value="void">{{ __('Void') }}</flux:select.option>
        </flux:select>
        <flux:input wire:model.live.debounce.300ms="search" :label="__('Supplier, invoice or number')" icon="magnifying-glass" class="max-w-64" />
    </div>

    <flux:table :paginate="$this->purchases">
        <flux:table.columns>
            <flux:table.column>{{ __('No.') }}</flux:table.column>
            <flux:table.column>{{ __('Date') }}</flux:table.column>
            <flux:table.column>{{ __('Supplier') }}</flux:table.column>
            <flux:table.column>{{ __('Supplier invoice') }}</flux:table.column>
            <flux:table.column align="end">{{ __('Total') }}</flux:table.column>
            <flux:table.column align="end">{{ __('Still owed') }}</flux:table.column>
            <flux:table.column>{{ __('Status') }}</flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($this->purchases as $purchase)
                <flux:table.row :key="$purchase->id">
                    <flux:table.cell><flux:link :href="route('purchases.show', $purchase)" wire:navigate>{{ $purchase->number() }}</flux:link></flux:table.cell>
                    <flux:table.cell>{{ $purchase->occurred_on->translatedFormat('j M Y') }}</flux:table.cell>
                    <flux:table.cell>{{ $purchase->supplier->name }}</flux:table.cell>
                    <flux:table.cell>{{ $purchase->supplier_invoice_no ?? '—' }}</flux:table.cell>
                    <flux:table.cell align="end" class="tabular-nums {{ $purchase->isVoided() ? 'line-through text-zinc-400' : '' }}">@money($purchase->total)</flux:table.cell>
                    <flux:table.cell align="end" class="tabular-nums">{{ $purchase->balance() > 0 ? \App\Support\Money::format($purchase->balance()) : '—' }}</flux:table.cell>
                    <flux:table.cell><x-sale-status :record="$purchase" /></flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="7" class="text-center text-zinc-500">{{ __('No purchases in this period.') }}</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</div>
