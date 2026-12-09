@props(['variant' => 'primary'])

<button {{ $attributes->merge(['type' => 'submit'])->class([
    'inline-flex h-11 w-full items-center justify-center gap-2 rounded-xl text-sm font-semibold transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ink-link disabled:opacity-60',
    'bg-[#1a1a1a] text-white hover:bg-[#303030]' => $variant === 'primary',
    'bg-white text-ink ring-1 ring-[#d4d4d4] hover:bg-surface-hover' => $variant === 'secondary',
]) }}>{{ $slot }}</button>
