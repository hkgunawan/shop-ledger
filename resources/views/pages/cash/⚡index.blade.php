<?php

use App\Actions\Cash\RecordCashEntry;
use App\Actions\Cash\VoidCashEntry;
use App\Enums\Ability;
use App\Enums\CashEntryKind;
use App\Livewire\PeriodPage;
use App\Models\CashEntry;
use App\Reports\CashBook;
use App\Support\Money;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;

/*
| A cashier sees today only: enough to check the drawer at closing time.
| Earlier days (the owner's withdrawals, wages, what suppliers were paid)
| are for the owner, whatever dates the address bar asks for.
*/
new #[Title('Cash book')] class extends PeriodPage {
    public string $kind = 'expense';

    public string $amount = '';

    public string $occurredOn = '';

    public string $description = '';

    #[Locked]
    public ?int $voidingId = null;

    public string $voidReason = '';

    public function mount(): void
    {
        $this->occurredOn = now()->toDateString();
    }

    /**
     * @return array{opening: int, lines: \Illuminate\Support\Collection<int, \App\Reports\CashBookLine>, total_in: int, total_out: int, closing: int}
     */
    #[Computed]
    public function book(): array
    {
        return app(CashBook::class)->handle($this->range, linkPurchases: Gate::allows(Ability::Buy->value));
    }

    protected function todayOnly(): bool
    {
        return Gate::denies(Ability::ViewCashHistory->value);
    }

    /**
     * Hand-entered income and expenses in the period, so a mistake can be voided.
     *
     * @return Collection<int, CashEntry>
     */
    #[Computed]
    public function entries(): Collection
    {
        return CashEntry::query()->with(['user', 'voidedBy'])->whereBetween('occurred_on', $this->range->bounds())->latest('occurred_on')->latest('id')->get();
    }

    public function addEntry(RecordCashEntry $action): void
    {
        $this->resetErrorBag();

        $action->handle(auth()->user(), [
            'kind' => $this->kind,
            'amount' => Money::parse($this->amount),
            'occurred_on' => $this->occurredOn,
            'description' => $this->description,
        ]);

        $this->reset('amount', 'description');
        unset($this->book, $this->entries);
        Flux::modal('entry')->close();
        Flux::toast(variant: 'success', text: __('Saved in the cash book.'));
    }

    public function startVoid(int $entryId): void
    {
        $this->resetErrorBag();
        $this->voidingId = CashEntry::query()->findOrFail($entryId)->id;
        $this->voidReason = '';

        Flux::modal('void-entry')->show();
    }

    public function voidEntry(VoidCashEntry $action): void
    {
        $this->resetErrorBag();

        $action->handle(auth()->user(), CashEntry::query()->findOrFail($this->voidingId), ['reason' => $this->voidReason]);

        unset($this->book, $this->entries);
        Flux::modal('void-entry')->close();
        Flux::toast(text: __('The entry is void.'));
    }
}; ?>

@php $book = $this->book; @endphp

<div>
    <x-page-header :title="__('Cash book')" :subtitle="__('Only real cash: credit sales, write-offs and amounts taken off a debt are not here.')">
        <x-slot:actions>
            @can('manage-cash')
                <flux:modal.trigger name="entry"><flux:button variant="primary" icon="plus">{{ __('Add income or expense') }}</flux:button></flux:modal.trigger>
            @endcan
        </x-slot:actions>
    </x-page-header>

    @can('view-cash-history')
        <x-date-range class="mb-6" />
    @else
        <flux:text class="mb-6">{{ __('Today only, to check the drawer. Earlier days are for the owner.') }}</flux:text>
    @endcan

    <div class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <flux:card><flux:subheading>{{ __('Opening balance') }}</flux:subheading><flux:heading size="lg" class="mt-1 tabular-nums">@money($book['opening'])</flux:heading></flux:card>
        <flux:card><flux:subheading>{{ __('Money in') }}</flux:subheading><flux:heading size="lg" class="mt-1 tabular-nums text-green-700 dark:text-green-400">@money($book['total_in'])</flux:heading></flux:card>
        <flux:card><flux:subheading>{{ __('Money out') }}</flux:subheading><flux:heading size="lg" class="mt-1 tabular-nums text-red-700 dark:text-red-400">@money($book['total_out'])</flux:heading></flux:card>
        <flux:card><flux:subheading>{{ __('Closing balance') }}</flux:subheading><flux:heading size="lg" class="mt-1 tabular-nums">@money($book['closing'])</flux:heading></flux:card>
    </div>

    <flux:table>
        <flux:table.columns>
            <flux:table.column>{{ __('Date') }}</flux:table.column>
            <flux:table.column>{{ __('Description') }}</flux:table.column>
            <flux:table.column align="end">{{ __('In') }}</flux:table.column>
            <flux:table.column align="end">{{ __('Out') }}</flux:table.column>
            <flux:table.column align="end">{{ __('Balance') }}</flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($book['lines'] as $index => $line)
                <flux:table.row :key="'line-'.$index">
                    <flux:table.cell>{{ $line->date->translatedFormat('j M Y') }}</flux:table.cell>
                    <flux:table.cell class="whitespace-normal">
                        @if ($line->url)
                            <flux:link :href="$line->url" wire:navigate>{{ $line->description }}</flux:link>
                        @else
                            {{ $line->description }}
                        @endif
                    </flux:table.cell>
                    <flux:table.cell align="end" class="tabular-nums">{{ $line->in > 0 ? Money::format($line->in) : '' }}</flux:table.cell>
                    <flux:table.cell align="end" class="tabular-nums">{{ $line->out > 0 ? Money::format($line->out) : '' }}</flux:table.cell>
                    <flux:table.cell align="end" class="tabular-nums font-medium">@money($line->balance)</flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="5" class="text-center text-zinc-500">{{ __('No cash moved in this period.') }}</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    @if ($this->entries->isNotEmpty())
        <section class="mt-10">
            <flux:heading size="lg" class="mb-2">{{ __('Income and expenses entered by hand') }}</flux:heading>
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>{{ __('Date') }}</flux:table.column>
                    <flux:table.column>{{ __('Kind') }}</flux:table.column>
                    <flux:table.column>{{ __('Description') }}</flux:table.column>
                    <flux:table.column>{{ __('By') }}</flux:table.column>
                    <flux:table.column align="end">{{ __('Amount') }}</flux:table.column>
                    <flux:table.column></flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($this->entries as $entry)
                        <flux:table.row :key="'entry-'.$entry->id" @class(['opacity-60' => $entry->isVoided()])>
                            <flux:table.cell>{{ $entry->occurred_on->translatedFormat('j M Y') }}</flux:table.cell>
                            <flux:table.cell>{{ $entry->kind->label() }}</flux:table.cell>
                            <flux:table.cell class="whitespace-normal">
                                <span @class(['line-through' => $entry->isVoided()])>{{ $entry->description }}</span>
                                @if ($entry->isVoided())
                                    <div class="text-xs text-zinc-500">{{ __('Voided by :name: :reason', ['name' => $entry->voidedBy?->name, 'reason' => $entry->void_reason]) }}</div>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell>{{ $entry->user->name }}</flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums">@money($entry->amount)</flux:table.cell>
                            <flux:table.cell align="end">
                                @if (! $entry->isVoided())
                                    @can('void-transactions')
                                        <flux:button variant="ghost" size="sm" icon="no-symbol" wire:click="startVoid({{ $entry->id }})" :aria-label="__('Void')" />
                                    @endcan
                                @endif
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        </section>
    @endif

    @can('manage-cash')
        <flux:modal name="entry" class="w-full max-w-md">
            <form wire:submit="addEntry" class="space-y-5">
                <flux:heading size="lg">{{ __('Add income or expense') }}</flux:heading>
                <flux:select wire:model="kind" :label="__('Kind')">
                    @foreach (CashEntryKind::cases() as $option)
                        <flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:text class="text-xs">{{ __('Money the owner puts in or takes home is not income or an expense, so it does not change the profit.') }}</flux:text>
                <flux:input inputmode="numeric" wire:model="amount" :label="__('Amount')" prefix="Rp" required />
                <flux:error name="amount" />
                <flux:input type="date" wire:model="occurredOn" :label="__('Date')" :max="now()->toDateString()" />
                <flux:error name="occurred_on" />
                <flux:input wire:model="description" :label="__('Description')" :placeholder="__('e.g. electricity, wages, sold empty sacks')" required />
                <flux:error name="description" />
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
                </div>
            </form>
        </flux:modal>
    @endcan

    @can('void-transactions')
        <flux:modal name="void-entry" class="w-full max-w-md">
            <form wire:submit="voidEntry" class="space-y-5">
                <flux:heading size="lg">{{ __('Void this entry') }}</flux:heading>
                <flux:input wire:model="voidReason" :label="__('Reason')" required />
                <flux:error name="reason" />
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="danger">{{ __('Void') }}</flux:button>
                </div>
            </form>
        </flux:modal>
    @endcan
</div>
