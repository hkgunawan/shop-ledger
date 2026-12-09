{{-- The public demo: one click signs in as one of the made-up shop's staff. --}}
<div
    class="flex flex-col gap-4 rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-950 dark:border-amber-400/30 dark:bg-amber-400/10 dark:text-amber-100"
    data-test="demo-logins"
>
    <div class="flex flex-wrap items-center justify-between gap-2">
        <p class="font-semibold">{{ __('Try the demo') }}</p>
        <x-demo-language />
    </div>

    <p>{{ __('A made-up farm-supply shop. Pick a role to sign in, no password needed.') }}</p>

    <div class="grid gap-2 sm:grid-cols-3">
        @foreach (array_keys(config('demo.logins')) as $role)
            <form method="POST" action="{{ route('demo.login', $role) }}">
                @csrf
                <flux:button type="submit" class="w-full" data-test="demo-login-{{ $role }}">
                    {{ \App\Enums\Role::from($role)->label() }}
                </flux:button>
            </form>
        @endforeach
    </div>

    <p class="text-xs">
        @if ($minutes = \App\Support\Demo::resetMinutes())
            {{ __('Changes are wiped every :minutes minutes.', ['minutes' => $minutes]) }}
        @endif
        {{ __('Each login also works with the password: :password', ['password' => config('demo.password')]) }}
    </p>
</div>
