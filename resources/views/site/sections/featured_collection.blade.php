@php
    $items = $products[$section['id']] ?? collect();
    $collection = isset($s['collection_id']) ? ($collections[$s['collection_id']] ?? null) : null;
    $link = $collection ? route('collections.show', $collection->slug) : route('collections.show', 'all');
@endphp

@if ($items->isNotEmpty())
    <section class="mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:py-20">
        <div class="mb-8 flex items-end justify-between gap-4">
            @if (! empty($s['heading']))<h2 class="text-2xl font-bold tracking-tight sm:text-3xl">{{ $s['heading'] }}</h2>@endif
            <a href="{{ $link }}" class="shrink-0 text-sm font-medium underline underline-offset-4 hover:opacity-70">Tout voir</a>
        </div>
        <div class="grid grid-cols-2 gap-x-4 gap-y-10 md:grid-cols-4 md:gap-x-6">
            @foreach ($items as $product)
                <x-site.product-card :product="$product" />
            @endforeach
        </div>
    </section>
@endif
