<x-ui.page :title="$pageId ? $title : 'Ajouter une page'" :back="route('admin.pages.index')">
    @if ($pageId)
        <x-slot:actions><x-ui.button href="{{ url('/pages/'.$slug) }}" target="_blank" icon="eye">Aperçu</x-ui.button></x-slot:actions>
    @endif

    <x-ui.save-bar save="save" />

    <form wire:submit="save" class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_300px]">
        <div class="space-y-4">
            <x-ui.card>
                <div class="space-y-4">
                    <x-ui.input label="Titre" wire:model="title" placeholder="Ex. : À propos, Livraison" maxlength="190" />
                    @if ($editor === 'builder')
                        <div class="rounded-xl border border-line bg-surface-subdued px-4 py-5 text-center">
                            <flux:icon.squares-plus class="mx-auto size-8 text-ink-subdued" />
                            <p class="mt-2 text-sm font-semibold">Cette page est conçue avec le constructeur de pages</p>
                            <p class="mt-1 text-sm text-ink-subdued">Glissez-déposez des sections, des images et des produits.</p>
                            <div class="mt-4 flex flex-wrap justify-center gap-2">
                                <x-ui.button variant="primary" href="{{ route('admin.pages.builder', $pageId) }}" icon="paint-brush">Modifier avec le constructeur</x-ui.button>
                                <x-ui.button href="{{ route('admin.pages.export', $pageId) }}" icon="arrow-down-tray">Exporter</x-ui.button>
                            </div>
                            <button type="button" class="mt-3 text-sm text-ink-link hover:underline" x-on:click="$dispatch('open-modal', 'use-rich')">Revenir à l'éditeur de texte</button>
                        </div>
                    @else
                        <x-ui.rich-editor label="Contenu" wire:model="body" min-height="min-h-72" />
                        <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-surface-subdued px-3 py-2.5 text-sm">
                            <span class="text-ink-subdued">Besoin d'une mise en page plus riche ? Concevez la page par glisser-déposer.</span>
                            @if ($pageId)
                                <x-ui.button size="sm" href="{{ route('admin.pages.builder', $pageId) }}" icon="paint-brush">Utiliser le constructeur</x-ui.button>
                            @else
                                <span class="text-xs text-ink-subdued">Enregistrez d'abord la page.</span>
                            @endif
                        </div>
                    @endif
                </div>
            </x-ui.card>

            @if ($pageId)
                <livewire:admin.metafields.editor owner-type="page" :owner-id="$pageId" :key="'mf-page-'.$pageId" />
            @endif

            <x-admin.seo-card prefix="pages" :preview="$this->seoImagePreview($pageId ? \App\Models\Page::find($pageId) : null)"
                              :auto-label="\App\Support\Seo\SeoImage::automaticLabel('page')"
                              :media="$seoMediaOpen ? $this->seoMedia : null"
                              :content-fields="['body']" placeholder="Titre de la page" />

            @if ($pageId)
                <x-ui.button variant="critical" x-on:click="$dispatch('open-modal', 'delete-page')">Supprimer la page</x-ui.button>
            @endif
        </div>

        <div class="space-y-4">
            <x-ui.card title="Visibilité">
                <x-ui.checkbox wire:model="isPublished" label="Visible sur la boutique" />
                <div class="mt-3 border-t border-line pt-3">
                    <x-ui.checkbox wire:model="isHome" label="Utiliser comme page d'accueil" />
                    <p class="mt-1 pl-6 text-xs text-ink-subdued">Remplace les sections du thème à l'adresse de la boutique. La page doit être visible.</p>
                </div>
            </x-ui.card>
            <div class="flex justify-end"><x-ui.button type="submit" variant="primary" loading="save">Enregistrer</x-ui.button></div>
        </div>
    </form>

    @if ($pageId && $editor === 'builder')
        <x-ui.modal name="use-rich" title="Revenir à l'éditeur de texte ?" size="sm">
            La mise en page, les styles et les blocs de produits seront supprimés. Seul le texte sera conservé. Pensez à exporter la page avant.
            <x-slot:footer>
                <x-ui.button x-on:click="$dispatch('close-modal', 'use-rich')">Annuler</x-ui.button>
                <x-ui.button variant="critical" wire:click="useRichEditor" loading="useRichEditor">Revenir à l'éditeur de texte</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endif

    @if ($pageId)
        <x-ui.modal name="delete-page" title="Supprimer {{ $title }} ?" size="sm">
            Les liens de menu vers cette page seront masqués.
            <x-slot:footer>
                <x-ui.button x-on:click="$dispatch('close-modal', 'delete-page')">Annuler</x-ui.button>
                <x-ui.button variant="critical" wire:click="delete" loading="delete">Supprimer</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endif
</x-ui.page>
