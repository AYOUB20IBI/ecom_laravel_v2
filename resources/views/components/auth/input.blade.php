{{-- Large Shopify sign-in text field (44px), with show/hide for passwords. --}}
@props(['label', 'name', 'type' => 'text'])

@php $message = $errors->first($name); @endphp

<div x-data="{ show: false }" class="space-y-1.5">
    <label for="{{ $name }}" class="block text-sm font-medium text-ink">{{ $label }}</label>
    <div @class([
        'flex h-11 items-center rounded-xl border bg-white px-3.5 transition focus-within:border-[#303030] focus-within:ring-2 focus-within:ring-[#303030]/15',
        'border-[#8a8a8a]' => ! $message,
        'border-critical' => $message,
    ])>
        <input id="{{ $name }}" name="{{ $name }}"
               @if ($type === 'password') :type="show ? 'text' : 'password'" @else type="{{ $type }}" @endif
               @if($message) aria-invalid="true" @endif
               {{ $attributes->class('h-full w-full bg-transparent text-sm text-ink outline-none placeholder:text-ink-disabled') }} />
        @if ($type === 'password')
            <button type="button" @click="show = !show" class="ml-2 text-ink-subdued hover:text-ink" :aria-label="show ? 'Masquer' : 'Afficher'">
                <flux:icon.eye x-show="!show" variant="mini" class="size-5" />
                <flux:icon.eye-slash x-show="show" x-cloak variant="mini" class="size-5" />
            </button>
        @endif
    </div>
    @if ($message)
        <p class="flex items-center gap-1 text-sm text-critical-ink"><flux:icon.exclamation-circle variant="micro" class="size-4" /> {{ $message }}</p>
    @endif
</div>
