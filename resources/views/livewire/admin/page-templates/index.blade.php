<x-ui.page title="Modèles" :back="route('admin.theme.index')">
    <x-slot:actions>
        <x-ui.button x-on:click="$dispatch('open-modal', 'import-template')">Importer</x-ui.button>
        <x-ui.dropdown>
            <x-slot:trigger><x-ui.button variant="primary" icon-trailing="chevron-down">Créer</x-ui.button></x-slot:trigger>
            <x-ui.dropdown.item icon="window" wire:click="createPart('header')">Un en-tête</x-ui.dropdown.item>
            <x-ui.dropdown.item icon="squares-2x2" wire:click="createPart('header', 'mega')">Un en-tête avec méga menu</x-ui.dropdown.item>
            <x-ui.dropdown.item icon="bars-3-bottom-left" wire:click="createPart('footer')">Un pied de page</x-ui.dropdown.item>
            <x-ui.dropdown.item icon="rectangle-group" wire:click="createPart('footer', 'full')">Un pied de page complet (newsletter, engagements…)</x-ui.dropdown.item>
            <x-ui.dropdown.item icon="document-text" href="{{ route('admin.pages.create') }}" wire:navigate>Une page</x-ui.dropdown.item>
            <div class="my-1 border-t border-line"></div>
            <p class="px-2 py-1 text-xs font-semibold text-ink-subdued">Modèle de carte (grille / carrousel)</p>
            <x-ui.dropdown.item icon="shopping-bag" wire:click="createCard('products')">Carte produit</x-ui.dropdown.item>
            <x-ui.dropdown.item icon="rectangle-stack" wire:click="createCard('collections')">Carte collection</x-ui.dropdown.item>
            <x-ui.dropdown.item icon="newspaper" wire:click="createCard('posts')">Carte article</x-ui.dropdown.item>
            <x-ui.dropdown.item icon="document" wire:click="createCard('pages')">Carte page</x-ui.dropdown.item>
            <div class="my-1 border-t border-line"></div>
            <p class="px-2 py-1 text-xs font-semibold text-ink-subdued">Modèle de thème (mise en page)</p>
            <x-ui.dropdown.item icon="shopping-bag" wire:click="createLayout('product')">Fiche produit</x-ui.dropdown.item>
            <x-ui.dropdown.item icon="rectangle-stack" wire:click="createLayout('collection')">Page collection</x-ui.dropdown.item>
        </x-ui.dropdown>
    </x-slot:actions>

    <x-ui.card :padding="false">
        <div class="border-b border-line">
            <x-ui.tabs :tabs="\App\Livewire\Admin\PageTemplates\Index::TABS" model="tab" :current="$currentTab" />
        </div>

        @if ($templates->isEmpty())
            <x-ui.empty-state heading="Aucun modèle" icon="rectangle-group">
                Dans le constructeur, cliquez sur « Enregistrer comme modèle » pour réutiliser une page ou une section. Créez aussi un en-tête ou un pied de page, puis activez-le pour remplacer celui de la boutique, ou un modèle de carte pour les widgets Grille et Carrousel de boucle.
            </x-ui.empty-state>
        @else
            <x-ui.table>
                <x-slot:head><th>Nom</th><th>Type</th><th>Créé par</th><th>Modifié</th><th><span class="sr-only">Actions</span></th></x-slot:head>
                @foreach ($templates as $template)
                    <tr wire:key="tpl-{{ $template->id }}">
                        <td>
                            <a href="{{ route('admin.page-templates.builder', $template) }}" class="font-semibold hover:underline">{{ $template->name }}</a>
                            @if ($template->isThemePart() && $template->is_active)<x-ui.badge tone="success" class="ml-1">Actif</x-ui.badge>@endif
                        </td>
                        <td><x-ui.badge :tone="match ($template->kind) { 'page' => 'info', 'header', 'footer' => 'attention', 'card' => 'success', 'product', 'collection' => 'info', default => 'neutral' }">{{ \App\Models\PageTemplate::KINDS[$template->kind] ?? $template->kind }}@if ($template->isCard()) · {{ \App\Models\PageTemplate::CARD_SOURCES[$template->cardSource()] }}@endif</x-ui.badge></td>
                        <td class="text-ink-subdued">{{ $template->user?->name ?? '—' }}</td>
                        <td class="text-ink-subdued">{{ $template->updated_at->diffForHumans() }}</td>
                        <td class="text-right">
                            <div class="flex items-center justify-end gap-1.5">
                                @if ($template->isCard())
                                @elseif ($template->isThemePart())
                                    <x-ui.button size="sm" :variant="$template->is_active ? 'secondary' : 'primary'" wire:click="toggleActive({{ $template->id }})">{{ $template->is_active ? 'Désactiver' : 'Activer' }}</x-ui.button>
                                @else
                                    <x-ui.button size="sm" wire:click="createPage({{ $template->id }})" loading="createPage({{ $template->id }})">Créer une page</x-ui.button>
                                @endif
                                <x-ui.button size="sm" href="{{ route('admin.page-templates.builder', $template) }}" icon="paint-brush">Modifier</x-ui.button>
                                <x-ui.dropdown>
                                    <x-slot:trigger><x-ui.button size="sm" variant="tertiary" icon="ellipsis-horizontal" aria-label="Actions" /></x-slot:trigger>
                                    <x-ui.dropdown.item icon="pencil" wire:click="editName({{ $template->id }})">Renommer</x-ui.dropdown.item>
                                    <x-ui.dropdown.item icon="arrow-down-tray" href="{{ route('admin.page-templates.export', $template) }}">Exporter (JSON)</x-ui.dropdown.item>
                                    <x-ui.dropdown.item icon="trash" danger wire:click="delete({{ $template->id }})" wire:confirm="Supprimer ce modèle ? Les pages déjà créées ne changent pas.">Supprimer</x-ui.dropdown.item>
                                </x-ui.dropdown>
                            </div>
                        </td>
                    </tr>
                @endforeach
            </x-ui.table>
            @if ($templates->hasPages())<div class="border-t border-line px-4 py-2">{{ $templates->links() }}</div>@endif
        @endif
    </x-ui.card>

    <x-ui.modal name="import-template" title="Importer un modèle" size="sm">
        <form wire:submit="import" id="import-template-form" class="space-y-3">
            <p class="text-sm text-ink-subdued">Fichier JSON exporté depuis le constructeur (page, section, en-tête ou pied de page). Un en-tête ou pied de page importé reste désactivé.</p>
            <input type="file" wire:model="importFile" accept="application/json,.json" class="block w-full text-sm file:mr-3 file:rounded-lg file:border file:border-[#d4d4d4] file:bg-white file:px-3 file:py-1.5 file:text-sm file:font-semibold">
            @error('importFile') <p class="text-sm text-critical-ink">{{ $message }}</p> @enderror
        </form>
        <x-slot:footer>
            <x-ui.button x-on:click="$dispatch('close-modal', 'import-template')">Annuler</x-ui.button>
            <x-ui.button variant="primary" type="submit" form="import-template-form" loading="import">Importer</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    <x-ui.modal name="rename-template" title="Renommer le modèle" size="sm">
        <x-ui.input label="Nom" wire:model="renameName" maxlength="120" :error="$errors->first('renameName')" />
        <x-slot:footer>
            <x-ui.button x-on:click="$dispatch('close-modal', 'rename-template')">Annuler</x-ui.button>
            <x-ui.button variant="primary" wire:click="rename" loading="rename">Enregistrer</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</x-ui.page>
