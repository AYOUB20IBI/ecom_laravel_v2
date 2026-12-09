@php use App\Support\Money; @endphp
<x-ui.page title="Accueil">
    <div class="space-y-4">
        @if ($canSales && $hasOrders)
            <div class="flex flex-wrap items-center justify-between gap-2">
                <x-admin.date-range :options="\App\Livewire\Admin\Home\Index::PERIODS" :period="$currentPeriod" :from="$from" :to="$to" :label="$rangeLabel" />
                <x-ui.button href="{{ url('/') }}" target="_blank" icon="eye">Voir la boutique</x-ui.button>
            </div>

            <div wire:loading.class="opacity-60" class="space-y-4 transition">
                <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
                    <x-ui.card :padding="false"><x-admin.stat-tile label="Ventes" :value="Money::format($stats['sales']['value'])" :change="$stats['sales']['change']" /></x-ui.card>
                    <x-ui.card :padding="false"><x-admin.stat-tile label="Commandes" :value="number_format($stats['orders']['value'], 0, ',', ' ')" :change="$stats['orders']['change']" /></x-ui.card>
                    <x-ui.card :padding="false"><x-admin.stat-tile label="Panier moyen" :value="Money::format($stats['average']['value'])" :change="$stats['average']['change']" /></x-ui.card>
                    <x-ui.card :padding="false"><x-admin.stat-tile label="Nouveaux clients" :value="number_format($stats['customers']['value'], 0, ',', ' ')" :change="$stats['customers']['change']" /></x-ui.card>
                </div>
                <x-ui.card>
                    <h2 class="mb-1 inline-block text-sm font-semibold underline decoration-[#b5b5b5] decoration-dotted underline-offset-4">Ventes {{ $bucket === 'hour' ? 'par heure' : 'par jour' }}</h2>
                    <p class="mb-3 text-2xl font-bold text-ink">{{ Money::format($stats['sales']['value']) }}</p>
                    <x-admin.sales-chart :points="$series" />
                </x-ui.card>
                <p class="-mt-2 px-1 text-xs text-ink-subdued">Variations comparées à la période précédente de même durée. Les commandes annulées et les remboursements sont exclus.</p>
            </div>
        @else
            <x-ui.card>
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h2 class="text-base font-semibold">Bonjour {{ auth()->user()->name }} 👋</h2>
                        <p class="mt-1 text-sm text-ink-subdued">Voici ce qu'il faut pour lancer {{ $store['name'] }}.</p>
                    </div>
                    <x-ui.button href="{{ url('/') }}" target="_blank" icon="eye">Voir la boutique</x-ui.button>
                </div>
            </x-ui.card>
        @endif

        @isset($todo)
            @php $tasks = array_filter([
                $todo['unfulfilled'] ? [$todo['unfulfilled'].' commande(s) à traiter', route('admin.orders.index', ['tab' => 'unfulfilled']), 'inbox'] : null,
                $todo['unpaid'] ? [$todo['unpaid'].' paiement(s) en attente', route('admin.orders.index', ['tab' => 'unpaid']), 'banknotes'] : null,
                ! empty($outOfStock) ? [$outOfStock.' variante(s) en rupture de stock', route('admin.inventory.index'), 'exclamation-triangle'] : null,
            ]); @endphp
            <x-ui.card title="À faire" :padding="false">
                @forelse ($tasks as [$label, $href, $icon])
                    <a href="{{ $href }}" wire:navigate class="flex items-center justify-between gap-3 border-t border-line px-4 py-3 text-sm font-medium first:border-t-0 hover:bg-surface-hover">
                        <span class="flex items-center gap-2"><flux:icon :name="$icon" variant="micro" class="size-4 text-ink-subdued" /> {{ $label }}</span>
                        <flux:icon.chevron-right variant="micro" class="size-4 text-ink-subdued" />
                    </a>
                @empty
                    <p class="flex items-center gap-2 px-4 pb-4 text-sm text-ink-subdued"><flux:icon.check-circle variant="micro" class="size-4 text-success-ink" /> Tout est à jour.</p>
                @endforelse
            </x-ui.card>
        @endisset

        <div class="grid gap-4 lg:grid-cols-2">
            @if (! empty($topProducts))
                <x-ui.card title="Produits les plus vendus" :padding="false">
                    <x-ui.table>
                        <x-slot:head><th>Produit</th><th class="text-right">Vendus</th><th class="text-right">Ventes</th></x-slot:head>
                        @foreach ($topProducts as $p)
                            <tr>
                                <td class="font-medium">{{ $p->title }}</td>
                                <td class="text-right">{{ $p->quantity }}</td>
                                <td class="whitespace-nowrap text-right">{{ Money::format($p->sales) }}</td>
                            </tr>
                        @endforeach
                    </x-ui.table>
                </x-ui.card>
            @endif

            @if (! empty($latestOrders) && $latestOrders->isNotEmpty())
                <x-ui.card title="Dernières commandes" :padding="false">
                    <x-slot:actions><x-ui.button variant="plain" href="{{ route('admin.orders.index') }}" wire:navigate>Tout voir</x-ui.button></x-slot:actions>
                    <x-ui.table>
                        @foreach ($latestOrders as $order)
                            <tr>
                                <td><a href="{{ route('admin.orders.show', $order) }}" wire:navigate class="font-semibold hover:underline">{{ $order->name() }}</a>
                                    <span class="block text-xs text-ink-subdued">{{ $order->customerName() }}</span></td>
                                <td><x-ui.badge :tone="$order->financial_status->tone()" dot>{{ $order->financial_status->label() }}</x-ui.badge></td>
                                <td class="whitespace-nowrap text-right">{{ Money::format($order->total) }}</td>
                            </tr>
                        @endforeach
                    </x-ui.table>
                </x-ui.card>
            @endif
        </div>

        @unless ($hasOrders)
            <x-ui.card title="Guide de configuration" :padding="false">
                @php
                    $steps = [
                        ['Renseigner les informations de la boutique', 'admin.settings.general', 'settings'],
                        ['Configurer l\'expédition', 'admin.settings.shipping', 'settings'],
                        ['Configurer les taxes', 'admin.settings.taxes', 'settings'],
                        ['Ajouter votre premier produit', 'admin.products.create', 'products'],
                        ['Créer un code promo', 'admin.discounts.create', 'discounts'],
                        ['Personnaliser la boutique en ligne', 'admin.theme.edit', 'content'],
                    ];
                @endphp
                <ul>
                    @foreach ($steps as [$label, $route, $can])
                        @continue(! auth()->user()->can($can))
                        <li class="flex items-center justify-between gap-3 border-t border-line px-4 py-3 first:border-t-0">
                            <span class="flex items-center gap-3 text-sm"><span class="size-5 rounded-full border-2 border-dashed border-ink-disabled"></span>{{ $label }}</span>
                            <x-ui.button size="sm" href="{{ route($route) }}" wire:navigate>Commencer</x-ui.button>
                        </li>
                    @endforeach
                </ul>
            </x-ui.card>
        @endunless
    </div>
</x-ui.page>
