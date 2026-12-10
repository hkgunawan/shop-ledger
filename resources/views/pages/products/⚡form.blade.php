<?php

use App\Actions\Catalog\SaveProduct;
use App\Models\Category;
use App\Models\Product;
use App\Support\Demo;
use App\Support\Money;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

new #[Title('Product')] class extends Component {
    use WithFileUploads;

    public ?Product $product = null;

    public string $categoryId = '';

    public string $name = '';

    public string $sku = '';

    public string $unit = 'pcs';

    public string $description = '';

    public string $retailPrice = '';

    public string $traderPrice = '';

    public string $creditPrice = '';

    public string $minStock = '0';

    public string $openingQuantity = '';

    public string $openingUnitCost = '';

    public string $openingExpiresOn = '';

    /** @var TemporaryUploadedFile|null */
    public $photo = null;

    public function mount(?Product $product = null): void
    {
        if ($product?->exists) {
            $this->product = $product;
            $this->categoryId = (string) $product->category_id;
            $this->name = $product->name;
            $this->sku = (string) $product->sku;
            $this->unit = $product->unit;
            $this->description = (string) $product->description;
            $this->retailPrice = (string) $product->retail_price;
            $this->traderPrice = (string) $product->trader_price;
            $this->creditPrice = (string) $product->credit_price;
            $this->minStock = (string) $product->min_stock;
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

    public function save(SaveProduct $saveProduct): void
    {
        $this->resetErrorBag();
        $creating = $this->product === null;

        $input = [
            'category_id' => $this->categoryId === '' ? null : (int) $this->categoryId,
            'name' => trim($this->name),
            'sku' => trim($this->sku),
            'unit' => trim($this->unit),
            'description' => trim($this->description) === '' ? null : $this->description,
            'retail_price' => Money::parse($this->retailPrice),
            'trader_price' => Money::parse($this->traderPrice),
            'credit_price' => Money::parse($this->creditPrice),
            'min_stock' => $this->minStock === '' ? 0 : $this->minStock,
        ];

        if ($creating) {
            $input['opening_quantity'] = $this->openingQuantity === '' ? null : $this->openingQuantity;
            $input['opening_unit_cost'] = Money::parse($this->openingUnitCost);
            $input['opening_expires_on'] = $this->openingExpiresOn === '' ? null : $this->openingExpiresOn;
        }

        // Every visitor shares the demo, so it never keeps an uploaded photo.
        $photo = Demo::enabled() ? null : $this->photo;

        $product = $saveProduct->handle(auth()->user(), $this->product, $input, $photo);

        Flux::toast(variant: 'success', text: $creating ? __(':name added.', ['name' => $product->name]) : __(':name saved.', ['name' => $product->name]));

        $this->redirectRoute('products.index', navigate: true);
    }
}; ?>

<div class="max-w-3xl">
    <x-page-header :title="$product ? __('Edit :name', ['name' => $product->name]) : __('New product')" />

    <form wire:submit="save" class="space-y-6">
        <div class="grid gap-4 sm:grid-cols-2">
            <flux:select wire:model="categoryId" :label="__('Category')" required>
                <flux:select.option value="">{{ __('Choose a category') }}</flux:select.option>
                @foreach ($this->categories as $category)
                    <flux:select.option :value="$category->id">{{ $category->name }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:input wire:model="name" :label="__('Name')" required />
            <flux:input wire:model="sku" :label="__('Code or barcode (optional)')" />
            <flux:input wire:model="unit" :label="__('Unit')" :placeholder="__('pcs, sack, kg, bottle')" required />
        </div>
        <flux:error name="category_id" />

        <flux:textarea wire:model="description" :label="__('Description (optional)')" rows="2" />

        <flux:fieldset>
            <flux:legend>{{ __('Prices') }}</flux:legend>
            <flux:description>{{ __('Retail is for walk-in buyers and farmers paying cash, trader for customers marked as traders paying cash, credit for anyone who pays later.') }}</flux:description>
            <div class="mt-3 grid gap-4 sm:grid-cols-3">
                <flux:input inputmode="numeric" wire:model="retailPrice" :label="__('Retail')" prefix="Rp" required />
                <flux:input inputmode="numeric" wire:model="traderPrice" :label="__('Trader')" prefix="Rp" required />
                <flux:input inputmode="numeric" wire:model="creditPrice" :label="__('Credit')" prefix="Rp" required />
            </div>
            <flux:error name="retail_price" />
            <flux:error name="trader_price" />
            <flux:error name="credit_price" />
        </flux:fieldset>

        <flux:input type="number" min="0" step="1" wire:model="minStock" :label="__('Remind me when stock falls under')" class="max-w-xs" />

        @if ($product === null)
            <flux:fieldset>
                <flux:legend>{{ __('Opening stock (optional)') }}</flux:legend>
                <flux:description>{{ __('What is on the shelf today. After this, stock only changes through purchases, sales, returns and stock counts.') }}</flux:description>
                <div class="mt-3 grid gap-4 sm:grid-cols-3">
                    <flux:input type="number" min="0" step="1" wire:model="openingQuantity" :label="__('Quantity')" />
                    <flux:input inputmode="numeric" wire:model="openingUnitCost" :label="__('Cost per unit')" prefix="Rp" />
                    <flux:input type="date" wire:model="openingExpiresOn" :label="__('Expiry date (optional)')" :min="now()->addDay()->toDateString()" />
                </div>
                <flux:error name="opening_quantity" />
                <flux:error name="opening_unit_cost" />
                <flux:error name="opening_expires_on" />
            </flux:fieldset>
        @else
            <flux:callout icon="information-circle" :text="__('Stock (:count :unit) changes only through purchases, sales, returns and stock counts.', ['count' => $product->stock, 'unit' => $product->unit])" />
        @endif

        <div class="space-y-2">
            @demo
                <flux:text>{{ __('Photo upload is turned off in the demo.') }}</flux:text>
            @else
                <flux:input type="file" wire:model="photo" :label="__('Photo (optional)')" accept="image/jpeg,image/png,image/webp" />
                <flux:error name="image" />
                <flux:error name="photo" />
            @enddemo
            @if ($photo && method_exists($photo, 'isPreviewable') && $photo->isPreviewable())
                <img src="{{ $photo->temporaryUrl() }}" alt="" class="size-24 rounded object-cover">
            @elseif ($product?->image_path)
                <img src="{{ Storage::disk('public')->url($product->image_path) }}" alt="" class="size-24 rounded object-cover">
            @endif
        </div>

        <div class="flex gap-2">
            <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
            <flux:button :href="route('products.index')" wire:navigate variant="ghost">{{ __('Cancel') }}</flux:button>
        </div>
    </form>
</div>
