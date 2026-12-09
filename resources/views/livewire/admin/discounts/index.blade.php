<x-ui.page title="Remises" full>
    <x-slot:actions>
        <x-ui.dropdown>
            <x-slot:trigger><x-ui.button variant="primary" icon-trailing="chevron-down">Créer une remise</x-ui.button></x-slot:trigger>
            <x-ui.dropdown.item icon="receipt-percent" href="{{ route('admin.discounts.create', ['type' => 'percentage']) }}" wire:navigate>Remise sur les produits ou la commande</x-ui.dropdown.item>
            <x-ui.dropdown.item icon="gift" href="{{ route('admin.discounts.create', ['type' => 'buy_x_get_y']) }}" wire:navigate>Achetez X, obtenez Y</x-ui.dropdown.item>
            <x-ui.dropdown.item icon="truck" href="{{ route('admin.discounts.create', ['type' => 'free_shipping']) }}" wire:navigate>Livraison gratuite</x-ui.dropdown.item>
            <x-ui.dropdown.item icon="bolt" href="{{ route('admin.discounts.create', ['method' => 'automatic']) }}" wire:navigate>Remise automatique</x-ui.dropdown.item>
        </x-ui.dropdown>
    </x-slot:actions>

    @if (! $hasAny)
        <x-ui.card>
            <x-ui.empty-state heading="Gérez vos remises et promotions" icon="receipt-percent">
                Codes promo ou remises automatiques : pourcentage, montant fixe, « Achetez X, obtenez Y », livraison gratuite, sur toute la boutique ou des produits précis.
                <x-slot:actions><x-ui.button variant="primary" href="{{ route('admin.discounts.create') }}" wire:navigate>Créer une remise</x-ui.button></x-slot:actions>
            </x-ui.empty-state>
        </x-ui.card>
    @else
        <x-ui.card :padding="false">
            <div class="border-b border-line"><x-ui.tabs :tabs="\App\Livewire\Admin\Discounts\Index::TABS" model="tab" :current="$tab" /></div>
            <div class="border-b border-line px-3 py-2">
                <x-ui.input wire:model.live.debounce.400ms="search" placeholder="Rechercher un code ou un titre" label="Rechercher" label-hidden search maxlength="40" />
            </div>

            @if (count($selected))
                <div class="flex flex-wrap items-center gap-2 border-b border-line bg-surface-subdued px-3 py-2">
                    <span class="text-sm font-semibold">{{ count($selected) }} sélectionnée(s)</span>
                    <x-ui.button size="sm" wire:click="setActive(true)">Activer</x-ui.button>
                    <x-ui.button size="sm" wire:click="setActive(false)">Désactiver</x-ui.button>
                    <x-ui.button size="sm" variant="critical" x-on:click="$dispatch('open-modal', 'bulk-delete')">Supprimer</x-ui.button>
                </div>
            @endif

            @if ($discounts->isEmpty())
                <x-ui.empty-state heading="Aucune remise trouvée" icon="magnifying-glass">Essayez un autre onglet ou une autre recherche.</x-ui.empty-state>
            @else
                <x-ui.table>
                    <x-slot:head><th class="w-8"></th><th>Remise</th><th>Statut</th><th>Type</th><th>Utilisations</th><th>Dates</th></x-slot:head>
                    @foreach ($discounts as $discount)
                        <tr wire:key="d-{{ $discount->id }}">
                            <td><input type="checkbox" wire:model.live="selected" value="{{ $discount->id }}" class="size-4 cursor-pointer accent-[#303030]" aria-label="Sélectionner"></td>
                            <td>
                                <a href="{{ route('admin.discounts.edit', $discount) }}" wire:navigate class="font-semibold hover:underline">{{ $discount->name() }}</a>
                                @if ($discount->isAutomatic())<x-ui.badge tone="info" class="ml-1">Automatique</x-ui.badge>@endif
                                <span class="block text-xs text-ink-subdued">{{ $discount->summary() }}</span>
                            </td>
                            <td><x-ui.badge :tone="$discount->statusTone()">{{ $discount->statusLabel() }}</x-ui.badge></td>
                            <td class="text-ink-subdued">{{ $discount->type->label() }}</td>
                            <td class="text-ink-subdued">{{ $discount->used_count }}{{ $discount->usage_limit ? ' / '.$discount->usage_limit : '' }}</td>
                            <td class="whitespace-nowrap text-ink-subdued">
                                {{ $discount->starts_at ? $discount->starts_at->translatedFormat('j M Y') : 'Dès maintenant' }} → {{ $discount->ends_at ? $discount->ends_at->translatedFormat('j M Y') : 'sans fin' }}
                            </td>
                        </tr>
                    @endforeach
                </x-ui.table>
                @if ($discounts->hasPages())<div class="border-t border-line px-4 py-2">{{ $discounts->links() }}</div>@endif
            @endif
        </x-ui.card>
    @endif

    <x-ui.modal name="bulk-delete" title="Supprimer {{ count($selected) }} remise(s) ?" size="sm">
        Les codes ne pourront plus être utilisés. Les commandes passées ne sont pas modifiées.
        <x-slot:footer>
            <x-ui.button x-on:click="$dispatch('close-modal', 'bulk-delete')">Annuler</x-ui.button>
            <x-ui.button variant="critical" wire:click="deleteSelected" loading="deleteSelected">Supprimer</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</x-ui.page>
