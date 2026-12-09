@php $list = collect($s['collection_ids'] ?? [])->map(fn ($id) => $collections[$id] ?? null)->filter(); @endphp

@if ($list->isNotEmpty())
    <section class="mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:py-20">
        @if (! empty($s['heading']))<h2 class="mb-8 text-2xl font-bold tracking-tight sm:text-3xl">{{ $s['heading'] }}</h2>@endif
        <div class="grid grid-cols-2 gap-4 md:grid-cols-3 md:gap-6">
            @foreach ($list as $collection)
                <a href="{{ route('collections.show', $collection->slug) }}" class="group relative block aspect-[4/5] overflow-hidden rounded-[var(--store-radius)] bg-black/5">
                    @if ($collection->imageUrl())
                        <img src="{{ $collection->imageUrl() }}" alt="" loading="lazy" class="absolute inset-0 size-full object-cover transition duration-500 group-hover:scale-105">
                    @endif
                    <div class="absolute inset-0 bg-gradient-to-t from-black/60 to-transparent"></div>
                    <div class="absolute inset-x-0 bottom-0 p-5 text-white">
                        <h3 class="text-xl font-semibold">{{ $collection->title }}</h3>
                        <p class="mt-1 flex items-center gap-1 text-sm text-white/80">{{ $collection->products_count }} produit(s) <flux:icon.arrow-right variant="micro" class="size-4 transition group-hover:translate-x-1" /></p>
                    </div>
                </a>
            @endforeach
        </div>
    </section>
@endif
