@props([
    'label' => null,
    'help' => null,
    'type' => 'text',
    'prefix' => null,
    'suffix' => null,
    'multiline' => false,
    'rows' => 4,
    'error' => null,
    'labelHidden' => false,
    'search' => false, // pill with a magnifier (list search bars)
])

@php
    $model = $attributes->whereStartsWith('wire:model')->first();
    $name = $attributes->get('name', $model);
    $id = $attributes->get('id', $name ? 'f-'.str_replace('.', '-', $name) : 'f-'.uniqid());
    $message = $error ?? ($name ? $errors->first($name) : null);
    $fieldClass = 'w-full bg-transparent py-2 text-sm text-ink outline-none placeholder:text-ink-disabled';
@endphp

<div {{ $attributes->only('class')->class('space-y-1') }}>
    @if ($label)
        <label for="{{ $id }}" @class(['block text-sm text-ink', 'sr-only' => $labelHidden])>{{ $label }}</label>
    @endif

    <div @class([
        'field-box flex items-center gap-2 px-3',
        'rounded-full!' => $search,
        'border-critical! bg-critical-bg/30' => $message,
    ])>
        @if ($search)
            <flux:icon.magnifying-glass variant="micro" class="size-4 shrink-0 text-ink-subdued" />
        @endif
        @if ($prefix)
            <span class="shrink-0 text-sm text-ink-subdued">{{ $prefix }}</span>
        @endif

        @if ($multiline)
            <textarea id="{{ $id }}" rows="{{ $rows }}" @if($message) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif {{ $attributes->except('class')->class($fieldClass.' resize-y') }}></textarea>
        @else
            <input id="{{ $id }}" type="{{ $type }}" @if($message) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif {{ $attributes->except('class')->class($fieldClass) }} />
        @endif

        @if ($suffix)
            <span class="shrink-0 text-sm text-ink-subdued">{{ $suffix }}</span>
        @endif
    </div>

    @if ($message)
        <p id="{{ $id }}-error" class="flex items-center gap-1 text-sm text-critical-ink">
            <flux:icon.exclamation-circle variant="micro" class="size-4" /> {{ $message }}
        </p>
    @elseif ($help)
        <p class="text-sm text-ink-subdued">{{ $help }}</p>
    @endif
</div>
