@props(['price', 'compare' => null, 'from' => false])

<span {{ $attributes->class('inline-flex flex-wrap items-baseline gap-x-2') }}>
    @if ($compare && $compare > $price)
        <span class="font-semibold text-[var(--store-accent)]">{{ $from ? 'À partir de ' : '' }}{{ \App\Support\Money::format($price) }}</span>
        <s class="text-sm text-black/45">{{ \App\Support\Money::format($compare) }}</s>
    @else
        <span class="font-semibold">{{ $from ? 'À partir de ' : '' }}{{ \App\Support\Money::format($price) }}</span>
    @endif
</span>
