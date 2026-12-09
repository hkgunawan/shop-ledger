<?php

use App\Enums\Ability;
use App\Models\Setting;
use App\Support\Demo;
use App\Support\ShopProfile;
use Flux\Flux;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Shop details')] class extends Component {
    public string $shopName = '';

    public string $shopAddress = '';

    public string $shopPhone = '';

    public string $receiptFooter = '';

    public function mount(): void
    {
        $shop = ShopProfile::current();

        $this->shopName = $shop->name;
        $this->shopAddress = (string) $shop->address;
        $this->shopPhone = (string) $shop->phone;
        $this->receiptFooter = (string) $shop->receiptFooter;
    }

    public function save(): void
    {
        Gate::authorize(Ability::ManageSettings->value);

        if (Demo::refuses()) {
            return;
        }

        $data = $this->validate([
            'shopName' => ['required', 'string', 'max:100'],
            'shopAddress' => ['nullable', 'string', 'max:255'],
            'shopPhone' => ['nullable', 'string', 'max:30'],
            'receiptFooter' => ['nullable', 'string', 'max:255'],
        ]);

        Setting::put('shop_name', trim($data['shopName']));
        Setting::put('shop_address', trim((string) $data['shopAddress']));
        Setting::put('shop_phone', trim((string) $data['shopPhone']));
        Setting::put('receipt_footer', trim((string) $data['receiptFooter']));

        Flux::toast(variant: 'success', text: __('Shop details saved.'));
    }
}; ?>

<div class="max-w-xl">
    <x-page-header :title="__('Shop details')" :subtitle="__('Printed at the top and bottom of every receipt.')" />

    @demo
        <flux:callout icon="information-circle" class="mb-6" :text="__('Changing the shop details is turned off in the demo.')" />
    @enddemo

    <form wire:submit="save">
        <fieldset @disabled(\App\Support\Demo::enabled()) class="min-w-0 space-y-5">
            <flux:input wire:model="shopName" :label="__('Shop name')" required />
            <flux:textarea wire:model="shopAddress" :label="__('Address')" rows="2" />
            <flux:input wire:model="shopPhone" :label="__('Phone')" type="tel" />
            <flux:input wire:model="receiptFooter" :label="__('Line at the bottom of the receipt')" :placeholder="__('Thank you')" />
            <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
        </fieldset>
    </form>
</div>
