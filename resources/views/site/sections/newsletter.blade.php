<section class="px-4 py-16 sm:px-6 lg:py-20">
    <div class="mx-auto max-w-4xl rounded-[calc(var(--store-radius)*1.5)] bg-[color-mix(in_srgb,var(--store-primary)_6%,white)] px-6 py-14 text-center sm:px-12">
        @if (! empty($s['heading']))<h2 class="text-2xl font-bold tracking-tight sm:text-3xl">{{ $s['heading'] }}</h2>@endif
        @if (! empty($s['text']))<p class="mx-auto mt-3 max-w-lg text-black/60">{{ $s['text'] }}</p>@endif
        @if (Route::has('newsletter.subscribe'))
            <form method="POST" action="{{ route('newsletter.subscribe') }}" class="mx-auto mt-8 flex max-w-md gap-2">
                @csrf
                <label for="nl-{{ $section['id'] }}" class="sr-only">Adresse e-mail</label>
                <input id="nl-{{ $section['id'] }}" type="email" name="email" required maxlength="190" placeholder="Votre e-mail"
                       class="h-12 flex-1 rounded-full border border-black/15 bg-white px-5 text-sm outline-none focus:border-black">
                <button class="h-12 rounded-full bg-[var(--store-primary)] px-6 text-sm font-semibold text-white hover:opacity-90">S'inscrire</button>
            </form>
        @endif
    </div>
</section>
