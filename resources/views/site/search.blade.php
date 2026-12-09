<x-layouts::site :title="$q ? 'Recherche : '.$q : 'Recherche'">
    <div class="mx-auto max-w-7xl px-4 py-12 sm:px-6">
        <h1 class="text-center text-3xl font-bold tracking-tight sm:text-4xl">Recherche</h1>
        <form action="{{ route('search') }}" method="GET" class="mx-auto mt-8 flex max-w-xl gap-2" role="search">
            <input type="search" name="q" value="{{ $q }}" maxlength="100" placeholder="Rechercher des produits…" aria-label="Rechercher"
                   class="h-12 flex-1 rounded-full border border-black/15 bg-white px-5 outline-none focus:border-black">
            <button class="h-12 rounded-full bg-[var(--store-primary)] px-6 text-sm font-semibold text-white" aria-label="Lancer la recherche"><flux:icon.magnifying-glass class="size-5" /></button>
        </form>

        @if ($q !== '' && mb_strlen($q) < 2)
            <p class="mt-10 text-center text-black/60">Saisissez au moins 2 caractères.</p>
        @elseif ($products)
            <p class="mt-10 text-center text-sm text-black/60">{{ $products->total() }} résultat(s) pour « {{ $q }} »</p>

            @if ($pages->isNotEmpty())
                <div class="mx-auto mt-6 flex max-w-xl flex-wrap justify-center gap-2">
                    @foreach ($pages as $page)
                        <a href="{{ route('pages.show', $page->slug) }}" class="rounded-full border border-black/15 px-4 py-1.5 text-sm hover:border-black/40">{{ $page->title }}</a>
                    @endforeach
                </div>
            @endif

            @if ($products->isEmpty())
                <p class="mt-16 text-center text-lg">Aucun produit trouvé. Essayez un autre mot-clé.</p>
            @else
                <div class="mt-10 grid grid-cols-2 gap-x-4 gap-y-10 md:grid-cols-3 md:gap-x-6 lg:grid-cols-4">
                    @foreach ($products as $product)<x-site.product-card :product="$product" />@endforeach
                </div>
                <x-site.pagination :paginator="$products" />
            @endif
        @endif
    </div>
    @if ($q !== '' && mb_strlen($q) >= 2)
        <x-site.google-event name="search" :params="['search_term' => $q]" />
    @endif
</x-layouts::site>
