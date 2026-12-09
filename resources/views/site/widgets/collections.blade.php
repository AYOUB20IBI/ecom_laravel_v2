@if ($collections->isNotEmpty())
    <div class="grid {{ $cols }} gap-4 md:gap-6">
        @foreach ($collections as $collection)
            <a href="{{ route('collections.show', $collection->slug) }}" class="group relative block aspect-[4/5] overflow-hidden rounded-[var(--store-radius)] bg-black/5">
                @if ($collection->imageUrl())
                    <img src="{{ $collection->imageUrl() }}" alt="" loading="lazy" class="absolute inset-0 size-full object-cover transition duration-500 group-hover:scale-105">
                @endif
                <div class="absolute inset-0 bg-gradient-to-t from-black/60 to-transparent"></div>
                <div class="absolute inset-x-0 bottom-0 p-5 text-white">
                    <h3 class="text-xl font-semibold">{{ $collection->title }}</h3>
                    <p class="mt-1 text-sm text-white/80">{{ $collection->products_count }} produit(s)</p>
                </div>
            </a>
        @endforeach
    </div>
@endif
