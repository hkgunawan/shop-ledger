<?php

use App\Actions\Catalog\DeleteCategory;
use App\Actions\Catalog\SaveCategory;
use App\Models\Category;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Categories')] class extends Component {
    #[Locked]
    public ?int $editingId = null;

    public string $name = '';

    /**
     * @return Collection<int, Category>
     */
    #[Computed]
    public function categories(): Collection
    {
        return Category::query()->withCount('products')->orderBy('name')->get();
    }

    public function edit(?int $categoryId = null): void
    {
        $this->resetErrorBag();
        $this->editingId = $categoryId;
        $this->name = $categoryId === null ? '' : Category::query()->findOrFail($categoryId)->name;

        Flux::modal('category')->show();
    }

    public function save(SaveCategory $action): void
    {
        $this->resetErrorBag();
        $category = $this->editingId === null ? null : Category::query()->findOrFail($this->editingId);

        $action->handle(auth()->user(), $category, ['name' => $this->name]);

        unset($this->categories);
        Flux::modal('category')->close();
        Flux::toast(variant: 'success', text: __('Category saved.'));
    }

    public function delete(int $categoryId, DeleteCategory $action): void
    {
        $this->resetErrorBag();
        $action->handle(auth()->user(), Category::query()->findOrFail($categoryId));

        unset($this->categories);
        Flux::toast(text: __('Category removed.'));
    }
}; ?>

<div class="max-w-2xl">
    <x-page-header :title="__('Categories')">
        <x-slot:actions>
            <flux:button variant="primary" icon="plus" wire:click="edit">{{ __('New category') }}</flux:button>
        </x-slot:actions>
    </x-page-header>

    <flux:error name="category" class="mb-4" />

    <flux:table>
        <flux:table.columns>
            <flux:table.column>{{ __('Name') }}</flux:table.column>
            <flux:table.column align="end">{{ __('Products') }}</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($this->categories as $category)
                <flux:table.row :key="$category->id">
                    <flux:table.cell class="font-medium">{{ $category->name }}</flux:table.cell>
                    <flux:table.cell align="end" class="tabular-nums">{{ $category->products_count }}</flux:table.cell>
                    <flux:table.cell align="end">
                        <flux:button variant="ghost" size="sm" icon="pencil-square" wire:click="edit({{ $category->id }})" :aria-label="__('Edit')" />
                        @if ($category->products_count === 0)
                            <flux:button variant="ghost" size="sm" icon="trash" wire:click="delete({{ $category->id }})" wire:confirm="{{ __('Remove this category?') }}" :aria-label="__('Remove')" />
                        @endif
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="3" class="text-center text-zinc-500">{{ __('No categories yet.') }}</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    <flux:modal name="category" class="w-full max-w-md">
        <form wire:submit="save" class="space-y-5">
            <flux:heading size="lg">{{ $editingId ? __('Rename category') : __('New category') }}</flux:heading>
            <flux:input wire:model="name" :label="__('Name')" required autofocus />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
