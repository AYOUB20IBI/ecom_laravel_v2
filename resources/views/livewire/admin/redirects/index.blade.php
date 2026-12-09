<x-ui.page title="Redirections d'URL" full>
    <x-slot:actions>
        <x-ui.button variant="primary" wire:click="create">Créer une redirection</x-ui.button>
    </x-slot:actions>

    @if (! $hasAny)
        <x-ui.card>
            <x-ui.empty-state heading="Gardez vos anciens liens actifs" icon="arrow-uturn-right">
                Quand un client ouvre un lien qui n'existe plus (ancien site, produit renommé), il est envoyé vers la nouvelle page.
                Les produits, collections, pages et articles renommés sont redirigés automatiquement.
                <x-slot:actions><x-ui.button variant="primary" wire:click="create">Créer une redirection</x-ui.button></x-slot:actions>
            </x-ui.empty-state>
        </x-ui.card>
    @else
        <x-ui.card :padding="false">
            <div class="border-b border-line px-3 py-2">
                <x-ui.input wire:model.live.debounce.400ms="search" placeholder="Rechercher un lien" label="Rechercher" label-hidden search maxlength="100" />
            </div>

            @if (count($selected))
                <div class="flex flex-wrap items-center gap-2 border-b border-line bg-surface-subdued px-3 py-2">
                    <span class="text-sm font-semibold">{{ count($selected) }} sélectionnée(s)</span>
                    <x-ui.button size="sm" variant="critical" x-on:click="$dispatch('open-modal', 'delete-redirects')">Supprimer</x-ui.button>
                </div>
            @endif

            @if ($redirects->isEmpty())
                <x-ui.empty-state heading="Aucune redirection trouvée" icon="magnifying-glass">Essayez une autre recherche.</x-ui.empty-state>
            @else
                <x-ui.table>
                    <x-slot:head><th class="w-8"></th><th>Ancien lien</th><th>Redirigé vers</th><th>Visites</th><th></th></x-slot:head>
                    @foreach ($redirects as $redirect)
                        <tr wire:key="r-{{ $redirect->id }}">
                            <td><input type="checkbox" wire:model.live="selected" value="{{ $redirect->id }}" class="size-4 cursor-pointer accent-[#303030]" aria-label="Sélectionner"></td>
                            <td class="max-w-xs"><span class="block truncate font-medium" title="{{ $redirect->from_path }}">{{ $redirect->from_path }}</span></td>
                            <td class="max-w-xs"><span class="block truncate text-ink-subdued" title="{{ $redirect->to_path }}">{{ $redirect->to_path }}</span></td>
                            <td class="whitespace-nowrap text-ink-subdued">{{ $redirect->hits }}@if ($redirect->last_hit_at)<span class="block text-xs">{{ $redirect->last_hit_at->diffForHumans() }}</span>@endif</td>
                            <td class="text-right"><x-ui.button size="sm" variant="plain" wire:click="edit({{ $redirect->id }})">Modifier</x-ui.button></td>
                        </tr>
                    @endforeach
                </x-ui.table>
                @if ($redirects->hasPages())<div class="border-t border-line px-4 py-2">{{ $redirects->links() }}</div>@endif
            @endif
        </x-ui.card>
    @endif

    <x-ui.modal name="redirect" :title="$editingId ? 'Modifier la redirection' : 'Créer une redirection'">
        <form wire:submit="save" id="redirect-form" class="space-y-4">
            <x-ui.input label="Ancien lien" wire:model="from" placeholder="/ancien-produit" maxlength="255"
                        help="Chemin sur votre boutique, ou le lien complet de l'ancien site." />
            <x-ui.input label="Rediriger vers" wire:model="to" placeholder="/produits/nouveau-produit" maxlength="500"
                        help="Chemin de la boutique (/produits/…, /collections/…) ou lien https://." />
        </form>
        <x-slot:footer>
            <x-ui.button x-on:click="$dispatch('close-modal', 'redirect')">Annuler</x-ui.button>
            <x-ui.button variant="primary" type="submit" form="redirect-form" loading="save">Enregistrer</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    <x-ui.modal name="delete-redirects" title="Supprimer {{ count($selected) }} redirection(s) ?" size="sm">
        Les anciens liens afficheront une page introuvable.
        <x-slot:footer>
            <x-ui.button x-on:click="$dispatch('close-modal', 'delete-redirects')">Annuler</x-ui.button>
            <x-ui.button variant="critical" wire:click="deleteSelected" loading="deleteSelected">Supprimer</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</x-ui.page>
