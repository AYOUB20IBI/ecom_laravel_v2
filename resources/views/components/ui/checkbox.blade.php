@props([
    'label' => null,
    'help' => null,
])

@php
    $model = $attributes->whereStartsWith('wire:model')->first();
    $id = $attributes->get('id', 'cb-'.($model ? str_replace('.', '-', $model) : uniqid()).'-'.md5((string) $attributes->get('value')));
@endphp

<label for="{{ $id }}" {{ $attributes->only('class')->class('group flex cursor-pointer items-start gap-2') }}>
    <span class="relative mt-0.5 inline-flex size-4 shrink-0">
        <input type="checkbox" id="{{ $id }}" {{ $attributes->except('class') }}
               class="peer size-4 cursor-pointer appearance-none rounded-[5px] border border-[#8a8a8a] bg-white transition checked:border-[#1a1a1a] checked:bg-[#1a1a1a] indeterminate:border-[#1a1a1a] indeterminate:bg-[#1a1a1a] hover:border-[#616161] checked:hover:bg-black focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#1a1a1a] disabled:cursor-not-allowed disabled:opacity-50" />
        <svg class="pointer-events-none absolute inset-0 hidden size-4 text-white peer-checked:block" viewBox="0 0 16 16" fill="none"><path d="M4 8.5 6.8 11 12 5.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
    </span>
    @if ($label || $help)
        <span class="min-w-0">
            @if ($label)<span class="block text-sm text-ink">{{ $label }}</span>@endif
            @if ($help)<span class="block text-sm text-ink-subdued">{{ $help }}</span>@endif
        </span>
    @endif
</label>
