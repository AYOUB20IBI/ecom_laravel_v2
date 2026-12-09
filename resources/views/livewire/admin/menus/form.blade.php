<x-ui.page :title="$menuId ? $title : 'Créer un menu'" :back="route('admin.menus.index')" narrow>
    <x-ui.save-bar save="save" />

    <div class="space-y-4">
        <x-ui.card>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-ui.input label="Titre" wire:model="title" placeholder="Menu principal" maxlength="120" />
                <x-ui.input label="Identifiant" wire:model="handle" :disabled="$isProtected" maxlength="60"
                            help="{{ $isProtected ? 'Menu utilisé par le thème.' : 'Utilisé par le thème pour afficher ce menu.' }}" />
            </div>
        </x-ui.card>

        <x-ui.card title="Éléments du menu" :padding="false">
            @if (empty($items))
                <x-ui.empty-state heading="Ce menu est vide" icon="bars-3">Ajoutez des liens vers vos collections, produits, pages ou sites externes.</x-ui.empty-state>
            @else
                <ul wire:sort="sortItem" class="mt-3">
                    @include('livewire.admin.menus.partials.items', ['items' => $items, 'parent' => null, 'depth' => 1])
                </ul>
                <p class="border-t border-line px-4 py-3 text-xs text-ink-subdued">3 niveaux : élément › colonne › lien. Activez le méga menu sur un élément principal (crayon) pour afficher ses sous-éléments en colonnes, avec des images.</p>
            @endif
            <x-slot:footer>
                <x-ui.button variant="plain" icon="plus-circle" wire:click="openItem">Ajouter un élément de menu</x-ui.button>
            </x-slot:footer>
        </x-ui.card>

        <div class="flex items-center justify-between">
            <div>
                @if ($menuId && ! $isProtected)
                    <x-ui.button variant="critical" wire:click="delete" wire:confirm="Supprimer ce menu ?">Supprimer le menu</x-ui.button>
                @endif
            </div>
            <x-ui.button variant="primary" wire:click="save" loading="save">Enregistrer</x-ui.button>
        </div>
    </div>

    <x-ui.modal name="menu-item" :title="$editing['id'] ? 'Modifier l\'élément' : 'Ajouter un élément'">
        <div class="space-y-4">
            <x-ui.input label="Libellé" wire:model="editing.label" maxlength="80" />
            <x-ui.select label="Lien vers" wire:model.live="editing.type" :options="\App\Models\Menu::TYPES" />
            @if (in_array($editing['type'], ['collection', 'product', 'page'], true))
                <x-ui.select label="{{ \App\Models\Menu::TYPES[$editing['type']] }}" wire:model="editing.ref" :options="$refOptions" placeholder="Choisir…"
                             wire:key="ref-{{ $editing['type'] }}" />
            @elseif ($editing['type'] === 'url')
                <x-ui.input label="Lien" wire:model="editing.url" placeholder="https://… ou /chemin" maxlength="500" />
            @endif

            @if ($editingTopLevel)
                <div class="space-y-4 border-t border-line pt-4">
                    <x-ui.checkbox wire:model.live="editing.mega.enabled" label="Afficher en méga menu"
                                   help="Panneau pleine largeur : les sous-éléments deviennent des colonnes, et leurs sous-éléments les liens de chaque colonne." />
                    @if (! empty($editing['mega']['enabled']))
                        <x-ui.select label="Disposition" wire:model.live="editing.mega.layout" :options="\App\Models\Menu::MEGA_LAYOUTS" />

                        <div class="space-y-2">
                            <p class="text-sm font-medium">Images mises en avant <span class="font-normal text-ink-subdued">({{ count($editing['mega']['images']) }}/{{ \App\Livewire\Admin\Menus\Form::MAX_MEGA_IMAGES }})</span></p>
                            <p class="text-xs text-ink-subdued">{{ $editing['mega']['layout'] === 'feature' ? 'La première image s\'affiche en grand à gauche des liens.' : 'Les images s\'affichent dans la dernière colonne, avec leur titre.' }}</p>
                            @foreach ($editing['mega']['images'] as $i => $image)
                                <div class="flex gap-3 rounded-xl border border-line p-2" wire:key="mega-img-{{ $i }}-{{ $image['path'] }}">
                                    <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($image['path']) }}" alt="" class="size-16 shrink-0 rounded-lg object-cover">
                                    <div class="grid flex-1 gap-2">
                                        <x-ui.input label="Titre" label-hidden placeholder="Titre (ex. Boutique de Noël)" wire:model="editing.mega.images.{{ $i }}.title" maxlength="80" :error="$errors->first('editing.mega.images.'.$i.'.title')" />
                                        <x-ui.input label="Lien" label-hidden placeholder="/collections/… ou https://…" wire:model="editing.mega.images.{{ $i }}.url" maxlength="500" :error="$errors->first('editing.mega.images.'.$i.'.url') ?: $errors->first('editing.mega.images.'.$i.'.path')" />
                                    </div>
                                    <button type="button" wire:click="removeMegaImage({{ $i }})" class="self-start rounded-md p-1 text-ink-subdued hover:bg-black/5" aria-label="Retirer l'image"><flux:icon.x-mark variant="micro" class="size-4" /></button>
                                </div>
                            @endforeach

                            @if (count($editing['mega']['images']) < \App\Livewire\Admin\Menus\Form::MAX_MEGA_IMAGES)
                                <label class="flex cursor-pointer items-center justify-center gap-2 rounded-xl border border-dashed border-[#b5b5b5] px-3 py-3 text-sm font-semibold hover:bg-surface-hover">
                                    <flux:icon.arrow-up-tray variant="micro" class="size-4" />
                                    <span wire:loading.remove wire:target="megaUpload">Téléverser une image</span>
                                    <span wire:loading wire:target="megaUpload">Envoi…</span>
                                    <input type="file" wire:model="megaUpload" accept="image/jpeg,image/png,image/webp,image/gif" class="sr-only">
                                </label>
                                @error('megaUpload') <p class="text-sm text-critical-ink">{{ $message }}</p> @enderror
                                @if ($mediaLibrary->isNotEmpty())
                                    <details class="rounded-xl border border-line">
                                        <summary class="cursor-pointer px-3 py-2 text-sm font-semibold">Choisir dans la médiathèque</summary>
                                        <div class="grid max-h-56 grid-cols-4 gap-2 overflow-y-auto p-2 sm:grid-cols-6">
                                            @foreach ($mediaLibrary as $media)
                                                <button type="button" wire:click="pickMegaImage({{ $media->id }})" class="aspect-square overflow-hidden rounded-lg border border-line hover:border-ink" title="{{ $media->original_name }}">
                                                    <img src="{{ $media->url() }}" alt="{{ $media->original_name }}" loading="lazy" class="size-full object-cover">
                                                </button>
                                            @endforeach
                                        </div>
                                    </details>
                                @endif
                            @endif
                        </div>
                    @endif
                </div>
            @endif
        </div>
        <x-slot:footer>
            <x-ui.button x-on:click="$dispatch('close-modal', 'menu-item')">Annuler</x-ui.button>
            <x-ui.button variant="primary" wire:click="saveItem" loading="saveItem">{{ $editing['id'] ? 'Enregistrer' : 'Ajouter' }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</x-ui.page>
