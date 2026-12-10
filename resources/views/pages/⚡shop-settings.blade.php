<?php

use App\Enums\Ability;
use App\Models\Setting;
use App\Support\BackupStatus;
use App\Support\CashierLimits;
use App\Support\Demo;
use App\Support\LanAddresses;
use App\Support\ShopDefaults;
use App\Support\ShopProfile;
use Flux\Flux;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Shop details')] class extends Component {
    #[Computed]
    public function backups(): BackupStatus
    {
        return BackupStatus::read();
    }

    /** @return list<string> */
    #[Computed]
    public function backupProblems(): array
    {
        return $this->backups->problems(BackupStatus::databaseChangedAt());
    }

    /** Phones can open the app only when the start script serves it to the network. */
    #[Computed]
    public function phonesAllowed(): bool
    {
        return config('shop.server.host') === '0.0.0.0';
    }

    /**
     * What a phone should open. On the shop computer itself (localhost) that
     * is the computer's network address; on a phone it is the address the
     * phone already uses.
     *
     * @return list<string>
     */
    #[Computed]
    public function phoneUrls(): array
    {
        $request = request();

        if (! in_array($request->getHost(), ['localhost', '127.0.0.1', '::1', '[::1]'], true)) {
            return [$request->getSchemeAndHttpHost()];
        }

        return app(LanAddresses::class)->urls((int) $request->getPort());
    }

    public string $shopName = '';

    public string $shopAddress = '';

    public string $shopPhone = '';

    public string $receiptFooter = '';

    public string $discountPercent = '';

    public string $daysBack = '';

    public string $creditDays = '';

    public string $expiryWarningDays = '';

    public function mount(): void
    {
        $shop = ShopProfile::current();

        $this->shopName = $shop->name;
        $this->shopAddress = (string) $shop->address;
        $this->shopPhone = (string) $shop->phone;
        $this->receiptFooter = (string) $shop->receiptFooter;

        $limits = CashierLimits::current();

        $this->discountPercent = (string) $limits->discountPercent;
        $this->daysBack = (string) $limits->daysBack;

        $defaults = ShopDefaults::current();

        $this->creditDays = (string) $defaults->creditDays;
        $this->expiryWarningDays = (string) $defaults->expiryWarningDays;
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

    public function saveLimits(): void
    {
        Gate::authorize(Ability::ManageSettings->value);

        if (Demo::refuses()) {
            return;
        }

        $data = $this->validate([
            'discountPercent' => ['required', 'integer', 'min:0', 'max:100'],
            'daysBack' => ['required', 'integer', 'min:0', 'max:'.CashierLimits::MAX_DAYS_BACK],
        ]);

        CashierLimits::save((int) $data['discountPercent'], (int) $data['daysBack']);

        Flux::toast(variant: 'success', text: __('Cashier limits saved.'));
    }

    public function saveDefaults(): void
    {
        Gate::authorize(Ability::ManageSettings->value);

        if (Demo::refuses()) {
            return;
        }

        $data = $this->validate([
            'creditDays' => ['required', 'integer', 'min:1', 'max:'.ShopDefaults::MAX_DAYS],
            'expiryWarningDays' => ['required', 'integer', 'min:1', 'max:'.ShopDefaults::MAX_DAYS],
        ]);

        ShopDefaults::save((int) $data['creditDays'], (int) $data['expiryWarningDays']);

        Flux::toast(variant: 'success', text: __('Credit and expiry settings saved.'));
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

    <section class="mt-12">
        <flux:heading size="lg">{{ __('Limits for cashiers') }}</flux:heading>
        <flux:text class="mt-1 mb-5">{{ __('The owner is never limited.') }}</flux:text>

        <form wire:submit="saveLimits">
            <fieldset @disabled(\App\Support\Demo::enabled()) class="min-w-0 space-y-5">
                <flux:input type="number" min="0" max="100" step="1" wire:model="discountPercent" :label="__('Biggest discount on one line (%)')" :description="__('0 means only the owner can give a discount.')" required />
                <flux:input type="number" min="0" :max="CashierLimits::MAX_DAYS_BACK" step="1" wire:model="daysBack" :label="__('How many days back a sale, payment or return may be dated')" :description="__('1 lets yesterday\'s paper notes be typed in today. 0 means today only.')" required />
                <flux:button type="submit" variant="primary">{{ __('Save limits') }}</flux:button>
            </fieldset>
        </form>
    </section>

    <section class="mt-12" data-test="credit-and-expiry">
        <flux:heading size="lg">{{ __('Credit and expiry') }}</flux:heading>

        <form wire:submit="saveDefaults" class="mt-5">
            <fieldset @disabled(\App\Support\Demo::enabled()) class="min-w-0 space-y-5">
                <flux:input type="number" min="1" :max="ShopDefaults::MAX_DAYS" step="1" wire:model="creditDays" :label="__('Days to pay for a credit sale')" :description="__('The due date the counter screen suggests. About 120 for pay-after-harvest. The cashier can still change it on each sale.')" required />
                <flux:input type="number" min="1" :max="ShopDefaults::MAX_DAYS" step="1" wire:model="expiryWarningDays" :label="__('Warn this many days before stock expires')" :description="__('For seed and farm chemicals with an expiry date on the delivery.')" required />
                <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
            </fieldset>
        </form>
    </section>

    @if (BackupStatus::monitored())
        <section class="mt-12" data-test="backups">
            <flux:heading size="lg">{{ __('Backups') }}</flux:heading>
            <flux:text class="mt-1 mb-5">{{ __('Shop Ledger backs up the shop\'s data every hour while it runs, when something changed. It keeps every backup from today and one for each of the last 30 days.') }}</flux:text>

            <dl class="grid grid-cols-[auto_1fr] gap-x-6 gap-y-2 text-sm">
                <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Newest backup') }}</dt>
                <dd>{{ $this->backups->backupAt ? BackupStatus::when($this->backups->backupAt) : __('None yet') }}</dd>

                <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Copies in') }}</dt>
                <dd class="min-w-0 break-words">
                    @if ($this->backups->copyFolder)
                        {{ $this->backups->copyFolder }}
                        @if ($this->backups->copyAt)
                            <span class="text-zinc-500 dark:text-zinc-400">· {{ __('up to date at :time', ['time' => BackupStatus::when($this->backups->copyAt)]) }}</span>
                        @endif
                    @else
                        {{ __('No second folder') }}
                    @endif
                </dd>

                <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Last check') }}</dt>
                <dd>{{ $this->backups->checkedAt ? BackupStatus::when($this->backups->checkedAt) : __('Never') }}</dd>
            </dl>

            @if ($this->backupProblems !== [])
                <flux:callout icon="exclamation-triangle" color="red" class="mt-5">
                    @foreach ($this->backupProblems as $problem)
                        <flux:callout.text>{{ $problem }}</flux:callout.text>
                    @endforeach
                </flux:callout>
            @elseif (! $this->backups->copyFolder)
                <flux:callout icon="exclamation-triangle" color="amber" class="mt-5" :text="__('The backups are only on this computer, so a broken disk would take them too. Ask whoever set up Shop Ledger to add a Google Drive folder or a USB stick.')" />
            @else
                <flux:callout icon="check-circle" color="green" class="mt-5" :text="__('Backups are working.')" />
            @endif
        </section>
    @endif

    @unless (Demo::enabled())
        <section class="mt-12" data-test="phones">
            <flux:heading size="lg">{{ __('Phones and tablets') }}</flux:heading>

            @if (! $this->phonesAllowed)
                <flux:text class="mt-1">{{ __('Only this computer can open Shop Ledger. To use phones too, run the installer again and allow phones.') }}</flux:text>
            @elseif ($this->phoneUrls === [])
                <flux:text class="mt-1">{{ __('This computer is not connected to a network right now.') }}</flux:text>
            @else
                <flux:text class="mt-1 mb-5">{{ __('Connect the phone to the shop Wi-Fi, then scan the code with its camera, or type the address into its browser.') }}</flux:text>

                <div class="flex flex-wrap gap-6">
                    @foreach ($this->phoneUrls as $url)
                        <figure class="space-y-2">
                            <div class="w-fit rounded-lg bg-white p-2">{!! LanAddresses::qrSvg($url) !!}</div>
                            <figcaption class="font-mono text-sm" data-test="phone-url">{{ $url }}</figcaption>
                        </figure>
                    @endforeach
                </div>

                <flux:text class="mt-5">{{ __('If phones stop finding it after the router restarts, the computer got a new address. Ask whoever set up Shop Ledger to give it a fixed one.') }}</flux:text>
            @endif
        </section>
    @endunless
</div>
