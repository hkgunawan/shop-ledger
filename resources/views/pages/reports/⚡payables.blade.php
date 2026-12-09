<?php

use App\Reports\OpenBalances;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Supplier debts')] class extends Component {
    #[Computed]
    /**
     * @return list<array<string, mixed>>
     */
    public function groups(): array
    {
        return app(OpenBalances::class)->payables();
    }
}; ?>

<div class="max-w-4xl">
    <x-page-header :title="__('Supplier debts')" :subtitle="__('What the shop still owes its suppliers.')">
        <x-slot:actions>
            <div class="text-end">
                <flux:subheading>{{ __('Total') }}</flux:subheading>
                <flux:heading size="xl" class="tabular-nums">@money(array_sum(array_column($this->groups, 'total')))</flux:heading>
            </div>
        </x-slot:actions>
    </x-page-header>

    @forelse ($this->groups as $group)
        <section class="mb-8" wire:key="group-{{ $group['supplier']->id }}">
            <div class="mb-2 flex items-baseline justify-between gap-4">
                <div>
                    <flux:heading size="lg">{{ $group['supplier']->name }}</flux:heading>
                    @if ($group['supplier']->phone)<flux:text class="text-sm">{{ $group['supplier']->phone }}</flux:text>@endif
                </div>
                <div class="text-end">
                    <flux:heading class="tabular-nums">@money($group['total'])</flux:heading>
                    @if ($group['overdue'] > 0)
                        <flux:badge color="red" size="sm">{{ __(':amount late', ['amount' => \App\Support\Money::format($group['overdue'])]) }}</flux:badge>
                    @endif
                </div>
            </div>
            <flux:table>
                <flux:table.columns>
                    <flux:table.column class="w-28">{{ __('No.') }}</flux:table.column>
                    <flux:table.column class="w-36">{{ __('Date') }}</flux:table.column>
                    <flux:table.column class="w-48">{{ __('Due') }}</flux:table.column>
                    <flux:table.column align="end" class="w-44">{{ __('Total') }}</flux:table.column>
                    <flux:table.column align="end">{{ __('Still owed') }}</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($group['purchases'] as $record)
                        <flux:table.row :key="$record->id">
                            <flux:table.cell><flux:link :href="route('purchases.show', $record)" wire:navigate>{{ $record->number() }}</flux:link></flux:table.cell>
                            <flux:table.cell>{{ $record->occurred_on->translatedFormat('j M Y') }}</flux:table.cell>
                            <flux:table.cell><x-due-badge :date="$record->due_on" /></flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums">@money($record->total)</flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums font-medium">@money($record->balance())</flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        </section>
    @empty
        <flux:callout icon="check-circle" color="green" :heading="__('The shop owes no supplier anything.')" />
    @endforelse
</div>
