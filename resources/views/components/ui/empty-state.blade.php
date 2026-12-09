@props([
    'heading',
    'icon' => 'inbox',
])

<div {{ $attributes->class('flex flex-col items-center px-6 py-12 text-center') }}>
    <div class="mb-4 flex size-20 items-center justify-center rounded-full bg-surface-selected">
        <flux:icon :name="$icon" class="size-9 text-ink-subdued" />
    </div>
    <h3 class="text-sm font-semibold text-ink">{{ $heading }}</h3>
    @if ($slot->isNotEmpty())
        <p class="mt-1 max-w-md text-sm text-ink-subdued">{{ $slot }}</p>
    @endif
    @isset($actions)
        <div class="mt-4 flex items-center gap-2">{{ $actions }}</div>
    @endisset
</div>
