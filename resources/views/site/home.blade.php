<x-layouts::site :description="\App\Models\Setting::get('store.name').' — boutique en ligne'">
    @forelse ($sections as $section)
        @include('site.sections.'.$section['type'], ['s' => $section['settings'], 'section' => $section])
    @empty
        <section class="mx-auto max-w-3xl px-4 py-32 text-center">
            <h1 class="text-4xl font-bold tracking-tight">{{ \App\Models\Setting::get('store.name') }}</h1>
            <p class="mt-4 text-black/60">Notre boutique ouvre bientôt.</p>
        </section>
    @endforelse
</x-layouts::site>
