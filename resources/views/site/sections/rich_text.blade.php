<section class="mx-auto max-w-3xl px-4 py-16 text-center sm:px-6 lg:py-24">
    @if (! empty($s['heading']))<h2 class="text-3xl font-bold tracking-tight sm:text-4xl">{{ $s['heading'] }}</h2>@endif
    @if (! empty($s['text']))<p class="mt-5 whitespace-pre-line text-lg leading-relaxed text-black/65">{{ $s['text'] }}</p>@endif
</section>
