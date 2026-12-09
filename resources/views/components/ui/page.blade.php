{{-- Page wrapper (new Shopify admin): compact title bar — icon or back arrow + title — with actions on the right. --}}
@props([
    'title',
    'back' => null,
    'narrow' => false,
    'full' => false,
    'icon' => null,
])

@php
    // Section icon from the current route when none is given (Produits → tag, Commandes → inbox…)
    $icon ??= match (true) {
        request()->routeIs('admin.home') => 'home',
        request()->routeIs('admin.orders.*', 'admin.draft-orders.*') => 'inbox',
        request()->routeIs('admin.products.*', 'admin.collections.*', 'admin.inventory.*', 'admin.reviews.*', 'admin.scheduled-imports.*') => 'tag',
        request()->routeIs('admin.customers.*') => 'user',
        request()->routeIs('admin.discounts.*') => 'receipt-percent',
        request()->routeIs('admin.analytics.*') => 'chart-bar',
        request()->routeIs('admin.theme.*', 'admin.page-templates.*', 'admin.pages.*') => 'building-storefront',
        request()->routeIs('admin.settings.*') => 'cog-6-tooth',
        request()->routeIs('admin.metaobjects.*', 'admin.files.*', 'admin.blog.*', 'admin.menus.*', 'admin.redirects.*') => 'photo',
        default => null,
    };
@endphp

<div {{ $attributes->class(['mx-auto w-full px-4 pb-8 pt-3 sm:px-6', 'max-w-3xl' => $narrow, 'max-w-5xl' => ! $narrow && ! $full, 'max-w-[1400px]' => $full]) }}>
    <div class="mb-4 flex min-h-12 flex-wrap items-center justify-between gap-3">
        <div class="flex min-w-0 items-center gap-2">
            @if ($back)
                <a href="{{ $back }}" wire:navigate class="flex size-8 items-center justify-center rounded-full text-ink hover:bg-black/[.06]" aria-label="Retour">
                    <flux:icon.arrow-left variant="micro" class="size-5" />
                </a>
            @elseif ($icon)
                <flux:icon :name="$icon" variant="outline" class="size-5 shrink-0 text-ink" />
            @endif
            <h1 class="truncate text-base font-semibold text-ink">{{ $title }}</h1>
            @isset($badges)
                <div class="flex items-center gap-1.5">{{ $badges }}</div>
            @endisset
        </div>
        @isset($actions)
            <div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>
        @endisset
    </div>

    {{ $slot }}
</div>
