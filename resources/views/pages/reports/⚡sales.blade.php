<?php

use App\Reports\DateRange;
use App\Reports\SalesSummary;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Sales report')] class extends Component {
    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    #[Computed]
    public function range(): DateRange
    {
        return DateRange::fromInput($this->from, $this->to);
    }

    /**
     * @return array<string, mixed>
     */
    #[Computed]
    public function summary(): array
    {
        return app(SalesSummary::class)->handle($this->range);
    }
}; ?>

@php $s = $this->summary; @endphp

<div>
    <x-page-header :title="__('Sales report')" :subtitle="__(':from to :to', ['from' => $this->range->from->translatedFormat('j M Y'), 'to' => $this->range->to->translatedFormat('j M Y')])" />

    <x-date-range class="mb-6" />

    <div class="mb-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <flux:card><flux:subheading>{{ __('Sales') }}</flux:subheading><flux:heading size="lg" class="mt-1 tabular-nums">@money($s['total'])</flux:heading><flux:text class="text-sm">{{ trans_choice(':count sale|:count sales', $s['count']) }}</flux:text></flux:card>
        <flux:card><flux:subheading>{{ __('Cash') }}</flux:subheading><flux:heading size="lg" class="mt-1 tabular-nums">@money($s['cash'])</flux:heading></flux:card>
        <flux:card><flux:subheading>{{ __('Credit') }}</flux:subheading><flux:heading size="lg" class="mt-1 tabular-nums">@money($s['credit'])</flux:heading></flux:card>
        <flux:card><flux:subheading>{{ __('Returned') }}</flux:subheading><flux:heading size="lg" class="mt-1 tabular-nums">@money($s['returns'])</flux:heading></flux:card>
    </div>

    <div class="grid gap-8 xl:grid-cols-2">
        <section>
            <flux:heading size="lg" class="mb-2">{{ __('Best sellers') }}</flux:heading>
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>{{ __('Product') }}</flux:table.column>
                    <flux:table.column align="end">{{ __('Sold') }}</flux:table.column>
                    <flux:table.column align="end">{{ __('Revenue') }}</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @forelse ($s['top_products'] as $index => $row)
                        <flux:table.row :key="'top-'.$index">
                            <flux:table.cell class="whitespace-normal">{{ $row['name'] }}</flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums">{{ $row['quantity'] }} {{ $row['unit'] }}</flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums">@money($row['revenue'])</flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row><flux:table.cell colspan="3" class="text-center text-zinc-500">{{ __('No sales in this period.') }}</flux:table.cell></flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </section>

        <section>
            <flux:heading size="lg" class="mb-2">{{ __('Day by day') }}</flux:heading>
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>{{ __('Date') }}</flux:table.column>
                    <flux:table.column align="end">{{ __('Sales') }}</flux:table.column>
                    <flux:table.column align="end">{{ __('Total') }}</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @forelse ($s['days'] as $day)
                        <flux:table.row :key="$day['date']">
                            <flux:table.cell><flux:link :href="route('sales.index', ['from' => $day['date'], 'to' => $day['date']])" wire:navigate>{{ \Carbon\CarbonImmutable::parse($day['date'])->translatedFormat('D, j M Y') }}</flux:link></flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums">{{ $day['count'] }}</flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums">@money($day['total'])</flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row><flux:table.cell colspan="3" class="text-center text-zinc-500">{{ __('No sales in this period.') }}</flux:table.cell></flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </section>
    </div>
</div>
