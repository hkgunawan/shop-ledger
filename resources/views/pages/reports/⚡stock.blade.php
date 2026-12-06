<?php

use App\Models\Category;
use App\Reports\StockReport;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Stock')] class extends Component {
    #[Url]
    public string $category = '';

    /**
     * @return Collection<int, Category>
     */
    #[Computed]
    public function categories(): Collection
    {
        return Category::query()->orderBy('name')->get();
    }

    /**
     * @return array<string, mixed>
     */
    #[Computed]
    public function report(): array
    {
        return app(StockReport::class)->handle($this->category === '' ? null : (int) $this->category);
    }
}; ?>

@php $r = $this->report; @endphp

<div>
    <x-page-header :title="__('Stock')" :subtitle="__('What is on the shelf now, and what it is worth at average cost.')">
        <x-slot:actions>
            <div class="text-end">
                <flux:subheading>{{ __('Stock value') }}</flux:subheading>
                <flux:heading size="xl" class="tabular-nums">@money($r['value'])</flux:heading>
            </div>
        </x-slot:actions>
    </x-page-header>

    <div class="mb-4 flex flex-wrap items-end gap-3">
        <flux:select wire:model.live="category" :label="__('Category')" class="max-w-52">
            <flux:select.option value="">{{ __('All categories') }}</flux:select.option>
            @foreach ($this->categories as $option)
                <flux:select.option :value="$option->id">{{ $option->name }}</flux:select.option>
            @endforeach
        </flux:select>
        @if ($r['below_minimum'] > 0)
            <flux:badge color="red" class="mb-2">{{ trans_choice(':count product under its minimum|:count products under their minimum', $r['below_minimum']) }}</flux:badge>
        @endif
    </div>

    <flux:table>
        <flux:table.columns>
            <flux:table.column>{{ __('Product') }}</flux:table.column>
            <flux:table.column>{{ __('Category') }}</flux:table.column>
            <flux:table.column align="end">{{ __('In stock') }}</flux:table.column>
            <flux:table.column align="end">{{ __('Average cost') }}</flux:table.column>
            <flux:table.column align="end">{{ __('Value') }}</flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($r['products'] as $product)
                <flux:table.row :key="$product->id">
                    <flux:table.cell class="whitespace-normal"><flux:link :href="route('reports.stock-card', $product)" wire:navigate>{{ $product->name }}</flux:link></flux:table.cell>
                    <flux:table.cell>{{ $product->category->name }}</flux:table.cell>
                    <flux:table.cell align="end" class="tabular-nums">
                        @if ($product->isBelowMinimum())
                            <flux:badge color="red" size="sm">{{ $product->stock }} {{ $product->unit }}</flux:badge>
                        @else
                            {{ $product->stock }} {{ $product->unit }}
                        @endif
                    </flux:table.cell>
                    <flux:table.cell align="end" class="tabular-nums">@money(\App\Support\Decimal::toRupiah($product->average_cost))</flux:table.cell>
                    <flux:table.cell align="end" class="tabular-nums">@money(\App\Support\Decimal::toRupiah(\App\Support\Decimal::mul($product->average_cost, $product->stock)))</flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row><flux:table.cell colspan="5" class="text-center text-zinc-500">{{ __('No products found.') }}</flux:table.cell></flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</div>
