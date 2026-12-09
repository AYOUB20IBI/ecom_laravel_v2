<x-ui.page :title="$postId ? $title : 'Créer un article'" :back="route('admin.blog.index')">
    <x-ui.save-bar save="save" />

    <form wire:submit="save" class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_300px]">
        <div class="space-y-4">
            <x-ui.card>
                <div class="space-y-4">
                    <x-ui.input label="Titre" wire:model="title" placeholder="Ex. : Comment choisir son caftan" maxlength="190" />
                    <x-ui.rich-editor label="Contenu" wire:model="body" min-height="min-h-80" />
                </div>
            </x-ui.card>

            <x-ui.card title="Extrait">
                <x-ui.input label="Résumé affiché dans la liste des articles" wire:model="excerpt" multiline rows="3" maxlength="500" />
            </x-ui.card>

            @if ($postId)
                <livewire:admin.metafields.editor owner-type="blog_post" :owner-id="$postId" :key="'mf-blog_post-'.$postId" />
            @endif

            <x-admin.seo-card prefix="blog" :preview="$this->seoImagePreview($postId ? \App\Models\BlogPost::find($postId) : null)"
                              :auto-label="\App\Support\Seo\SeoImage::automaticLabel('post')"
                              :media="$seoMediaOpen ? $this->seoMedia : null"
                              :content-fields="['excerpt', 'body']" placeholder="Titre de l'article" />

            @if ($postId)
                <x-ui.button variant="critical" x-on:click="$dispatch('open-modal', 'delete-post')">Supprimer l'article</x-ui.button>
            @endif
        </div>

        <div class="space-y-4">
            <x-ui.card title="Visibilité">
                <div class="space-y-2">
                    <label class="flex items-center gap-2 text-sm"><input type="radio" wire:model.live="status" value="published" class="accent-[#303030]"> Publié</label>
                    <label class="flex items-center gap-2 text-sm"><input type="radio" wire:model.live="status" value="draft" class="accent-[#303030]"> Brouillon (masqué)</label>
                    @if ($status === 'published')
                        <div class="grid grid-cols-2 gap-2 pt-2">
                            <x-ui.date-picker label="Date de publication" wire:model="publishedDate" />
                            <x-ui.time-picker label="Heure" wire:model="publishedTime" />
                        </div>
                        <p class="text-xs text-ink-subdued">Laissez vide pour publier maintenant. Une date future programme l'article.</p>
                    @endif
                </div>
            </x-ui.card>

            <x-ui.card title="Image">
                <div class="space-y-3">
                    <div class="flex aspect-video items-center justify-center overflow-hidden rounded-lg border border-dashed border-line-strong bg-surface-subdued">
                        @if ($image)
                            <img src="{{ $image->temporaryUrl() }}" alt="" class="size-full object-cover">
                        @elseif ($imagePath)
                            <img src="{{ Storage::url($imagePath) }}" alt="" class="size-full object-cover">
                        @else
                            <flux:icon.photo class="size-7 text-ink-subdued" />
                        @endif
                    </div>
                    <div class="flex items-center gap-3">
                        <label class="inline-flex h-8 cursor-pointer items-center rounded-lg bg-white px-3 text-sm font-semibold shadow-btn hover:bg-surface-hover">
                            Choisir <input type="file" wire:model="image" accept="image/jpeg,image/png,image/webp" class="sr-only">
                        </label>
                        @if ($image || $imagePath)<x-ui.button variant="plain" wire:click="removeImage">Retirer</x-ui.button>@endif
                    </div>
                    @error('image') <p class="text-sm text-critical-ink">{{ $message }}</p> @enderror
                </div>
            </x-ui.card>

            <x-ui.card title="Organisation">
                <x-ui.input label="Tags" wire:model="tags" placeholder="conseils, nouveautés" maxlength="500" />
            </x-ui.card>

            <div class="flex justify-end"><x-ui.button type="submit" variant="primary" loading="save">Enregistrer</x-ui.button></div>
        </div>
    </form>

    @if ($postId)
        <x-ui.modal name="delete-post" title="Supprimer {{ $title }} ?" size="sm">
            L'article sera définitivement supprimé.
            <x-slot:footer>
                <x-ui.button x-on:click="$dispatch('close-modal', 'delete-post')">Annuler</x-ui.button>
                <x-ui.button variant="critical" wire:click="delete" loading="delete">Supprimer</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endif
</x-ui.page>
