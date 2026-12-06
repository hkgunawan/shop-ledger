<?php

use App\Models\Product;
use App\Reports\DateRange;
use App\Reports\StockReport;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Stock card')] class extends Component {
    public Product $product;

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    public function mount(Product $product): void
    {
        $this->product = $product;
    }

    #[Computed]
    public function range(): DateRange
    {
        return DateRange::fromInput($this->from, $this->to);
    }

    /**
     * @return array<string, mixed>
     */
    #[Computed]
    public function card(): array
    {
        return app(StockReport::class)->card($this->product, $this->range);
    }
}; ?>

@php $card = $this->card; @endphp

<div>
    <x-page-header :title="__('Stock card: :name', ['name' => $product->name])" :subtitle="__('Now in stock: :count :unit', ['count' => $product->stock, 'unit' => $product->unit])" />

    <x-date-range class="mb-6" />

    <flux:table>
        <flux:table.columns>
            <flux:table.column>{{ __('Date') }}</flux:table.column>
            <flux:table.column>{{ __('What happened') }}</flux:table.column>
            <flux:table.column align="end">{{ __('In') }}</flux:table.column>
            <flux:table.column align="end">{{ __('Out') }}</flux:table.column>
            <flux:table.column align="end">{{ __('Stock') }}</flux:table.column>
            <flux:table.column align="end">{{ __('Cost per unit') }}</flux:table.column>
            <flux:table.column>{{ __('By') }}</flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            <flux:table.row>
                <flux:table.cell>{{ $this->range->from->translatedFormat('j M Y') }}</flux:table.cell>
                <flux:table.cell class="font-medium">{{ __('Opening stock') }}</flux:table.cell>
                <flux:table.cell></flux:table.cell>
                <flux:table.cell></flux:table.cell>
                <flux:table.cell align="end" class="tabular-nums font-medium">{{ $card['opening'] }}</flux:table.cell>
                <flux:table.cell></flux:table.cell>
                <flux:table.cell></flux:table.cell>
            </flux:table.row>
            @foreach ($card['lines'] as $line)
                @php
                    $movement = $line['movement'];
                    $url = match ($movement->reference_type) {
                        'sale' => route('sales.show', $movement->reference_id),
                        'purchase' => auth()->user()->can('buy') ? route('purchases.show', $movement->reference_id) : null,
                        'sale_return' => $movement->reference ? route('sales.show', $movement->reference->sale_id) : null,
                        'purchase_return' => $movement->reference && auth()->user()->can('buy') ? route('purchases.show', $movement->reference->purchase_id) : null,
                        default => null,
                    };
                @endphp
                <flux:table.row :key="$movement->id">
                    <flux:table.cell>{{ $movement->occurred_on->translatedFormat('j M Y') }}</flux:table.cell>
                    <flux:table.cell class="whitespace-normal">
                        @if ($url)
                            <flux:link :href="$url" wire:navigate>{{ $movement->type->label() }}</flux:link>
                        @else
                            {{ $movement->type->label() }}
                        @endif
                        @if ($movement->notes)<div class="text-xs text-zinc-500">{{ $movement->notes }}</div>@endif
                    </flux:table.cell>
                    <flux:table.cell align="end" class="tabular-nums">{{ $movement->quantity > 0 ? $movement->quantity : '' }}</flux:table.cell>
                    <flux:table.cell align="end" class="tabular-nums">{{ $movement->quantity < 0 ? -$movement->quantity : '' }}</flux:table.cell>
                    <flux:table.cell align="end" class="tabular-nums font-medium">{{ $line['stock'] }}</flux:table.cell>
                    <flux:table.cell align="end" class="tabular-nums">@money(\App\Support\Decimal::toRupiah($movement->unit_cost))</flux:table.cell>
                    <flux:table.cell>{{ $movement->user->name }}</flux:table.cell>
                </flux:table.row>
            @endforeach
            <flux:table.row>
                <flux:table.cell>{{ $this->range->to->translatedFormat('j M Y') }}</flux:table.cell>
                <flux:table.cell class="font-medium">{{ __('Closing stock') }}</flux:table.cell>
                <flux:table.cell></flux:table.cell>
                <flux:table.cell></flux:table.cell>
                <flux:table.cell align="end" class="tabular-nums font-medium">{{ $card['closing'] }}</flux:table.cell>
                <flux:table.cell></flux:table.cell>
                <flux:table.cell></flux:table.cell>
            </flux:table.row>
        </flux:table.rows>
    </flux:table>
</div>
