@props([
    'variant' => 'secondary', // primary | secondary | tertiary | plain | critical
    'size' => 'md',           // sm | md | lg
    'href' => null,
    'icon' => null,
    'iconTrailing' => null,
    'type' => 'button',
    'loading' => null,        // wire:target to show a spinner for
    'disabled' => false,
])

@php
    $base = 'relative inline-flex items-center justify-center gap-1.5 whitespace-nowrap rounded-full font-semibold transition select-none focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-ink-link disabled:cursor-not-allowed disabled:opacity-50';
    $sizes = [
        'sm' => 'h-7 px-2.5 text-sm',
        'md' => 'h-9 px-3.5 text-sm',
        'lg' => 'h-10 px-5 text-sm',
    ];
    $variants = [
        'primary' => 'bg-[#1a1a1a] text-white shadow-btn-primary hover:bg-black active:bg-[#303030]',
        'secondary' => 'bg-white text-ink shadow-btn hover:bg-surface-hover active:bg-surface-selected',
        'tertiary' => 'bg-transparent text-ink hover:bg-black/[.06] active:bg-black/10',
        'plain' => 'h-auto! px-0! bg-transparent text-ink-link hover:underline font-medium',
        'critical' => 'bg-[#e51c00] text-white shadow-btn-primary hover:bg-[#c70a24]',
    ];
    $classes = $base.' '.($sizes[$size] ?? $sizes['md']).' '.($variants[$variant] ?? $variants['secondary']);
    $iconClass = $size === 'sm' ? 'size-4' : 'size-[18px]';
@endphp

@if ($href && ! $disabled)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>
        @if ($icon) <flux:icon :name="$icon" variant="micro" class="{{ $iconClass }}" /> @endif
        {{ $slot }}
        @if ($iconTrailing) <flux:icon :name="$iconTrailing" variant="micro" class="{{ $iconClass }}" /> @endif
    </a>
@else
    <button type="{{ $type }}" @disabled($disabled) @if($loading) wire:loading.attr="disabled" wire:target="{{ $loading }}" @endif {{ $attributes->class($classes) }}>
        @if ($loading)
            <span wire:loading.flex wire:target="{{ $loading }}" class="absolute inset-0 hidden items-center justify-center">
                <svg class="size-4 animate-spin" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity=".25" stroke-width="3"/><path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
            </span>
        @endif
        <span @if($loading) wire:loading.class="invisible" wire:target="{{ $loading }}" @endif class="inline-flex items-center gap-1.5">
            @if ($icon) <flux:icon :name="$icon" variant="micro" class="{{ $iconClass }}" /> @endif
            {{ $slot }}
            @if ($iconTrailing) <flux:icon :name="$iconTrailing" variant="micro" class="{{ $iconClass }}" /> @endif
        </span>
    </button>
@endif
