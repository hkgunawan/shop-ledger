{{-- Two date fields bound to the page's $from and $to (kept in the address bar). --}}
<div {{ $attributes->class('flex flex-wrap items-end gap-3') }}>
    <flux:input type="date" wire:model.live="from" :label="__('From')" class="max-w-44" />
    <flux:input type="date" wire:model.live="to" :label="__('To')" class="max-w-44" />
</div>
