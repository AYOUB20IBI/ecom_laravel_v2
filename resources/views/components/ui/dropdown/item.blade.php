@props(['href' => null, 'icon' => null, 'danger' => false])

@php $classes = 'flex w-full items-center gap-2 rounded-lg px-2 py-1.5 text-left text-sm '.($danger ? 'text-critical-ink hover:bg-critical-bg/60' : 'text-ink hover:bg-surface-hover'); @endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>
        @if ($icon)<flux:icon :name="$icon" variant="micro" class="size-4 opacity-70" />@endif {{ $slot }}
    </a>
@else
    <button type="button" {{ $attributes->class($classes) }}>
        @if ($icon)<flux:icon :name="$icon" variant="micro" class="size-4 opacity-70" />@endif {{ $slot }}
    </button>
@endif
