<x-admin.settings-shell title="Expédition et livraison">
    <x-ui.card title="Zones d'expédition">
        <x-slot:actions>
            <x-ui.button size="sm" icon="plus" wire:click="editZone">Créer une zone</x-ui.button>
        </x-slot:actions>

        <p class="mb-3 text-sm text-ink-subdued">Le tarif le moins cher applicable (selon le sous-total et le poids) est proposé au client. Une zone qui liste la ville du client est prioritaire.</p>

        @forelse ($zones as $zone)
            <div wire:key="zone-{{ $zone->id }}" class="mb-3 rounded-xl border border-line last:mb-0">
                <div class="flex items-start justify-between gap-3 border-b border-line px-4 py-3">
                    <div class="min-w-0">
                        <p class="flex items-center gap-2 text-sm font-semibold"><flux:icon.globe-europe-africa variant="micro" class="size-4 text-ink-subdued" /> {{ $zone->name }}</p>
                        <p class="mt-0.5 text-sm text-ink-subdued">
                            {{ implode(', ', $zone->countries) }}
                            · {{ empty($zone->cities) ? 'Toutes les villes' : count($zone->cities).' ville(s) : '.Str::limit(implode(', ', $zone->cities), 80) }}
                        </p>
                    </div>
                    <x-ui.dropdown>
                        <x-slot:trigger><x-ui.button size="sm" variant="tertiary" icon="ellipsis-horizontal" aria-label="Actions" /></x-slot:trigger>
                        <x-ui.dropdown.item icon="pencil" wire:click="editZone({{ $zone->id }})">Modifier la zone</x-ui.dropdown.item>
                        <x-ui.dropdown.item icon="trash" danger wire:click="deleteZone({{ $zone->id }})" wire:confirm="Supprimer la zone « {{ $zone->name }} » et ses tarifs ?">Supprimer</x-ui.dropdown.item>
                    </x-ui.dropdown>
                </div>
                <x-ui.table>
                    <x-slot:head><th>Tarif</th><th>Conditions</th><th class="text-right">Prix</th><th class="w-20"></th></x-slot:head>
                    @forelse ($zone->rates as $rate)
                        <tr wire:key="rate-{{ $rate->id }}">
                            <td class="font-medium">{{ $rate->name }}</td>
                            <td class="text-ink-subdued">
                                @php
                                    $conds = array_filter([
                                        $rate->min_subtotal !== null ? 'À partir de '.\App\Support\Money::format($rate->min_subtotal) : null,
                                        $rate->max_weight_grams !== null ? 'Jusqu\'à '.number_format($rate->max_weight_grams, 0, ',', ' ').' g' : null,
                                    ]);
                                @endphp
                                {{ $conds ? implode(' · ', $conds) : '—' }}
                            </td>
                            <td class="text-right">{{ $rate->price === 0 ? 'Gratuit' : \App\Support\Money::format($rate->price) }}</td>
                            <td class="text-right whitespace-nowrap">
                                <button type="button" class="rounded-lg p-1 text-ink-subdued hover:bg-black/5" wire:click="editRate({{ $zone->id }}, {{ $rate->id }})" aria-label="Modifier"><flux:icon.pencil variant="micro" class="size-4" /></button>
                                <button type="button" class="rounded-lg p-1 text-ink-subdued hover:bg-black/5" wire:click="deleteRate({{ $rate->id }})" wire:confirm="Supprimer ce tarif ?" aria-label="Supprimer"><flux:icon.trash variant="micro" class="size-4" /></button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-ink-subdued">Aucun tarif : les clients de cette zone ne peuvent pas commander.</td></tr>
                    @endforelse
                </x-ui.table>
                <div class="border-t border-line px-4 py-2">
                    <x-ui.button variant="plain" wire:click="editRate({{ $zone->id }})">+ Ajouter un tarif</x-ui.button>
                </div>
            </div>
        @empty
            <x-ui.empty-state heading="Aucune zone d'expédition" icon="truck">Créez une zone (ex. : Maroc) et ajoutez-y un tarif de livraison.</x-ui.empty-state>
        @endforelse
    </x-ui.card>

    <x-ui.modal name="zone" :title="$zoneId ? 'Modifier la zone' : 'Créer une zone'">
        <form wire:submit="saveZone" class="space-y-4">
            <x-ui.input label="Nom de la zone" wire:model="zoneName" placeholder="Maroc" maxlength="120" />
            <x-ui.input label="Pays (codes à 2 lettres)" wire:model="zoneCountries" placeholder="MA" help="Séparés par des virgules, ex. : MA, FR" maxlength="500" />
            <x-ui.input label="Villes (facultatif)" wire:model="zoneCities" multiline rows="3" placeholder="Casablanca, Rabat, Marrakech" help="Laissez vide pour couvrir toutes les villes de ces pays." />
        </form>
        <x-slot:footer>
            <x-ui.button x-on:click="$dispatch('close-modal', 'zone')">Annuler</x-ui.button>
            <x-ui.button variant="primary" wire:click="saveZone" loading="saveZone">Enregistrer</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    <x-ui.modal name="rate" :title="$rateId ? 'Modifier le tarif' : 'Ajouter un tarif'">
        <form wire:submit="saveRate" class="space-y-4">
            <x-ui.input label="Nom affiché au client" wire:model="rateName" placeholder="Livraison standard" maxlength="120" />
            <x-ui.input label="Prix" wire:model="ratePrice" suffix="MAD" inputmode="decimal" help="0 = gratuit" />
            <div class="grid gap-4 sm:grid-cols-2">
                <x-ui.input label="Sous-total minimum" wire:model="rateMinSubtotal" suffix="MAD" inputmode="decimal" help="Facultatif" />
                <x-ui.input label="Poids maximum" wire:model="rateMaxWeight" suffix="g" inputmode="numeric" help="Facultatif" />
            </div>
        </form>
        <x-slot:footer>
            <x-ui.button x-on:click="$dispatch('close-modal', 'rate')">Annuler</x-ui.button>
            <x-ui.button variant="primary" wire:click="saveRate" loading="saveRate">Enregistrer</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</x-admin.settings-shell>
