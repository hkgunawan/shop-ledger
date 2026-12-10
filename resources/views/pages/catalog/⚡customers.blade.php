<?php

use App\Actions\Catalog\SaveContact;
use App\Actions\Catalog\SetArchived;
use App\Models\Customer;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Customers')] class extends Component {
    use WithPagination;

    #[Url]
    public string $search = '';

    #[Url]
    public bool $archived = false;

    #[Locked]
    public ?int $editingId = null;

    public string $name = '';

    public string $phone = '';

    public string $address = '';

    public string $notes = '';

    public bool $isTrader = false;

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'archived'], true)) {
            $this->resetPage();
        }
    }

    /**
     * @return LengthAwarePaginator<int, Customer>
     */
    #[Computed]
    public function records(): LengthAwarePaginator
    {
        $search = trim($this->search);

        return Customer::query()
            ->when($this->archived, fn ($query) => $query->whereNotNull('archived_at'), fn ($query) => $query->whereNull('archived_at'))
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query->where('name', 'like', '%'.$search.'%')->orWhere('phone', 'like', '%'.$search.'%')))
            ->orderBy('name')
            ->paginate(25);
    }

    public function edit(?int $id = null): void
    {
        $this->resetErrorBag();
        $record = $id === null ? null : Customer::query()->findOrFail($id);

        $this->editingId = $record?->id;
        $this->name = $record->name ?? '';
        $this->phone = (string) $record?->phone;
        $this->address = (string) $record?->address;
        $this->notes = (string) $record?->notes;
        $this->isTrader = (bool) $record?->is_trader;

        Flux::modal('contact')->show();
    }

    public function save(SaveContact $action): void
    {
        $this->resetErrorBag();
        $record = $this->editingId === null ? new Customer : Customer::query()->findOrFail($this->editingId);

        $action->handle(auth()->user(), $record, [
            'name' => $this->name,
            'phone' => $this->phone,
            'address' => $this->address,
            'notes' => $this->notes,
            'is_trader' => $this->isTrader,
        ]);

        unset($this->records);
        Flux::modal('contact')->close();
        Flux::toast(variant: 'success', text: __('Customer saved.'));
    }

    public function toggleArchived(int $id, SetArchived $action): void
    {
        $record = Customer::query()->findOrFail($id);
        $action->handle(auth()->user(), $record, $record->archived_at === null);

        unset($this->records);
    }
}; ?>

<div>
    <x-page-header :title="__('Customers')">
        <x-slot:actions>
            <flux:button variant="primary" icon="plus" wire:click="edit">{{ __('New customer') }}</flux:button>
        </x-slot:actions>
    </x-page-header>

    <div class="mb-4 flex flex-wrap items-end gap-3">
        <flux:input wire:model.live.debounce.300ms="search" :label="__('Name or phone')" icon="magnifying-glass" class="max-w-64" />
        <flux:switch wire:model.live="archived" :label="__('Show archived')" class="mb-2" />
    </div>

    <flux:table :paginate="$this->records">
        <flux:table.columns>
            <flux:table.column>{{ __('Name') }}</flux:table.column>
            <flux:table.column>{{ __('Phone') }}</flux:table.column>
            <flux:table.column>{{ __('Address') }}</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($this->records as $record)
                <flux:table.row :key="$record->id">
                    <flux:table.cell class="font-medium whitespace-normal">
                        {{ $record->name }}
                        @if ($record->is_trader)<flux:badge size="sm" color="blue" class="ms-1">{{ __('Trader') }}</flux:badge>@endif
                    </flux:table.cell>
                    <flux:table.cell>{{ $record->phone ?? '—' }}</flux:table.cell>
                    <flux:table.cell class="whitespace-normal">{{ $record->address ?? '—' }}</flux:table.cell>
                    <flux:table.cell align="end">
                        <flux:button variant="ghost" size="sm" icon="pencil-square" wire:click="edit({{ $record->id }})" :aria-label="__('Edit')" />
                        <flux:button variant="ghost" size="sm" :icon="$record->archived_at ? 'arrow-uturn-left' : 'archive-box'" wire:click="toggleArchived({{ $record->id }})" :aria-label="$record->archived_at ? __('Restore') : __('Archive')" />
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="4" class="text-center text-zinc-500">{{ __('No customers found.') }}</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    <flux:modal name="contact" class="w-full max-w-md">
        <form wire:submit="save" class="space-y-5">
            <flux:heading size="lg">{{ $editingId ? __('Edit customer') : __('New customer') }}</flux:heading>
            <flux:input wire:model="name" :label="__('Name')" required autofocus />
            <flux:input wire:model="phone" :label="__('Phone')" type="tel" />
            <flux:textarea wire:model="address" :label="__('Address')" rows="2" />
            <flux:textarea wire:model="notes" :label="__('Notes')" rows="2" />
            <flux:checkbox wire:model="isTrader" :label="__('Trader')" :description="__('Resells what they buy, such as a small kiosk: pays the trader price for cash. Leave it off for farmers.')" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
