<?php

use App\Actions\Catalog\SetArchived;
use App\Actions\Stock\CountStock;
use App\Models\Category;
use App\Models\Product;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Products')] class extends Component {
    use WithPagination;

    #[Url]
    public string $search = '';

    #[Url]
    public string $category = '';

    #[Url]
    public bool $archived = false;

    #[Locked]
    public ?int $countingId = null;

    public string $countedQuantity = '';

    public string $countedOn = '';

    public string $countNotes = '';

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'category', 'archived'], true)) {
            $this->resetPage();
        }
    }

    /**
     * @return Collection<int, Category>
     */
    #[Computed]
    public function categories(): Collection
    {
        return Category::query()->orderBy('name')->get();
    }

    /**
     * @return LengthAwarePaginator<int, Product>
     */
    #[Computed]
    public function products(): LengthAwarePaginator
    {
        $search = trim($this->search);

        return Product::query()
            ->with('category')
            ->when($this->archived, fn ($query) => $query->whereNotNull('archived_at'), fn ($query) => $query->whereNull('archived_at'))
            ->when($this->category !== '', fn ($query) => $query->where('category_id', (int) $this->category))
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query->where('name', 'like', '%'.$search.'%')->orWhere('sku', $search)))
            ->orderBy('name')
            ->paginate(25);
    }

    #[Computed]
    public function counting(): ?Product
    {
        return $this->countingId === null ? null : Product::query()->find($this->countingId);
    }

    public function toggleArchived(int $productId, SetArchived $action): void
    {
        $product = Product::query()->findOrFail($productId);
        $action->handle(auth()->user(), $product, $product->archived_at === null);

        Flux::toast(text: $product->archived_at === null ? __(':name is back on sale.', ['name' => $product->name]) : __(':name is archived.', ['name' => $product->name]));
    }

    public function startCount(int $productId): void
    {
        $this->resetErrorBag();
        $product = Product::query()->findOrFail($productId);

        $this->countingId = $product->id;
        $this->countedQuantity = (string) $product->stock;
        $this->countedOn = now()->toDateString();
        $this->countNotes = '';

        Flux::modal('count')->show();
    }

    public function saveCount(CountStock $action): void
    {
        $this->resetErrorBag();
        $product = Product::query()->findOrFail($this->countingId);

        $movement = $action->handle(auth()->user(), $product, [
            'counted_quantity' => $this->countedQuantity,
            'occurred_on' => $this->countedOn,
            'notes' => $this->countNotes,
        ]);

        Flux::modal('count')->close();
        Flux::toast(variant: 'success', text: $movement === null
            ? __('The count matches the stock. Nothing to change.')
            : __('Stock of :name is now :count.', ['name' => $product->name, 'count' => $product->refresh()->stock]));
    }
}; ?>

<div>
    <x-page-header :title="__('Products')">
        <x-slot:actions>
            <flux:button variant="primary" icon="plus" :href="route('products.create')" wire:navigate>{{ __('New product') }}</flux:button>
        </x-slot:actions>
    </x-page-header>

    <div class="mb-4 flex flex-wrap items-end gap-3">
        <flux:input wire:model.live.debounce.300ms="search" :label="__('Name or code')" icon="magnifying-glass" class="max-w-64" />
        <flux:select wire:model.live="category" :label="__('Category')" class="max-w-52">
            <flux:select.option value="">{{ __('All categories') }}</flux:select.option>
            @foreach ($this->categories as $category)
                <flux:select.option :value="$category->id">{{ $category->name }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:switch wire:model.live="archived" :label="__('Show archived')" class="mb-2" />
    </div>

    <flux:table :paginate="$this->products">
        <flux:table.columns>
            <flux:table.column>{{ __('Product') }}</flux:table.column>
            <flux:table.column>{{ __('Category') }}</flux:table.column>
            <flux:table.column align="end">{{ __('In stock') }}</flux:table.column>
            <flux:table.column align="end">{{ __('Retail') }}</flux:table.column>
            <flux:table.column align="end">{{ __('Trader') }}</flux:table.column>
            <flux:table.column align="end">{{ __('Credit') }}</flux:table.column>
            @can('view-reports')
                <flux:table.column align="end">{{ __('Average cost') }}</flux:table.column>
            @endcan
            <flux:table.column></flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($this->products as $product)
                <flux:table.row :key="$product->id">
                    <flux:table.cell class="whitespace-normal">
                        <div class="flex items-center gap-3">
                            @if ($product->image_path)
                                <img src="{{ Storage::disk('public')->url($product->image_path) }}" alt="" class="size-10 rounded object-cover">
                            @else
                                <div class="flex size-10 items-center justify-center rounded bg-zinc-100 dark:bg-zinc-800"><flux:icon.cube class="size-5 text-zinc-400" /></div>
                            @endif
                            <div>
                                <div class="font-medium">{{ $product->name }}</div>
                                @if ($product->sku)<div class="text-xs text-zinc-500">{{ $product->sku }}</div>@endif
                            </div>
                        </div>
                    </flux:table.cell>
                    <flux:table.cell>{{ $product->category->name }}</flux:table.cell>
                    <flux:table.cell align="end" class="tabular-nums">
                        @if ($product->isBelowMinimum())
                            <flux:badge color="red" size="sm">{{ $product->stock }} {{ $product->unit }}</flux:badge>
                        @else
                            {{ $product->stock }} {{ $product->unit }}
                        @endif
                    </flux:table.cell>
                    <flux:table.cell align="end" class="tabular-nums">@money($product->retail_price)</flux:table.cell>
                    <flux:table.cell align="end" class="tabular-nums">@money($product->trader_price)</flux:table.cell>
                    <flux:table.cell align="end" class="tabular-nums">@money($product->credit_price)</flux:table.cell>
                    @can('view-reports')
                        <flux:table.cell align="end" class="tabular-nums">@money(\App\Support\Decimal::toRupiah($product->average_cost))</flux:table.cell>
                    @endcan
                    <flux:table.cell align="end">
                        <flux:dropdown position="bottom" align="end">
                            <flux:button variant="ghost" size="sm" icon="ellipsis-horizontal" :aria-label="__('More')" />
                            <flux:menu>
                                <flux:menu.item icon="pencil-square" :href="route('products.edit', $product)" wire:navigate>{{ __('Edit') }}</flux:menu.item>
                                @can('adjust-stock')
                                    <flux:menu.item icon="clipboard-document-check" wire:click="startCount({{ $product->id }})">{{ __('Count stock') }}</flux:menu.item>
                                @endcan
                                @can('view-reports')
                                    <flux:menu.item icon="queue-list" :href="route('reports.stock-card', $product)" wire:navigate>{{ __('Stock card') }}</flux:menu.item>
                                @endcan
                                <flux:menu.item icon="{{ $product->archived_at ? 'arrow-uturn-left' : 'archive-box' }}" wire:click="toggleArchived({{ $product->id }})">
                                    {{ $product->archived_at ? __('Put back on sale') : __('Archive') }}
                                </flux:menu.item>
                            </flux:menu>
                        </flux:dropdown>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="8" class="text-center text-zinc-500">{{ __('No products found.') }}</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    @can('adjust-stock')
        <flux:modal name="count" class="w-full max-w-md">
            <form wire:submit="saveCount" class="space-y-5">
                <flux:heading size="lg">{{ __('Count stock') }}</flux:heading>
                @if ($this->counting)
                    <flux:text>{{ __(':name — the system says :count :unit.', ['name' => $this->counting->name, 'count' => $this->counting->stock, 'unit' => $this->counting->unit]) }}</flux:text>
                @endif
                <flux:input type="number" min="0" step="1" wire:model="countedQuantity" :label="__('Counted on the shelf')" required />
                <flux:error name="counted_quantity" />
                <flux:input type="date" wire:model="countedOn" :label="__('Date')" :max="now()->toDateString()" />
                <flux:error name="occurred_on" />
                <flux:input wire:model="countNotes" :label="__('Reason for any difference')" :placeholder="__('e.g. one bag torn, monthly count')" required />
                <flux:error name="notes" />
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary">{{ __('Save count') }}</flux:button>
                </div>
            </form>
        </flux:modal>
    @endcan
</div>
