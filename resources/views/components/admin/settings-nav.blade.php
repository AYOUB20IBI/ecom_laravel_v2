@php
    $links = [
        ['Général', 'admin.settings.general', 'building-storefront'],
        ['Utilisateurs et autorisations', 'admin.settings.users.index', 'users'],
        ['Paiements', 'admin.settings.payments', 'credit-card'],
        ['Expédition et livraison', 'admin.settings.shipping', 'truck'],
        ['Taxes', 'admin.settings.taxes', 'receipt-percent'],
        ['Notifications', 'admin.settings.notifications', 'bell'],
        ['Google, SEO et IA', 'admin.settings.google', 'magnifying-glass'],
        ['Champs méta', 'admin.settings.metafields.index', 'rectangle-stack'],
        ['Journal d\'activité', 'admin.settings.activity', 'clock'],
    ];
@endphp

<nav class="rounded-xl bg-surface p-1.5 shadow-card" aria-label="Paramètres">
    @foreach ($links as [$label, $route, $icon])
        @php $on = request()->routeIs(str_replace('.index', '', $route).'*'); @endphp
        @if (Route::has($route))
            <a href="{{ route($route) }}" wire:navigate
               @class(['flex items-center gap-2 rounded-lg px-2 py-1.5 text-sm font-medium', 'bg-surface-selected text-ink' => $on, 'text-ink-subdued hover:bg-surface-hover hover:text-ink' => ! $on])>
                <flux:icon :name="$icon" variant="micro" class="size-4" /> {{ $label }}
            </a>
        @else
            <span class="flex items-center gap-2 px-2 py-1.5 text-sm font-medium text-ink-disabled" title="Bientôt disponible">
                <flux:icon :name="$icon" variant="micro" class="size-4" /> {{ $label }}
            </span>
        @endif
    @endforeach
</nav>
