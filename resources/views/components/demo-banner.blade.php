@demo
    <div
        class="mb-6 flex flex-wrap items-center justify-between gap-x-4 gap-y-2 rounded-lg border border-amber-300 bg-amber-50 px-4 py-2 text-sm text-amber-950 dark:border-amber-400/30 dark:bg-amber-400/10 dark:text-amber-100"
        data-test="demo-banner"
    >
        <p>
            {{ __('Demo shop with made-up data.') }}
            @if ($minutes = \App\Support\Demo::resetMinutes())
                {{ __('Changes are wiped every :minutes minutes.', ['minutes' => $minutes]) }}
            @endif
        </p>
        <x-demo-language />
    </div>
@enddemo
