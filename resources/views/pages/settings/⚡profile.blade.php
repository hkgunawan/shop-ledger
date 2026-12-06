<?php

use App\Concerns\ProfileValidationRules;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Profile settings')] class extends Component {
    use ProfileValidationRules;

    public string $name = '';
    public string $email = '';
    public string $locale = 'en';

    /**
     * Mount the component.
     */
    public function mount(): void
    {
        $user = Auth::user();

        $this->name = $user->name;
        $this->email = (string) $user->email;
        $this->locale = $user->locale ?? app()->getLocale();
    }

    /**
     * Update the profile information for the currently authenticated user.
     */
    public function updateProfileInformation(): void
    {
        $user = Auth::user();

        $this->email = Str::lower(trim($this->email));

        $validated = $this->validate($this->profileRules($user->id));

        $user->name = $validated['name'];
        $user->email = $validated['email'] === '' ? null : $validated['email'];
        $user->locale = $validated['locale'];
        $user->save();

        app()->setLocale($user->locale);

        Flux::toast(variant: 'success', text: __('Profile updated.'));

        $this->redirectRoute('profile.edit', navigate: true);
    }
}; ?>

<section class="w-full">
    @include('partials.settings-heading')

    <flux:heading level="2" class="sr-only">{{ __('Profile settings') }}</flux:heading>

    <x-pages::settings.layout :heading="__('Profile')" :subheading="__('Your name, email address and language')">
        <form wire:submit="updateProfileInformation" class="my-6 w-full space-y-6">
            <flux:input :value="auth()->user()->username" :label="__('Username')" type="text" disabled />

            <flux:input wire:model="name" :label="__('Name')" type="text" required autofocus autocomplete="name" />

            <flux:input wire:model="email" :label="__('Email (optional)')" type="email" autocomplete="email" />

            <flux:select wire:model="locale" :label="__('Language')">
                <flux:select.option value="en">English</flux:select.option>
                <flux:select.option value="id">Bahasa Indonesia</flux:select.option>
            </flux:select>

            <div class="flex items-center gap-4">
                <flux:button variant="primary" type="submit" data-test="update-profile-button">
                    {{ __('Save') }}
                </flux:button>
            </div>
        </form>
    </x-pages::settings.layout>
</section>
