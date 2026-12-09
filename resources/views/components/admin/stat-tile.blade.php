@props(['label', 'value', 'change' => null])
<div {{ $attributes->class('px-5 py-4') }}>
    <p class="inline-block text-sm font-semibold text-ink underline decoration-[#b5b5b5] decoration-dotted underline-offset-4">{{ $label }}</p>
    <div class="mt-1 flex flex-wrap items-baseline gap-x-2">
        <span class="whitespace-nowrap text-base font-semibold text-ink">{{ $value }}</span>
        @if ($change !== null)
            <span @class(['inline-flex items-center gap-0.5 whitespace-nowrap text-xs font-medium', 'text-success-ink' => $change > 0, 'text-critical-ink' => $change < 0, 'text-ink-subdued' => $change === 0])>
                @if ($change > 0)<flux:icon.arrow-up-right variant="micro" class="size-3.5" />@elseif ($change < 0)<flux:icon.arrow-down-right variant="micro" class="size-3.5" />@endif
                {{ abs($change) }} %
            </span>
        @else
            <span class="text-xs text-ink-subdued">—</span>
        @endif
    </div>
</div>
