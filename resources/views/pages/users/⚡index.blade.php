<?php

use App\Actions\Users\SaveUser;
use App\Enums\Role;
use App\Models\User;
use App\Support\Demo;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Staff accounts')] class extends Component {
    #[Locked]
    public ?int $editingId = null;

    public string $name = '';

    public string $username = '';

    public string $email = '';

    public string $phone = '';

    public string $role = 'cashier';

    public bool $isActive = true;

    public string $password = '';

    public string $password_confirmation = '';

    /**
     * @return Collection<int, User>
     */
    #[Computed]
    public function users(): Collection
    {
        return User::query()->orderByDesc('is_active')->orderBy('name')->get();
    }

    public function edit(?int $userId = null): void
    {
        $this->resetErrorBag();
        $user = $userId === null ? null : User::query()->findOrFail($userId);

        $this->editingId = $user?->id;
        $this->name = $user->name ?? '';
        $this->username = $user->username ?? '';
        $this->email = (string) $user?->email;
        $this->phone = (string) $user?->phone;
        $this->role = $user?->role->value ?? Role::Cashier->value;
        $this->isActive = $user->is_active ?? true;
        $this->password = $this->password_confirmation = '';

        Flux::modal('user')->show();
    }

    public function save(SaveUser $action): void
    {
        if (Demo::refuses()) {
            return;
        }

        $this->resetErrorBag();
        $user = $this->editingId === null ? null : User::query()->findOrFail($this->editingId);

        $action->handle(auth()->user(), $user, [
            'name' => $this->name,
            'username' => $this->username,
            'email' => $this->email,
            'phone' => trim($this->phone) === '' ? null : $this->phone,
            'role' => $this->role,
            'is_active' => $this->isActive,
            'password' => $this->password === '' ? null : $this->password,
            'password_confirmation' => $this->password_confirmation === '' ? null : $this->password_confirmation,
        ]);

        $this->password = $this->password_confirmation = '';
        unset($this->users);
        Flux::modal('user')->close();
        Flux::toast(variant: 'success', text: __('Account saved.'));
    }
}; ?>

<div class="max-w-4xl">
    <x-page-header :title="__('Staff accounts')" :subtitle="__('Owners see everything. Admins look after products, customers, suppliers and accounts. Cashiers sell, within the limits on the shop details page, and see today\'s cash book.')">
        <x-slot:actions>
            <flux:button variant="primary" icon="plus" wire:click="edit">{{ __('New account') }}</flux:button>
        </x-slot:actions>
    </x-page-header>

    @demo
        <flux:callout icon="information-circle" class="mb-6" :text="__('Adding or changing staff accounts is turned off in the demo.')" />
    @enddemo

    <flux:table>
        <flux:table.columns>
            <flux:table.column>{{ __('Name') }}</flux:table.column>
            <flux:table.column>{{ __('Username') }}</flux:table.column>
            <flux:table.column>{{ __('Role') }}</flux:table.column>
            <flux:table.column>{{ __('Status') }}</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @foreach ($this->users as $user)
                <flux:table.row :key="$user->id">
                    <flux:table.cell class="font-medium">{{ $user->name }} @if ($user->is(auth()->user()))<flux:badge size="sm" class="ms-1">{{ __('You') }}</flux:badge>@endif</flux:table.cell>
                    <flux:table.cell>{{ $user->username }}</flux:table.cell>
                    <flux:table.cell>{{ $user->role->label() }}</flux:table.cell>
                    <flux:table.cell>
                        <flux:badge size="sm" :color="$user->is_active ? 'green' : 'zinc'">{{ $user->is_active ? __('Active') : __('Switched off') }}</flux:badge>
                    </flux:table.cell>
                    <flux:table.cell align="end">
                        <flux:button variant="ghost" size="sm" icon="pencil-square" wire:click="edit({{ $user->id }})" :aria-label="__('Edit')" />
                    </flux:table.cell>
                </flux:table.row>
            @endforeach
        </flux:table.rows>
    </flux:table>

    <flux:modal name="user" class="w-full max-w-lg">
        <form wire:submit="save" class="space-y-5">
            <flux:heading size="lg">{{ $editingId ? __('Edit account') : __('New account') }}</flux:heading>
            <fieldset @disabled(\App\Support\Demo::enabled()) class="min-w-0 space-y-5">
                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:input wire:model="name" :label="__('Name')" required />
                    <flux:input wire:model="username" :label="__('Username')" autocapitalize="none" required />
                    <flux:input wire:model="email" type="email" :label="__('Email (optional)')" />
                    <flux:input wire:model="phone" type="tel" :label="__('Phone (optional)')" />
                </div>
                <flux:select wire:model="role" :label="__('Role')">
                    @foreach (\App\Enums\Role::cases() as $option)
                        @if ($option !== \App\Enums\Role::Owner || auth()->user()->role === \App\Enums\Role::Owner)
                            <flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>
                        @endif
                    @endforeach
                </flux:select>
                <flux:switch wire:model="isActive" :label="__('Account is active')" :description="__('A switched-off account cannot log in.')" />
                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:input wire:model="password" type="password" :label="$editingId ? __('New password (optional)') : __('Password')" autocomplete="new-password" viewable />
                    <flux:input wire:model="password_confirmation" type="password" :label="__('Repeat password')" autocomplete="new-password" viewable />
                </div>
            </fieldset>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary" :disabled="\App\Support\Demo::enabled()">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
