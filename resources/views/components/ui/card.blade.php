@props([
    'title' => null,
    'padding' => true,
    'clip' => true, // false: let dropdowns/comboboxes overflow the card
])

<section {{ $attributes->class(['rounded-[20px] bg-surface shadow-card', 'overflow-hidden' => $clip, 'relative z-10' => ! $clip]) }}>
    @if ($title || isset($actions))
        <header class="flex items-center justify-between gap-3 px-5 pt-5 {{ $padding ? '' : 'pb-3' }}">
            @if ($title)
                <h2 class="text-sm font-semibold text-ink">{{ $title }}</h2>
            @endif
            @isset($actions)
                <div class="flex items-center gap-2">{{ $actions }}</div>
            @endisset
        </header>
    @endif

    <div @class(['p-5' => $padding, 'pt-3' => $padding && ($title || isset($actions))])>
        {{ $slot }}
    </div>

    @isset($footer)
        <footer class="border-t border-line px-5 py-3">{{ $footer }}</footer>
    @endisset
</section>
