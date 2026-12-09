@props([
    'tone' => 'neutral', // neutral | success | info | attention | warning | critical
    'dot' => false,
    'strike' => false,
])

@php
    $tones = [
        'neutral' => 'bg-[#e3e3e3] text-[#303030]',
        'success' => 'bg-[#b4fed2] text-[#0c5132]',
        'info' => 'bg-[#e0f0ff] text-[#00527c]',
        'attention' => 'bg-[#ffef9d] text-[#4f4700]',
        'warning' => 'bg-[#ffd6a4] text-[#5e4200]',
        'critical' => 'bg-[#fedad9] text-[#8e0b21]',
    ];
    $dots = [
        'neutral' => 'border-[#616161]',
        'success' => 'border-[#0c5132] bg-[#0c5132]',
        'info' => 'border-[#00527c]',
        'attention' => 'border-[#4f4700]',
        'warning' => 'border-[#5e4200]',
        'critical' => 'border-[#8e0b21] bg-[#8e0b21]',
    ];
@endphp

<span {{ $attributes->class(['inline-flex items-center gap-1 whitespace-nowrap rounded-lg px-2 py-0.5 text-xs font-semibold leading-4', $tones[$tone] ?? $tones['neutral'], 'line-through' => $strike]) }}>
    @if ($dot)
        <span class="size-2 rounded-full border-[1.5px] {{ $dots[$tone] ?? $dots['neutral'] }}"></span>
    @endif
    {{ $slot }}
</span>
