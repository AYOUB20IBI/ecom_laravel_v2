{{--
    Open with:  $dispatch('open-modal', 'name')  or  $this->dispatch('open-modal', name: 'name')
    Close with: $dispatch('close-modal', 'name') or  $this->dispatch('close-modal', name: 'name')
--}}
@props([
    'name',
    'title' => null,
    'size' => 'md', // sm | md | lg
])

@php
    $widths = ['sm' => 'max-w-sm', 'md' => 'max-w-lg', 'lg' => 'max-w-3xl'];
@endphp

<div x-data="{ show: false, name: @js($name) }"
     x-on:open-modal.window="(($event.detail?.name ?? $event.detail) === name) && (show = true)"
     x-on:close-modal.window="(($event.detail?.name ?? $event.detail) === name) && (show = false)"
     x-on:keydown.escape.window="show = false"
     x-show="show" x-cloak
     class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto px-4 py-16"
     role="dialog" aria-modal="true">
    <div x-show="show" x-transition.opacity class="fixed inset-0 bg-black/50" @click="show = false"></div>

    <div x-show="show" x-transition x-trap.noscroll="show"
         {{ $attributes->class(['relative w-full overflow-hidden rounded-[20px] bg-white shadow-popover', $widths[$size] ?? $widths['md']]) }}>
        <header class="flex items-center justify-between gap-4 border-b border-line px-5 py-3.5">
            <h2 class="text-sm font-semibold text-ink">{{ $title }}</h2>
            <button type="button" @click="show = false" class="rounded-full p-1 text-ink-subdued hover:bg-black/[.06]" aria-label="Fermer">
                <flux:icon.x-mark variant="micro" class="size-5" />
            </button>
        </header>

        <div class="p-5 text-sm text-ink">
            {{ $slot }}
        </div>

        @isset($footer)
            <footer class="flex justify-end gap-2 border-t border-line px-5 py-3">{{ $footer }}</footer>
        @endisset
    </div>
</div>
