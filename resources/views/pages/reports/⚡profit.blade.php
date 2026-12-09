<?php

use App\Livewire\PeriodPage;
use App\Reports\ProfitAndLoss;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;

new #[Title('Profit and loss')] class extends PeriodPage {
    /**
     * @return array<string, int>
     */
    #[Computed]
    public function report(): array
    {
        return app(ProfitAndLoss::class)->handle($this->range);
    }
}; ?>

@php $r = $this->report; @endphp

<div class="max-w-3xl">
    <x-page-header :title="__('Profit and loss')" :subtitle="__(':from to :to', ['from' => $this->range->from->translatedFormat('j M Y'), 'to' => $this->range->to->translatedFormat('j M Y')])" />

    <x-date-range class="mb-6" />

    <flux:card class="space-y-2">
        <x-report-line :label="__('Sales before discounts')" :amount="$r['gross_sales']" />
        <x-report-line :label="__('Discounts given')" :amount="-$r['discounts']" muted />
        <x-report-line :label="__('Goods returned by customers')" :amount="-$r['returns']" muted />
        <x-report-line :label="__('Net sales')" :amount="$r['net_sales']" strong />

        <flux:separator class="my-2" />

        <x-report-line :label="__('Cost of the goods sold')" :amount="-$r['cost_of_sales']" muted />
        <x-report-line :label="__('Cost of goods that came back')" :amount="$r['returned_cost']" muted />
        <x-report-line :label="__('Gross profit')" :amount="$r['gross_profit']" strong />

        <flux:separator class="my-2" />

        <x-report-line :label="__('Other income')" :amount="$r['other_income']" muted />
        <x-report-line :label="__('Expenses')" :amount="-$r['expenses']" muted />
        <x-report-line :label="__('Debts written off')" :amount="-$r['write_offs']" muted />
        @if ($r['write_offs_reversed'] > 0)
            <x-report-line :label="__('Written-off debts taken back by returns')" :amount="$r['write_offs_reversed']" muted />
        @endif
        @if ($r['write_offs_recovered'] > 0)
            <x-report-line :label="__('Written-off debts paid after all')" :amount="$r['write_offs_recovered']" muted />
        @endif
        <x-report-line :label="__('Stock counts (found or lost)')" :amount="$r['stock_adjustments']" muted />

        <flux:separator class="my-2" />

        <x-report-line :label="$r['net_profit'] >= 0 ? __('Net profit') : __('Net loss')" :amount="$r['net_profit']" strong large />
    </flux:card>

    <flux:text class="mt-4 text-sm">
        {{ __('The cost of goods sold uses the average cost saved on each sale line at the moment of sale. Money the owner put in or took home is not counted.') }}
    </flux:text>
</div>
