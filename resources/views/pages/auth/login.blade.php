<x-layouts::auth :title="__('Log in')">
    <div class="flex flex-col gap-6">
        <x-auth-header :title="__('Log in to your account')" :description="__('Enter your username and password')" />

        @demo
            <x-demo-logins />
        @enddemo

        <!-- Session Status -->
        <x-auth-session-status class="text-center" :status="session('status')" />

        {{-- Shown by resources/js/app.js's reload after a page expired. --}}
        <div id="session-ended" hidden>
            <flux:callout icon="clock" color="amber" :text="__('You were signed out because the page was open a long time. Sign in again to carry on.')" />
        </div>
        <script>
            (() => {
                const key = 'shop-ledger.session-ended';

                if (Date.now() - Number(sessionStorage.getItem(key) || 0) < 120000) {
                    document.getElementById('session-ended').hidden = false;
                }

                sessionStorage.removeItem(key);
            })();
        </script>

        <x-passkey-verify />

        <form method="POST" action="{{ route('login.store') }}" class="flex flex-col gap-6">
            @csrf

            <flux:input
                name="username"
                :label="__('Username')"
                :value="old('username')"
                type="text"
                required
                autofocus
                autocomplete="username"
                autocapitalize="none"
            />

            <flux:input
                name="password"
                :label="__('Password')"
                type="password"
                required
                autocomplete="current-password"
                :placeholder="__('Password')"
                viewable
            />

            <flux:checkbox name="remember" :label="__('Remember me')" :checked="old('remember')" />

            <div class="flex items-center justify-end">
                <flux:button variant="primary" type="submit" class="w-full" data-test="login-button">
                    {{ __('Log in') }}
                </flux:button>
            </div>
        </form>

        <flux:text class="text-center text-sm">
            {{ __('Forgot your password? Ask the shop owner to set a new one.') }}
        </flux:text>
    </div>
</x-layouts::auth>
