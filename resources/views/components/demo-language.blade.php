{{-- In the demo, each visitor picks a language for their own visit (the logins are shared). --}}
<div class="flex items-center gap-3">
    @foreach (['en' => 'English', 'id' => 'Bahasa Indonesia'] as $code => $language)
        <form method="POST" action="{{ route('demo.locale', $code) }}">
            @csrf
            <button
                type="submit"
                @class(['underline-offset-4 hover:underline', 'font-semibold underline' => app()->getLocale() === $code])
                @if (app()->getLocale() === $code) aria-current="true" @endif
            >{{ $language }}</button>
        </form>
    @endforeach
</div>
