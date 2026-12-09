<section class="relative isolate overflow-hidden {{ $s['image_path'] ? 'min-h-[70vh]' : 'bg-[color-mix(in_srgb,var(--store-primary)_6%,white)]' }} flex items-center">
    @if ($s['image_path'])
        <img src="{{ Storage::url($s['image_path']) }}" alt="" fetchpriority="high" class="absolute inset-0 -z-10 size-full object-cover">
        <div class="absolute inset-0 -z-10 bg-gradient-to-t from-black/60 via-black/20 to-black/10"></div>
    @endif
    <div class="mx-auto w-full max-w-7xl px-4 py-28 sm:px-6 lg:py-36">
        <div class="max-w-2xl {{ $s['image_path'] ? 'text-white' : '' }}">
            @if (! empty($s['heading']))
                <h1 class="text-4xl font-bold leading-[1.05] tracking-tight sm:text-6xl">{{ $s['heading'] }}</h1>
            @endif
            @if (! empty($s['text']))
                <p class="mt-5 max-w-xl text-lg {{ $s['image_path'] ? 'text-white/85' : 'text-black/60' }}">{{ $s['text'] }}</p>
            @endif
            @if (! empty($s['button_label']) && $url = \App\Models\Menu::safeUrl($s['button_url'] ?? null))
                <a href="{{ $url }}" class="mt-8 inline-flex items-center gap-2 rounded-full px-7 py-3.5 text-sm font-semibold transition {{ $s['image_path'] ? 'bg-white text-black hover:bg-white/90' : 'bg-[var(--store-primary)] text-white hover:opacity-90' }}">
                    {{ $s['button_label'] }} <flux:icon.arrow-right variant="micro" class="size-4" />
                </a>
            @endif
        </div>
    </div>
</section>
