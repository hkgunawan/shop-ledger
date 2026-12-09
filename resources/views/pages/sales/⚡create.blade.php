<?php

use App\Actions\Sales\RecordSale;
use App\Enums\PaymentType;
use App\Enums\PriceTier;
use App\Models\Customer;
use App\Models\Product;
use App\Support\CashierLimits;
use App\Support\Money;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/*
| The counter screen. The browser only sends which products and how many:
| prices always come from the database, and the sale itself is checked
| again on the server (stock, discounts, customer) when it is saved.
*/
new #[Title('New sale')] class extends Component {
    public string $customerId = '';

    public string $paymentType = 'cash';

    public string $occurredOn = '';

    public string $dueOn = '';

    public string $notes = '';

    public string $search = '';

    public string $cashReceived = '';

    /** @var list<array{product_id: int, quantity: int|string, discount: int|string}> */
    public array $lines = [];

    public function mount(): void
    {
        $this->occurredOn = now()->toDateString();
        $this->dueOn = now()->addDays(30)->toDateString();
    }

    /**
     * @return Collection<int, Customer>
     */
    #[Computed]
    public function customers(): Collection
    {
        return Customer::query()->available()->orderBy('name')->get();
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

        return Product::query()->available()
            ->where(fn ($query) => $query->where('name', 'like', '%'.$term.'%')->orWhere('sku', $term))
            ->orderByRaw('CASE WHEN sku = ? THEN 0 ELSE 1 END', [$term])
            ->orderBy('name')
            ->limit(8)
            ->get();
    }

    /**
     * The products on the lines, keyed by id: prices are read from here.
     *
     * @return Collection<int, Product>
     */
    #[Computed]
    public function products(): Collection
    {
        return Product::query()->whereIn('id', array_column($this->lines, 'product_id'))->get()->keyBy('id');
    }

    #[Computed]
    public function tier(): PriceTier
    {
        return PriceTier::for($this->customerId !== '', PaymentType::tryFrom($this->paymentType) ?? PaymentType::Cash);
    }

    #[Computed]
    public function limits(): CashierLimits
    {
        return CashierLimits::current();
    }

    public function add(int $productId): void
    {
        foreach ($this->lines as $index => $line) {
            if ((int) $line['product_id'] === $productId) {
                $this->lines[$index]['quantity'] = (int) $line['quantity'] + 1;
                $this->search = '';

                return;
            }
        }

        $this->lines[] = ['product_id' => $productId, 'quantity' => 1, 'discount' => ''];
        $this->search = '';
        unset($this->products);
    }

    /**
     * Enter in the search box (or a barcode scanner) adds the best match.
     */
    public function addFirst(): void
    {
        $first = $this->results->first();

        if ($first !== null) {
            $this->add($first->id);
        }
    }

    public function remove(int $index): void
    {
        unset($this->lines[$index]);
        $this->lines = array_values($this->lines);
        unset($this->products);
    }

    /**
     * @param  array{product_id: int, quantity: int|string, discount: int|string}  $line
     */
    public function lineTotal(array $line): int
    {
        $product = $this->products->get((int) $line['product_id']);
        $quantity = max(0, (int) $line['quantity']);
        $discount = Money::parse($line['discount']);

        return $product === null ? 0 : max(0, $product->priceFor($this->tier) * $quantity - (is_int($discount) ? $discount : 0));
    }

    #[Computed]
    public function total(): int
    {
        return array_sum(array_map(fn (array $line): int => $this->lineTotal($line), $this->lines));
    }

    public function change(): ?int
    {
        $received = Money::parse($this->cashReceived);

        return is_int($received) && $received >= $this->total ? $received - $this->total : null;
    }

    public function save(RecordSale $recordSale): void
    {
        $this->resetErrorBag();

        $sale = $recordSale->handle(auth()->user(), [
            'customer_id' => $this->customerId === '' ? null : (int) $this->customerId,
            'payment_type' => $this->paymentType,
            'occurred_on' => $this->occurredOn,
            'due_on' => $this->paymentType === PaymentType::Credit->value ? $this->dueOn : null,
            'notes' => trim($this->notes) === '' ? null : $this->notes,
            'items' => array_map(fn (array $line): array => [
                'product_id' => (int) $line['product_id'],
                'quantity' => $line['quantity'],
                'discount' => Money::parse($line['discount']) ?? 0,
            ], $this->lines),
        ]);

        Flux::toast(variant: 'success', text: __('Sale :number saved.', ['number' => $sale->number()]));

        $this->redirectRoute('sales.show', ['sale' => $sale->id], navigate: true);
    }
}; ?>

<div>
    <x-page-header :title="__('New sale')" :subtitle="__('Price list: :tier', ['tier' => $this->tier->label()])" />

    <form wire:submit="save" class="grid gap-8 lg:grid-cols-3">
        <div class="min-w-0 space-y-4 lg:col-span-2">
            <div class="relative">
                <flux:input
                    wire:model.live.debounce.200ms="search"
                    wire:keydown.enter.prevent="addFirst"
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
                                class="flex w-full items-center justify-between gap-4 px-3 py-2 text-start text-sm hover:bg-zinc-100 disabled:opacity-50 dark:hover:bg-zinc-800"
                                @disabled($product->stock <= 0)>
                                <span>
                                    <span class="font-medium">{{ $product->name }}</span>
                                    @if ($product->sku)<span class="text-zinc-500"> · {{ $product->sku }}</span>@endif
                                </span>
                                <span class="shrink-0 tabular-nums text-zinc-500">
                                    @money($product->priceFor($this->tier)) · {{ __(':count in stock', ['count' => $product->stock]) }}
                                </span>
                            </button>
                        @endforeach
                    </div>
                @endif
            </div>

            {{-- Only "add a product" here: an error on a line shows on that line, not twice. --}}
            <flux:error name="items" :nested="false" />

            <flux:table>
                <flux:table.columns>
                    <flux:table.column>{{ __('Product') }}</flux:table.column>
                    <flux:table.column align="end" class="max-sm:hidden">{{ __('Price') }}</flux:table.column>
                    <flux:table.column>{{ __('Quantity') }}</flux:table.column>
                    <flux:table.column>{{ __('Discount') }}</flux:table.column>
                    <flux:table.column align="end">{{ __('Line total') }}</flux:table.column>
                    <flux:table.column></flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @forelse ($lines as $index => $line)
                        @php $product = $this->products->get((int) $line['product_id']); @endphp
                        <flux:table.row :key="'line-'.$line['product_id']">
                            <flux:table.cell class="whitespace-normal">
                                <div class="font-medium">{{ $product?->name }}</div>
                                <div class="text-xs text-zinc-500"><span class="tabular-nums sm:hidden">@money($product?->priceFor($this->tier)) · </span>{{ __(':count in stock', ['count' => $product?->stock ?? 0]) }}</div>
                                <flux:error :name="'items.'.$index.'.product_id'" />
                            </flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums max-sm:hidden">@money($product?->priceFor($this->tier))</flux:table.cell>
                            <flux:table.cell>
                                <flux:input type="number" min="1" step="1" wire:model.live.debounce.300ms="lines.{{ $index }}.quantity" class="w-16 sm:w-24" size="sm" :aria-label="__('Quantity')" />
                                <flux:error :name="'items.'.$index.'.quantity'" class="max-w-44 whitespace-normal" />
                            </flux:table.cell>
                            <flux:table.cell>
                                <flux:input inputmode="numeric" wire:model.live.debounce.300ms="lines.{{ $index }}.discount" class="w-24 sm:w-32" size="sm" placeholder="0" :aria-label="__('Discount')" />
                                <flux:error :name="'items.'.$index.'.discount'" class="max-w-44 whitespace-normal" />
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

            @cannot('give-any-discount')
                <flux:text class="text-xs">
                    {{ $this->limits->discountPercent === 0
                        ? __('Only the owner can give a discount.')
                        : __('You can take up to :percent% off each line.', ['percent' => $this->limits->discountPercent]) }}
                </flux:text>
            @endcannot
        </div>

        <flux:card class="h-fit min-w-0 space-y-5">
            <flux:select wire:model.live="customerId" :label="__('Customer')">
                <flux:select.option value="">{{ __('Walk-in buyer') }}</flux:select.option>
                @foreach ($this->customers as $customer)
                    <flux:select.option :value="$customer->id">{{ $customer->name }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:error name="customer_id" />

            <flux:radio.group wire:model.live="paymentType" :label="__('Payment')" variant="segmented">
                <flux:radio value="cash" :label="__('Cash')" />
                <flux:radio value="credit" :label="__('Credit')" />
            </flux:radio.group>
            <flux:error name="payment_type" />

            <flux:input type="date" wire:model="occurredOn" :label="__('Date')" :min="$this->limits->earliestDateFor(auth()->user())?->toDateString()" :max="now()->toDateString()" />
            <flux:error name="occurred_on" />

            @if ($paymentType === 'credit')
                <flux:input type="date" wire:model="dueOn" :label="__('Due date')" />
            @endif

            <flux:textarea wire:model="notes" :label="__('Notes')" rows="2" />

            <flux:separator />

            <div class="flex items-baseline justify-between">
                <flux:heading>{{ __('Total') }}</flux:heading>
                <flux:heading size="xl" class="tabular-nums">@money($this->total)</flux:heading>
            </div>

            @if ($paymentType === 'cash')
                <flux:input inputmode="numeric" wire:model.live.debounce.300ms="cashReceived" :label="__('Cash received')" :description="__('Only to work out the change; not saved.')" />
                @if ($this->change() !== null)
                    <div class="flex items-baseline justify-between">
                        <flux:text>{{ __('Change') }}</flux:text>
                        <flux:heading size="lg" class="tabular-nums">@money($this->change())</flux:heading>
                    </div>
                @endif
            @endif

            <flux:button type="submit" variant="primary" class="w-full" icon="check" :disabled="$lines === []">{{ __('Save sale') }}</flux:button>
        </flux:card>
    </form>
</div>
