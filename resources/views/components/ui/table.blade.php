{{--
    <x-ui.table>
        <x-slot:head><th>…</th></x-slot:head>
        <tr>…</tr>
    </x-ui.table>
--}}
@props(['sort' => null]) {{-- sort: Livewire method for wire:sort on rows --}}

{{-- New Shopify look: rounded grey header row, hairline row separators. --}}
<div {{ $attributes->class('overflow-x-auto overscroll-x-contain px-2 pb-1') }}>
    <table class="w-full border-separate border-spacing-0 text-left text-sm text-ink [&_td]:border-b [&_td]:border-line [&_td]:px-3 [&_td]:py-2.5 [&_td]:align-middle [&_tbody_tr:last-child_td]:border-b-0 [&_th]:whitespace-nowrap [&_th]:bg-[#f3f3f3] [&_th]:px-3 [&_th]:py-2 [&_th]:text-sm [&_th]:font-medium [&_th]:text-ink-subdued [&_th:first-child]:rounded-l-xl [&_th:last-child]:rounded-r-xl [&_tbody_tr:hover_td]:bg-surface-hover max-sm:[&_td]:whitespace-nowrap">
        @isset($head)
            <thead><tr>{{ $head }}</tr></thead>
        @endisset
        <tbody @if ($sort) wire:sort="{{ $sort }}" @endif>
            {{ $slot }}
        </tbody>
    </table>
</div>
