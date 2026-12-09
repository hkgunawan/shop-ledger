<?php

use App\Concerns\ProfileValidationRules;
use App\Http\Middleware\SetLocale;
use App\Support\Demo;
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
        $this->locale = Demo::enabled() ? app()->getLocale() : ($user->locale ?? app()->getLocale());
    }

    /**
     * Update the profile information for the currently authenticated user.
     */
    public function updateProfileInformation(): void
    {
        $user = Auth::user();

        if (Demo::enabled()) {
            // Every visitor shares the demo logins: keep only the language,
            // and only for this visitor.
            $locale = $this->validate(['locale' => $this->profileRules($user->id)['locale']])['locale'];
            session()->put(SetLocale::DEMO_SESSION_KEY, $locale);
            app()->setLocale($locale);

            Flux::toast(variant: 'success', text: __('Language saved for this visit.'));

            $this->redirectRoute('profile.edit', navigate: true);

            return;
        }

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
        @demo
            <flux:callout icon="information-circle" class="mt-6" :text="__('Everyone shares the demo logins, so only the language is saved, and only for your visit.')" />
        @enddemo

        <form wire:submit="updateProfileInformation" class="my-6 w-full space-y-6">
            <flux:input :value="auth()->user()->username" :label="__('Username')" type="text" disabled />

            <flux:input wire:model="name" :label="__('Name')" type="text" required autofocus autocomplete="name" :disabled="\App\Support\Demo::enabled()" />

            <flux:input wire:model="email" :label="__('Email (optional)')" type="email" autocomplete="email" :disabled="\App\Support\Demo::enabled()" />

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
