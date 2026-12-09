{{--
    Search + filters of a list. On phones the filters fold behind a « Filtres » button (with the number
    of active ones); from sm they sit on the same line as the search.
    <x-admin.filter-bar :active="2">
        <x-slot:search><x-ui.input … search /></x-slot:search>
        <x-ui.select … chip class="w-[calc(50%-0.25rem)] sm:w-44" />
    </x-admin.filter-bar>
--}}
@props(['active' => 0])

<div {{ $attributes->class('border-b border-line px-3 py-2') }} x-data="{ filters: @js($active > 0) }">
    <div class="flex flex-wrap items-center gap-2">
        <div class="min-w-0 flex-1 sm:min-w-48">{{ $search }}</div>
        <button type="button" @click="filters = !filters" :aria-expanded="filters"
                class="relative flex h-9 shrink-0 items-center gap-1.5 rounded-lg border border-line bg-white px-2.5 text-sm font-medium text-ink sm:hidden"
                :class="filters && 'bg-surface-selected'">
            <flux:icon.adjustments-horizontal variant="micro" class="size-4" />
            Filtres
            @if ($active)
                <span class="flex h-4 min-w-4 items-center justify-center rounded-full bg-ink px-1 text-[10px] font-semibold leading-none text-white">{{ $active }}</span>
            @endif
        </button>
        <div class="hidden basis-full flex-wrap items-center gap-2 sm:flex sm:basis-auto" :class="filters && '!flex'">
            {{ $slot }}
        </div>
    </div>
</div>
