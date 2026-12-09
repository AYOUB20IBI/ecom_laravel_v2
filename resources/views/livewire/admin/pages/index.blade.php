<x-ui.page title="Pages">
    <x-slot:actions>
        <x-ui.button href="{{ route('admin.page-templates.index') }}" wire:navigate>Modèles</x-ui.button>
        <x-admin.export-button />
        <x-ui.dropdown width="w-64">
            <x-slot:trigger><x-ui.button icon-trailing="chevron-down">Importer</x-ui.button></x-slot:trigger>
            <x-ui.dropdown.item icon="table-cells" x-on:click="$dispatch('open-modal', 'import-sheet')">Fichier CSV ou Excel (titres, contenus, SEO)</x-ui.dropdown.item>
            <x-ui.dropdown.item icon="paint-brush" x-on:click="$dispatch('open-modal', 'import-page')">Page du constructeur (JSON)</x-ui.dropdown.item>
        </x-ui.dropdown>
        <x-ui.button variant="primary" href="{{ route('admin.pages.create') }}" wire:navigate>Ajouter une page</x-ui.button>
    </x-slot:actions>

    <x-ui.card :padding="false">
        @if (! $hasAny)
            <x-ui.empty-state heading="Ajoutez des pages à votre boutique" icon="document-text">
                Créez des pages comme « À propos », « Livraison » ou « Conditions générales ».
                <x-slot:actions><x-ui.button variant="primary" href="{{ route('admin.pages.create') }}" wire:navigate>Ajouter une page</x-ui.button></x-slot:actions>
            </x-ui.empty-state>
        @else
            <div class="border-b border-line px-3 py-2">
                <x-ui.input wire:model.live.debounce.400ms="search" placeholder="Rechercher des pages" label="Rechercher" label-hidden search maxlength="100" />
            </div>
            <x-ui.table>
                <x-slot:head><th>Titre</th><th>Éditeur</th><th>Visibilité</th><th>Modifiée</th><th><span class="sr-only">Actions</span></th></x-slot:head>
                @forelse ($pages as $page)
                    <tr wire:key="pg-{{ $page->id }}">
                        <td><a href="{{ route('admin.pages.edit', $page) }}" wire:navigate class="font-semibold hover:underline">{{ $page->title }}</a>@if ($page->id === $homeId) <x-ui.badge tone="success">Page d'accueil</x-ui.badge>@endif</td>
                        <td>@if ($page->editor === 'builder')<x-ui.badge tone="info">Constructeur</x-ui.badge>@else<span class="text-ink-subdued">Texte</span>@endif</td>
                        <td>@if ($page->is_published)<x-ui.badge tone="success">Visible</x-ui.badge>@else<x-ui.badge>Masquée</x-ui.badge>@endif</td>
                        <td class="text-ink-subdued">{{ $page->updated_at->diffForHumans() }}</td>
                        <td class="text-right">
                            <x-ui.dropdown>
                                <x-slot:trigger><x-ui.button size="sm" variant="tertiary" icon="ellipsis-horizontal" aria-label="Actions" /></x-slot:trigger>
                                <x-ui.dropdown.item icon="paint-brush" href="{{ route('admin.pages.builder', $page) }}">Ouvrir le constructeur</x-ui.dropdown.item>
                                <x-ui.dropdown.item icon="arrow-down-tray" href="{{ route('admin.pages.export', $page) }}">Exporter (JSON)</x-ui.dropdown.item>
                                <x-ui.dropdown.item icon="eye" href="{{ route('pages.show', $page->slug) }}" target="_blank">Voir sur la boutique</x-ui.dropdown.item>
                            </x-ui.dropdown>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="py-8 text-center text-ink-subdued">Aucune page trouvée.</td></tr>
                @endforelse
            </x-ui.table>
            @if ($pages->hasPages())<div class="border-t border-line px-4 py-2">{{ $pages->links() }}</div>@endif
        @endif
    </x-ui.card>

    <x-ui.modal name="import-page" title="Importer une page" size="sm">
        <form wire:submit="import" id="import-page-form" class="space-y-3">
            <p class="text-sm text-ink-subdued">Choisissez un fichier JSON exporté depuis le constructeur de pages. La page sera créée masquée.</p>
            <input type="file" wire:model="importFile" accept="application/json,.json" class="block w-full text-sm file:mr-3 file:rounded-lg file:border file:border-[#d4d4d4] file:bg-white file:px-3 file:py-1.5 file:text-sm file:font-semibold">
            @error('importFile') <p class="text-sm text-critical-ink">{{ $message }}</p> @enderror
        </form>
        <x-slot:footer>
            <x-ui.button x-on:click="$dispatch('close-modal', 'import-page')">Annuler</x-ui.button>
            <x-ui.button variant="primary" type="submit" form="import-page-form" loading="import">Importer</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    <x-admin.import-modal name="import-sheet" model="sheetFile" action="importSheet" :metafields="false"
                          title="Importer des pages (CSV ou Excel)" :template="route('admin.pages.import-template')">
        <p class="text-ink-subdued">Colonnes : <code class="text-xs">{{ implode(', ', \App\Jobs\ImportPages::COLUMNS) }}</code>.</p>
        <ul class="list-disc space-y-1 pl-5 text-ink-subdued">
            <li>Une page existante (même <code>handle</code>) est mise à jour ; les pages du constructeur gardent leur contenu.</li>
            <li><code>published</code> : <code>true</code> ou <code>false</code>. <code>body</code> : texte HTML.</li>
            <li><code>seo_title</code> (70 caractères) et <code>seo_description</code> (320) : vide = inchangé, « - » = supprimé.</li>
        </ul>
    </x-admin.import-modal>
</x-ui.page>
