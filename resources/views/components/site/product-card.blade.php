@props(['product'])

@php
    $images = $product->images->sortBy('position')->values();
    $price = $product->minPriceCents();
    $compare = $product->compareAtCents();
    $onSale = $compare && $compare > $price;
@endphp

<a href="{{ route('products.show', $product->slug) }}" class="group block">
    <div class="relative aspect-[4/5] overflow-hidden rounded-[var(--store-radius)] bg-black/[.04]">
        @if ($images->isNotEmpty())
            <img src="{{ $images[0]->url() }}" alt="{{ $images[0]->alt ?? $product->title }}" loading="lazy" decoding="async"
                 class="absolute inset-0 size-full object-cover transition duration-500 group-hover:scale-[1.03] @if($images->count() > 1) group-hover:opacity-0 @endif">
            @if ($images->count() > 1)
                <img src="{{ $images[1]->url() }}" alt="" loading="lazy" decoding="async" class="absolute inset-0 size-full object-cover opacity-0 transition duration-500 group-hover:opacity-100">
            @endif
        @else
            <div class="flex size-full items-center justify-center text-black/20"><flux:icon.photo class="size-10" /></div>
        @endif

        <div class="absolute left-3 top-3 flex flex-col gap-1">
            @if (! $product->available)
                <span class="rounded-full bg-white px-2.5 py-1 text-[11px] font-semibold uppercase tracking-wide text-black/70 shadow-sm">Épuisé</span>
            @elseif ($onSale)
                <span class="rounded-full bg-[var(--store-accent)] px-2.5 py-1 text-[11px] font-semibold uppercase tracking-wide text-white">-{{ (int) round(($compare - $price) * 100 / $compare) }}%</span>
            @endif
        </div>
    </div>
    <div class="mt-3 space-y-1">
        @if ($product->vendor)<p class="text-[11px] uppercase tracking-[.14em] text-black/45">{{ $product->vendor }}</p>@endif
        <h3 class="line-clamp-2 text-[15px] leading-snug group-hover:underline group-hover:underline-offset-4">{{ $product->title }}</h3>
        <x-site.price :price="$price" :compare="$compare" class="text-[15px]" />
    </div>
</a>
