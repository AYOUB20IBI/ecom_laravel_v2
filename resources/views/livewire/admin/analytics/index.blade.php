@php use App\Support\Money; @endphp
<x-ui.page title="Analyse" full>
    <x-slot:actions>
        <x-admin.export-button />
    </x-slot:actions>

    <div class="mb-4"><x-admin.date-range :options="\App\Support\SalesStats::PERIODS" :period="$currentPeriod" :from="$from" :to="$to" :label="$rangeLabel" /></div>

    <div wire:loading.class="opacity-60" class="space-y-4 transition">
        <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
            <x-ui.card :padding="false"><x-admin.stat-tile label="Ventes nettes" :value="Money::format($stats['sales']['value'])" :change="$stats['sales']['change']" /></x-ui.card>
            <x-ui.card :padding="false"><x-admin.stat-tile label="Commandes" :value="number_format($stats['orders']['value'], 0, ',', ' ')" :change="$stats['orders']['change']" /></x-ui.card>
            <x-ui.card :padding="false"><x-admin.stat-tile label="Panier moyen" :value="Money::format($stats['average']['value'])" :change="$stats['average']['change']" /></x-ui.card>
            <x-ui.card :padding="false"><x-admin.stat-tile label="Nouveaux clients" :value="number_format($stats['customers']['value'], 0, ',', ' ')" :change="$stats['customers']['change']" /></x-ui.card>
        </div>
        <x-ui.card>
            <h2 class="mb-1 inline-block text-sm font-semibold underline decoration-[#b5b5b5] decoration-dotted underline-offset-4">Ventes {{ $bucket === 'hour' ? 'par heure' : 'par jour' }}</h2>
            <p class="mb-3 text-2xl font-bold text-ink">{{ Money::format($stats['sales']['value']) }}</p>
            <x-admin.sales-chart :points="$series" />
        </x-ui.card>

        <div class="grid gap-4 xl:grid-cols-2">
            <x-ui.card title="Ventes par produit" :padding="false">
                @if (empty($products))
                    <p class="px-4 pb-4 text-sm text-ink-subdued">Aucune vente sur cette période.</p>
                @else
                    <x-ui.table>
                        <x-slot:head><th>Produit</th><th class="text-right">Quantité</th><th class="text-right">Ventes brutes</th></x-slot:head>
                        @foreach ($products as $p)
                            <tr><td class="font-medium">{{ $p->title }}</td><td class="text-right">{{ $p->quantity }}</td><td class="whitespace-nowrap text-right">{{ Money::format($p->sales) }}</td></tr>
                        @endforeach
                    </x-ui.table>
                @endif
            </x-ui.card>

            <x-ui.card title="Ventes par collection" :padding="false">
                @if (empty($collections))
                    <p class="px-4 pb-4 text-sm text-ink-subdued">Aucune vente rattachée à une collection.</p>
                @else
                    <x-ui.table>
                        <x-slot:head><th>Collection</th><th class="text-right">Quantité</th><th class="text-right">Ventes brutes</th></x-slot:head>
                        @foreach ($collections as $c)
                            <tr><td class="font-medium">{{ $c->title }}</td><td class="text-right">{{ $c->quantity }}</td><td class="whitespace-nowrap text-right">{{ Money::format($c->sales) }}</td></tr>
                        @endforeach
                    </x-ui.table>
                @endif
            </x-ui.card>

            <x-ui.card title="Ventes par code promo" :padding="false">
                @if (empty($discounts))
                    <p class="px-4 pb-4 text-sm text-ink-subdued">Aucun code promo utilisé sur cette période.</p>
                @else
                    <x-ui.table>
                        <x-slot:head><th>Code</th><th class="text-right">Commandes</th><th class="text-right">Remises accordées</th><th class="text-right">Ventes nettes</th></x-slot:head>
                        @foreach ($discounts as $d)
                            <tr><td class="font-medium">{{ $d->code }}</td><td class="text-right">{{ $d->orders }}</td><td class="whitespace-nowrap text-right">{{ Money::format($d->discount) }}</td><td class="whitespace-nowrap text-right">{{ Money::format($d->sales) }}</td></tr>
                        @endforeach
                    </x-ui.table>
                @endif
            </x-ui.card>

            <x-ui.card title="Stock faible (≤ 5)" :padding="false">
                @if ($lowStock->isEmpty())
                    <p class="px-4 pb-4 text-sm text-ink-subdued">Aucune variante en stock faible.</p>
                @else
                    <x-ui.table>
                        <x-slot:head><th>Produit</th><th>SKU</th><th class="text-right">Stock</th></x-slot:head>
                        @foreach ($lowStock as $v)
                            <tr>
                                <td>
                                    @can('products')
                                        <a href="{{ route('admin.products.edit', $v->product_id) }}" wire:navigate class="font-medium hover:underline">{{ $v->product?->title }}</a>
                                    @else
                                        {{ $v->product?->title }}
                                    @endcan
                                    @if ($v->title())<span class="block text-xs text-ink-subdued">{{ $v->title() }}</span>@endif
                                </td>
                                <td class="text-ink-subdued">{{ $v->sku }}</td>
                                <td @class(['text-right font-medium', 'text-critical-ink' => $v->stock <= 0])>{{ $v->stock }}</td>
                            </tr>
                        @endforeach
                    </x-ui.table>
                @endif
            </x-ui.card>
        </div>
    </div>
</x-ui.page>
