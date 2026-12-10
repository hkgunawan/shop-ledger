<?php

use App\Enums\Ability;
use App\Reports\ExpiryReport;
use App\Reports\Reminders;
use App\Support\BackupStatus;
use App\Support\ShopDefaults;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Dashboard')] class extends Component {
    #[Computed]
    public function reminders(): Reminders
    {
        return app(Reminders::class);
    }

    /**
     * Stock that expires soon, for whoever looks after the catalogue.
     *
     * @return \Illuminate\Support\Collection<int, array{product: \App\Models\Product, quantity: int, expires_on: \Carbon\CarbonImmutable, days_left: int}>
     */
    #[Computed]
    public function expiring(): \Illuminate\Support\Collection
    {
        if (Gate::denies(Ability::ManageCatalog->value)) {
            return collect();
        }

        return app(ExpiryReport::class)->expiringWithin(ShopDefaults::current()->expiryWarningDays);
    }

    /**
     * Backup warnings, for the owner only: the one who can get the computer
     * restarted or call whoever set it up.
     *
     * @return list<string>
     */
    #[Computed]
    public function backupProblems(): array
    {
        if (Gate::denies(Ability::ManageSettings->value) || ! BackupStatus::monitored()) {
            return [];
        }

        return BackupStatus::read()->problems(BackupStatus::databaseChangedAt());
    }
}; ?>

<div>
    <x-page-header :title="__('Hello, :name', ['name' => auth()->user()->name])" :subtitle="now()->translatedFormat('l, j F Y')">
        <x-slot:actions>
            @can('sell')
                <flux:button variant="primary" icon="shopping-cart" :href="route('sales.create')" wire:navigate>{{ __('New sale') }}</flux:button>
            @endcan
            @can('buy')
                <flux:button icon="truck" :href="route('purchases.create')" wire:navigate>{{ __('New purchase') }}</flux:button>
            @endcan
        </x-slot:actions>
    </x-page-header>

    @if ($this->backupProblems !== [])
        <flux:callout icon="exclamation-triangle" color="red" class="mb-8" :heading="__('Backups need attention')" data-test="backup-problems">
            @foreach ($this->backupProblems as $problem)
                <flux:callout.text>{{ $problem }}</flux:callout.text>
            @endforeach
            <x-slot name="actions">
                <flux:button size="sm" :href="route('shop-settings')" wire:navigate>{{ __('Backup details') }}</flux:button>
            </x-slot>
        </flux:callout>
    @endif

    @can('sell')
        @php $today = $this->reminders->salesToday(); @endphp
        <div class="mb-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <flux:card>
                <flux:subheading>{{ __('Sales today') }}</flux:subheading>
                <flux:heading size="xl" class="mt-1 tabular-nums">@money($today['total'])</flux:heading>
                <flux:text class="mt-1" data-test="sales-today-count">{{ trans_choice(':count sale|:count sales', $today['count']) }}</flux:text>
            </flux:card>
        </div>
    @endcan

    @php
        $customerDebts = auth()->user()->can('sell') ? $this->reminders->customerDebtsDue() : collect();
        $supplierDebts = auth()->user()->can('buy') ? $this->reminders->supplierDebtsDue() : collect();
        $lowStock = auth()->user()->can('manage-catalog') || auth()->user()->can('buy') ? $this->reminders->lowStock() : collect();
    @endphp

    @if ($customerDebts->isEmpty() && $supplierDebts->isEmpty() && $lowStock->isEmpty() && $this->expiring->isEmpty() && $this->backupProblems === [])
        <flux:callout icon="check-circle" color="green" :heading="__('Nothing needs your attention today.')" />
    @endif

    {{-- Side by side only on wide screens: at 1280 px the Indonesian tables were wider than half the page. --}}
    <div class="grid gap-8 2xl:grid-cols-2">
        @if ($customerDebts->isNotEmpty())
            <section class="min-w-0">
                <flux:heading size="lg" class="mb-2">{{ __('Customer debts due within :days days', ['days' => \App\Reports\Reminders::DAYS_AHEAD]) }}</flux:heading>
                <flux:table>
                    <flux:table.columns>
                        <flux:table.column>{{ __('Customer') }}</flux:table.column>
                        <flux:table.column>{{ __('Sale') }}</flux:table.column>
                        <flux:table.column>{{ __('Due') }}</flux:table.column>
                        <flux:table.column align="end">{{ __('Still owed') }}</flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
                        @foreach ($customerDebts as $sale)
                            <flux:table.row :key="'s'.$sale->id">
                                <flux:table.cell>{{ $sale->customer?->name }}</flux:table.cell>
                                <flux:table.cell><flux:link :href="route('sales.show', $sale)" wire:navigate>{{ $sale->number() }}</flux:link></flux:table.cell>
                                <flux:table.cell><x-due-badge :date="$sale->due_on" /></flux:table.cell>
                                <flux:table.cell align="end" class="tabular-nums">@money($sale->balance())</flux:table.cell>
                            </flux:table.row>
                        @endforeach
                    </flux:table.rows>
                </flux:table>
            </section>
        @endif

        @if ($supplierDebts->isNotEmpty())
            <section class="min-w-0">
                <flux:heading size="lg" class="mb-2">{{ __('Supplier debts due within :days days', ['days' => \App\Reports\Reminders::DAYS_AHEAD]) }}</flux:heading>
                <flux:table>
                    <flux:table.columns>
                        <flux:table.column>{{ __('Supplier') }}</flux:table.column>
                        <flux:table.column>{{ __('Purchase') }}</flux:table.column>
                        <flux:table.column>{{ __('Due') }}</flux:table.column>
                        <flux:table.column align="end">{{ __('Still owed') }}</flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
                        @foreach ($supplierDebts as $purchase)
                            <flux:table.row :key="'p'.$purchase->id">
                                <flux:table.cell>{{ $purchase->supplier->name }}</flux:table.cell>
                                <flux:table.cell><flux:link :href="route('purchases.show', $purchase)" wire:navigate>{{ $purchase->number() }}</flux:link></flux:table.cell>
                                <flux:table.cell><x-due-badge :date="$purchase->due_on" /></flux:table.cell>
                                <flux:table.cell align="end" class="tabular-nums">@money($purchase->balance())</flux:table.cell>
                            </flux:table.row>
                        @endforeach
                    </flux:table.rows>
                </flux:table>
            </section>
        @endif

        @if ($lowStock->isNotEmpty())
            <section class="min-w-0">
                <flux:heading size="lg" class="mb-2">{{ __('Products under their minimum stock') }}</flux:heading>
                <flux:table>
                    <flux:table.columns>
                        <flux:table.column>{{ __('Product') }}</flux:table.column>
                        <flux:table.column align="end">{{ __('In stock') }}</flux:table.column>
                        <flux:table.column align="end">{{ __('Minimum') }}</flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
                        @foreach ($lowStock as $product)
                            <flux:table.row :key="'l'.$product->id">
                                <flux:table.cell>{{ $product->name }}</flux:table.cell>
                                <flux:table.cell align="end" class="tabular-nums"><flux:badge color="red" size="sm">{{ $product->stock }} {{ $product->unit }}</flux:badge></flux:table.cell>
                                <flux:table.cell align="end" class="tabular-nums">{{ $product->min_stock }}</flux:table.cell>
                            </flux:table.row>
                        @endforeach
                    </flux:table.rows>
                </flux:table>
            </section>
        @endif

        @if ($this->expiring->isNotEmpty())
            <section class="min-w-0" data-test="expiring">
                <div class="mb-2 flex items-baseline justify-between gap-4">
                    <flux:heading size="lg">{{ __('Stock expiring within :days days', ['days' => \App\Support\ShopDefaults::current()->expiryWarningDays]) }}</flux:heading>
                    <flux:link :href="route('products.expiry')" wire:navigate class="text-sm">{{ __('All expiry dates') }}</flux:link>
                </div>
                <flux:table>
                    <flux:table.columns>
                        <flux:table.column>{{ __('Product') }}</flux:table.column>
                        <flux:table.column align="end">{{ __('Quantity') }}</flux:table.column>
                        <flux:table.column>{{ __('Expiry date') }}</flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
                        @foreach ($this->expiring as $batch)
                            <flux:table.row :key="'e'.$batch['product']->id.'-'.$batch['expires_on']->toDateString()">
                                <flux:table.cell class="whitespace-normal">{{ $batch['product']->name }}</flux:table.cell>
                                <flux:table.cell align="end" class="tabular-nums">{{ $batch['quantity'] }} {{ $batch['product']->unit }}</flux:table.cell>
                                <flux:table.cell><x-expiry-badge :days-left="$batch['days_left']" /></flux:table.cell>
                            </flux:table.row>
                        @endforeach
                    </flux:table.rows>
                </flux:table>
            </section>
        @endif
    </div>
</div>
