@if ($posts->isNotEmpty())
    <div class="grid {{ $cols }} gap-6">
        @foreach ($posts as $post)
            <a href="{{ url('/blog/'.$post->slug) }}" class="group block">
                <div class="aspect-[3/2] overflow-hidden rounded-[var(--store-radius)] bg-black/5">
                    @if ($post->imageUrl())<img src="{{ $post->imageUrl() }}" alt="" loading="lazy" class="size-full object-cover transition duration-500 group-hover:scale-105">@endif
                </div>
                <p class="mt-3 text-xs text-black/50">{{ $post->published_at?->translatedFormat('j F Y') }}</p>
                <h3 class="mt-1 text-lg font-semibold group-hover:underline">{{ $post->title }}</h3>
                @if ($post->excerpt)<p class="mt-1 line-clamp-2 text-sm text-black/60">{{ $post->excerpt }}</p>@endif
            </a>
        @endforeach
    </div>
@endif
