<?php

use App\Reports\ExpiryReport;
use App\Support\ShopDefaults;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Expiry dates')] class extends Component {
    /** Only stock that expires within the warning days (or already has). */
    #[Url]
    public bool $soon = false;

    #[Computed]
    public function warningDays(): int
    {
        return ShopDefaults::current()->expiryWarningDays;
    }

    /**
     * @return Collection<int, array{product: \App\Models\Product, quantity: int, expires_on: \Carbon\CarbonImmutable, days_left: int}>
     */
    #[Computed]
    public function batches(): Collection
    {
        $report = app(ExpiryReport::class);

        return $this->soon ? $report->expiringWithin($this->warningDays) : $report->onShelf();
    }
}; ?>

<div>
    <x-page-header :title="__('Expiry dates')" :subtitle="__('Stock on the shelf by expiry date, from the dates entered on deliveries. An estimate: it assumes the oldest stock is sold first.')" />

    <div class="mb-6">
        <flux:switch wire:model.live="soon" :label="__('Only what expires within :days days', ['days' => $this->warningDays])" align="left" />
    </div>

    <flux:table>
        <flux:table.columns>
            <flux:table.column>{{ __('Product') }}</flux:table.column>
            <flux:table.column align="end">{{ __('Quantity') }}</flux:table.column>
            <flux:table.column>{{ __('Expiry date') }}</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($this->batches as $batch)
                <flux:table.row :key="$batch['product']->id.'-'.$batch['expires_on']->toDateString()">
                    <flux:table.cell class="whitespace-normal">
                        @can('view-reports')
                            <flux:link :href="route('reports.stock-card', $batch['product'])" wire:navigate>{{ $batch['product']->name }}</flux:link>
                        @else
                            {{ $batch['product']->name }}
                        @endcan
                    </flux:table.cell>
                    <flux:table.cell align="end" class="tabular-nums">{{ $batch['quantity'] }} {{ $batch['product']->unit }}</flux:table.cell>
                    <flux:table.cell>{{ $batch['expires_on']->translatedFormat('j M Y') }}</flux:table.cell>
                    <flux:table.cell><x-expiry-badge :days-left="$batch['days_left']" /></flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="4" class="text-center text-zinc-500">{{ __('No stock with an expiry date. Enter the date on each delivery of seed or farm chemicals.') }}</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</div>
