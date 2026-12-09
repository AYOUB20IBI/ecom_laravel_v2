{{-- Fiche produit · Galerie (images, flèches, miniatures). Inside x-data="productPage(...)"; vars: $product, $images, $first, $initialId, $similar. --}}
<div class="lg:sticky lg:top-28 lg:self-start">
    <div class="relative aspect-[4/5] overflow-hidden rounded-[var(--store-radius)] bg-black/[.04]">
        @forelse ($images as $i => $image)
            <img src="{{ $image->url() }}" alt="{{ $image->alt ?? $product->title }}"
                 x-show="image === {{ $i }}" @if($i > 0) x-cloak loading="lazy" @else fetchpriority="high" @endif
                 class="absolute inset-0 size-full object-cover">
        @empty
            <div class="flex size-full items-center justify-center text-black/20"><flux:icon.photo class="size-16" /></div>
        @endforelse
        @if ($images->count() > 1)
            <button type="button" @click="image = (image - 1 + {{ $images->count() }}) % {{ $images->count() }}" class="absolute left-3 top-1/2 -translate-y-1/2 rounded-full bg-white/90 p-2 shadow hover:bg-white" aria-label="Image précédente"><flux:icon.chevron-left class="size-5" /></button>
            <button type="button" @click="image = (image + 1) % {{ $images->count() }}" class="absolute right-3 top-1/2 -translate-y-1/2 rounded-full bg-white/90 p-2 shadow hover:bg-white" aria-label="Image suivante"><flux:icon.chevron-right class="size-5" /></button>
        @endif
    </div>
    @if ($images->count() > 1)
        <div class="mt-3 grid grid-cols-5 gap-2 sm:grid-cols-6">
            @foreach ($images as $i => $image)
                <button type="button" @click="image = {{ $i }}" class="aspect-square overflow-hidden rounded-lg ring-offset-2 transition" :class="image === {{ $i }} ? 'ring-2 ring-black' : 'opacity-70 hover:opacity-100'" aria-label="Voir l'image {{ $i + 1 }}">
                    <img src="{{ $image->url() }}" alt="" loading="lazy" class="size-full object-cover">
                </button>
            @endforeach
        </div>
    @endif
</div>
