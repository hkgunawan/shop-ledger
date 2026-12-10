<?php

use App\Actions\Purchases\RecordPurchase;
use App\Enums\PaymentType;
use App\Models\Product;
use App\Models\PurchaseItem;
use App\Models\Supplier;
use App\Support\Decimal;
use App\Support\Money;
use Flux\Flux;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('New purchase')] class extends Component {
    public string $supplierId = '';

    public string $paymentType = 'cash';

    public string $occurredOn = '';

    public string $dueOn = '';

    public string $invoiceNo = '';

    public string $notes = '';

    public string $search = '';

    /** @var list<array{product_id: int, quantity: int|string, unit_cost: int|string, expires_on: string}> */
    public array $lines = [];

    public function mount(): void
    {
        $this->occurredOn = now()->toDateString();
        $this->dueOn = now()->addDays(30)->toDateString();
    }

    /**
     * @return Collection<int, Supplier>
     */
    #[Computed]
    public function suppliers(): Collection
    {
        return Supplier::query()->available()->orderBy('name')->get();
    }

    /**
     * @return Collection<int, Product>
     */
    #[Computed]
    public function results(): Collection
    {
        $term = trim($this->search);

        if ($term === '') {
            return new Collection;
        }

        return $this->matching($term)->limit(8)->get();
    }

    /**
     * Products for a search: an exact code first, then names that contain it.
     *
     * @return Builder<Product>
     */
    private function matching(string $term): Builder
    {
        return Product::query()->available()
            ->where(fn ($query) => $query->where('name', 'like', '%'.$term.'%')->orWhere('sku', $term))
            ->orderByRaw('CASE WHEN sku = ? THEN 0 ELSE 1 END', [$term])
            ->orderBy('name');
    }

    /**
     * @return Collection<int, Product>
     */
    #[Computed]
    public function products(): Collection
    {
        return Product::query()->whereIn('id', array_column($this->lines, 'product_id'))->get()->keyBy('id');
    }

    public function add(int $productId): void
    {
        foreach ($this->lines as $line) {
            if ((int) $line['product_id'] === $productId) {
                $this->search = '';

                return;
            }
        }

        $product = Product::query()->findOrFail($productId);

        // Start from what was paid last time (or the average cost), so usually only the quantity needs typing.
        $lastCost = PurchaseItem::query()->where('product_id', $productId)->latest('id')->value('unit_cost');

        $this->lines[] = [
            'product_id' => $productId,
            'quantity' => 1,
            'unit_cost' => (string) ($lastCost ?? Decimal::toRupiah($product->average_cost)),
            'expires_on' => '',
        ];
        $this->search = '';
        unset($this->products);
    }

    /**
     * Enter in the search box, typed or scanned: the browser sends what was
     * in the box and empties it at once, so a fast second scan is not lost.
     */
    public function addCode(string $term): void
    {
        $term = trim($term);

        if ($term === '') {
            return;
        }

        $product = $this->matching($term)->first();

        if ($product === null) {
            Flux::toast(variant: 'danger', text: __('No product matches “:term”.', ['term' => $term]));

            return;
        }

        $this->add($product->id);
    }

    public function remove(int $index): void
    {
        unset($this->lines[$index]);
        $this->lines = array_values($this->lines);
        unset($this->products);
    }

    /**
     * @param  array{product_id: int, quantity: int|string, unit_cost: int|string, expires_on: string}  $line
     */
    public function lineTotal(array $line): int
    {
        $cost = Money::parse($line['unit_cost']);

        return max(0, (int) $line['quantity']) * (is_int($cost) ? $cost : 0);
    }

    #[Computed]
    public function total(): int
    {
        return array_sum(array_map(fn (array $line): int => $this->lineTotal($line), $this->lines));
    }

    public function save(RecordPurchase $recordPurchase): void
    {
        $this->resetErrorBag();

        $purchase = $recordPurchase->handle(auth()->user(), [
            'supplier_id' => $this->supplierId === '' ? null : (int) $this->supplierId,
            'payment_type' => $this->paymentType,
            'occurred_on' => $this->occurredOn,
            'due_on' => $this->paymentType === PaymentType::Credit->value ? $this->dueOn : null,
            'supplier_invoice_no' => trim($this->invoiceNo) === '' ? null : trim($this->invoiceNo),
            'notes' => trim($this->notes) === '' ? null : $this->notes,
            'items' => array_map(fn (array $line): array => [
                'product_id' => (int) $line['product_id'],
                'quantity' => $line['quantity'],
                'unit_cost' => Money::parse($line['unit_cost']),
                'expires_on' => ($line['expires_on'] ?? '') === '' ? null : $line['expires_on'],
            ], $this->lines),
        ]);

        Flux::toast(variant: 'success', text: __('Purchase :number saved.', ['number' => $purchase->number()]));

        $this->redirectRoute('purchases.show', ['purchase' => $purchase->id], navigate: true);
    }
}; ?>

<div>
    <x-page-header :title="__('New purchase')" :subtitle="__('Stock goes up and each product\'s average cost is updated when you save. Fill in the expiry date for seed and farm chemicals.')" />

    <form wire:submit="save" class="grid gap-8 lg:grid-cols-3">
        <div class="min-w-0 space-y-4 lg:col-span-2">
            <div class="relative" x-data>
                <flux:input
                    wire:model.live.debounce.200ms="search"
                    x-on:keydown.enter.prevent="const term = $event.target.value; $event.target.value = ''; $event.target.dispatchEvent(new Event('input')); $wire.addCode(term)"
                    :label="__('Add a product')"
                    :placeholder="__('Type a name or scan a code')"
                    icon="magnifying-glass"
                    autofocus
                    autocomplete="off"
                />

                @if ($this->results->isNotEmpty())
                    <div class="absolute z-10 mt-1 w-full overflow-hidden rounded-lg border border-zinc-200 bg-white shadow-lg dark:border-zinc-700 dark:bg-zinc-900">
                        @foreach ($this->results as $product)
                            <button type="button" wire:click="add({{ $product->id }})" wire:key="result-{{ $product->id }}"
                                class="flex w-full items-center justify-between gap-4 px-3 py-2 text-start text-sm hover:bg-zinc-100 dark:hover:bg-zinc-800">
                                <span>
                                    <span class="font-medium">{{ $product->name }}</span>
                                    @if ($product->sku)<span class="text-zinc-500"> · {{ $product->sku }}</span>@endif
                                </span>
                                <span class="shrink-0 tabular-nums text-zinc-500">{{ __(':count in stock', ['count' => $product->stock]) }}</span>
                            </button>
                        @endforeach
                    </div>
                @endif
            </div>

            <flux:error name="items" />

            <flux:table>
                <flux:table.columns>
                    <flux:table.column>{{ __('Product') }}</flux:table.column>
                    <flux:table.column>{{ __('Quantity') }}</flux:table.column>
                    <flux:table.column>{{ __('Cost per unit') }}</flux:table.column>
                    <flux:table.column>{{ __('Expiry date') }}</flux:table.column>
                    <flux:table.column align="end">{{ __('Line total') }}</flux:table.column>
                    <flux:table.column></flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @forelse ($lines as $index => $line)
                        @php $product = $this->products->get((int) $line['product_id']); @endphp
                        <flux:table.row :key="'line-'.$line['product_id']">
                            <flux:table.cell class="whitespace-normal">
                                <div class="font-medium">{{ $product?->name }}</div>
                                <div class="text-xs text-zinc-500">{{ __(':count in stock', ['count' => $product?->stock ?? 0]) }}</div>
                                <flux:error :name="'items.'.$index.'.product_id'" />
                            </flux:table.cell>
                            <flux:table.cell>
                                <flux:input type="number" min="1" step="1" wire:model.live.debounce.300ms="lines.{{ $index }}.quantity" class="w-24" size="sm" :aria-label="__('Quantity')" />
                                <flux:error :name="'items.'.$index.'.quantity'" />
                            </flux:table.cell>
                            <flux:table.cell>
                                <flux:input inputmode="numeric" wire:model.live.debounce.300ms="lines.{{ $index }}.unit_cost" class="w-36" size="sm" :aria-label="__('Cost per unit')" />
                                <flux:error :name="'items.'.$index.'.unit_cost'" />
                            </flux:table.cell>
                            <flux:table.cell>
                                <flux:input type="date" wire:model="lines.{{ $index }}.expires_on" class="w-40" size="sm" :aria-label="__('Expiry date')" />
                                <flux:error :name="'items.'.$index.'.expires_on'" />
                            </flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums font-medium">@money($this->lineTotal($line))</flux:table.cell>
                            <flux:table.cell align="end">
                                <flux:button type="button" variant="ghost" size="sm" icon="x-mark" wire:click="remove({{ $index }})" :aria-label="__('Remove')" />
                            </flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell colspan="6" class="text-center text-zinc-500">{{ __('No products yet. Search above to add one.') }}</flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </div>

        <flux:card class="h-fit min-w-0 space-y-5">
            <flux:select wire:model="supplierId" :label="__('Supplier')" required>
                <flux:select.option value="">{{ __('Choose a supplier') }}</flux:select.option>
                @foreach ($this->suppliers as $supplier)
                    <flux:select.option :value="$supplier->id">{{ $supplier->name }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:error name="supplier_id" />

            <flux:radio.group wire:model.live="paymentType" :label="__('Payment')" variant="segmented">
                <flux:radio value="cash" :label="__('Cash')" />
                <flux:radio value="credit" :label="__('Credit')" />
            </flux:radio.group>

            <flux:input type="date" wire:model="occurredOn" :label="__('Date')" :max="now()->toDateString()" />

            @if ($paymentType === 'credit')
                <flux:input type="date" wire:model="dueOn" :label="__('Due date')" />
            @endif

            <flux:input wire:model="invoiceNo" :label="__('Supplier invoice number')" />
            <flux:textarea wire:model="notes" :label="__('Notes')" rows="2" />

            <flux:separator />

            <div class="flex items-baseline justify-between">
                <flux:heading>{{ __('Total') }}</flux:heading>
                <flux:heading size="xl" class="tabular-nums">@money($this->total)</flux:heading>
            </div>

            <flux:button type="submit" variant="primary" class="w-full" icon="check" :disabled="$lines === []">{{ __('Save purchase') }}</flux:button>
        </flux:card>
    </form>
</div>
