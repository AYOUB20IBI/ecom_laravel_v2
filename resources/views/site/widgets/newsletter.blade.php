{{-- Newsletter (constructeur). ce-news* classes let a template restyle it (e.g. the « Pied de page complet »). --}}
<div class="ce-news mx-auto max-w-4xl rounded-[calc(var(--store-radius)*1.5)] bg-[color-mix(in_srgb,var(--store-primary)_6%,white)] px-6 py-14 text-center sm:px-12">
    @if ($heading !== '')<h2 class="ce-news__title text-2xl font-bold tracking-tight sm:text-3xl">{{ $heading }}</h2>@endif
    @if ($text !== '')<p class="ce-news__text mx-auto mt-3 max-w-lg text-black/60">{{ $text }}</p>@endif
    @if (Route::has('newsletter.subscribe'))
        <form method="POST" action="{{ route('newsletter.subscribe') }}" class="ce-news__form mx-auto mt-8 flex max-w-md flex-col gap-2 sm:flex-row">
            @csrf
            <input type="email" name="email" required maxlength="190" placeholder="Votre adresse e-mail" aria-label="Adresse e-mail"
                   value="{{ old('email') }}"
                   class="ce-news__input h-12 flex-1 rounded-full border border-black/15 bg-white px-5 text-sm outline-none focus:border-black">
            <button class="ce-news__btn h-12 rounded-full bg-[var(--store-primary)] px-6 text-sm font-semibold text-white hover:opacity-90">S'inscrire</button>
        </form>
        @if (isset($errors) && $errors->has('email'))<p class="ce-news__error mt-2 text-sm text-red-600">{{ $errors->first('email') }}</p>@endif
    @endif
</div>
