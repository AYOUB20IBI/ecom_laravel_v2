<section class="mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:py-20">
    <div class="grid items-center gap-10 md:grid-cols-2 lg:gap-16">
        <div @class(['aspect-[4/3] overflow-hidden rounded-[var(--store-radius)] bg-black/5', 'md:order-2' => ($s['image_position'] ?? 'left') === 'right'])>
            @if ($s['image_path'])
                <img src="{{ Storage::url($s['image_path']) }}" alt="" loading="lazy" class="size-full object-cover">
            @endif
        </div>
        <div>
            @if (! empty($s['heading']))<h2 class="text-3xl font-bold tracking-tight sm:text-4xl">{{ $s['heading'] }}</h2>@endif
            @if (! empty($s['text']))<p class="mt-5 whitespace-pre-line text-lg leading-relaxed text-black/65">{{ $s['text'] }}</p>@endif
            @if (! empty($s['button_label']) && $url = \App\Models\Menu::safeUrl($s['button_url'] ?? null))
                <a href="{{ $url }}" class="mt-8 inline-flex rounded-full border border-current px-6 py-3 text-sm font-semibold transition hover:bg-black hover:text-white">{{ $s['button_label'] }}</a>
            @endif
        </div>
    </div>
</section>
