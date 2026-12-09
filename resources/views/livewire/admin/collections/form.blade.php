<x-ui.page :title="$collectionId ? $title : 'Créer une collection'" :back="route('admin.collections.index')">
    @if ($collectionId)
        <x-slot:actions>
            <x-ui.button href="{{ url('/collections/'.$slug) }}" target="_blank" icon="eye">Aperçu</x-ui.button>
        </x-slot:actions>
    @endif

    <x-ui.save-bar save="save" />

    <form wire:submit="save" class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_300px]">
        <div class="space-y-4">
            <x-ui.card>
                <div class="space-y-4">
                    <x-ui.input label="Titre" wire:model="title" placeholder="Ex. : Été, Soldes, Nouveautés" maxlength="190" />
                    <x-ui.rich-editor label="Description" wire:model="description" min-height="min-h-28" />
                </div>
            </x-ui.card>

            <x-ui.card title="Type de collection">
                <div class="space-y-3">
                    <label class="flex items-start gap-2.5 text-sm">
                        <input type="radio" wire:model.live="type" value="manual" class="mt-0.5">
                        <span><span class="block font-medium">Manuelle</span><span class="block text-ink-subdued">Ajoutez les produits un par un.</span></span>
                    </label>
                    <label class="flex items-start gap-2.5 text-sm">
                        <input type="radio" wire:model.live="type" value="automatic" class="mt-0.5">
                        <span><span class="block font-medium">Automatique</span><span class="block text-ink-subdued">Les produits qui remplissent les conditions sont ajoutés (et retirés) automatiquement.</span></span>
                    </label>
                </div>

                @if ($type === 'automatic')
                    <div class="mt-4 space-y-3 border-t border-line pt-4">
                        <div class="flex flex-wrap items-center gap-x-4 gap-y-2 text-sm">
                            <span class="font-medium">Les produits doivent remplir :</span>
                            <label class="flex items-center gap-2"><input type="radio" wire:model.live="matchAll" value="1"> toutes les conditions</label>
                            <label class="flex items-center gap-2"><input type="radio" wire:model.live="matchAll" value="0"> n'importe quelle condition</label>
                        </div>

                        @error('conditions')<p class="text-sm text-critical-ink">{{ $message }}</p>@enderror
                        @foreach ($conditions as $i => $condition)
                            @php $kind = \App\Support\CollectionRules::kind($condition['field']); @endphp
                            <div class="flex flex-wrap items-start gap-2 sm:flex-nowrap" wire:key="cond-{{ $i }}">
                                <x-ui.select wire:model.live="conditions.{{ $i }}.field" :options="collect(\App\Support\CollectionRules::FIELDS)->map(fn ($f) => $f[0])->all()" label="Champ" label-hidden class="w-full sm:w-44" />
                                <x-ui.select wire:model.live="conditions.{{ $i }}.operator" :options="\App\Support\CollectionRules::operatorsFor($condition['field'])" label="Condition" label-hidden class="w-full sm:w-44" :error="$errors->first('conditions.'.$i.'.operator')" />
                                <x-ui.input wire:model.live.debounce.500ms="conditions.{{ $i }}.value" label="Valeur" label-hidden maxlength="120" class="min-w-0 flex-1"
                                            :suffix="$kind === 'money' ? (\App\Models\Setting::get('store.currency') ?? 'MAD') : null"
                                            :inputmode="in_array($kind, ['money', 'number'], true) ? 'decimal' : 'text'"
                                            :placeholder="$kind === 'tag' ? 'ete' : ($kind === 'money' ? '199,90' : ($kind === 'number' ? '0' : ''))"
                                            :error="$errors->first('conditions.'.$i.'.value')" />
                                @if (count($conditions) > 1)
                                    <x-ui.button variant="tertiary" icon="trash" wire:click="removeCondition({{ $i }})" aria-label="Supprimer la condition" />
                                @endif
                            </div>
                        @endforeach
                        @if (count($conditions) < \App\Support\CollectionRules::MAX_RULES)
                            <x-ui.button size="sm" icon="plus" wire:click="addCondition">Ajouter une condition</x-ui.button>
                        @endif
                    </div>
                @endif
            </x-ui.card>

            @if ($type === 'automatic')
                <x-ui.card title="Produits" :padding="false">
                    <x-slot:actions>
                        <x-ui.select wire:model.live="sortOrder" :options="\App\Enums\CollectionSort::options()" label="Trier" label-hidden class="w-48" />
                    </x-slot:actions>
                    <p class="px-4 pb-2 pt-3 text-sm text-ink-subdued">
                        {{ $preview['count'] }} produit(s) remplissent les conditions. La liste est mise à jour automatiquement quand vous modifiez un produit.
                    </p>
                    @if ($preview['products']->isEmpty())
                        <x-ui.empty-state heading="Aucun produit ne correspond" icon="funnel">Modifiez les conditions pour inclure des produits.</x-ui.empty-state>
                    @else
                        <ul>
                            @foreach ($preview['products'] as $product)
                                <li wire:key="pv-{{ $product->id }}" class="flex items-center gap-3 border-t border-line px-4 py-2 text-sm">
                                    <div class="size-9 overflow-hidden rounded-md border border-line bg-surface-subdued">
                                        @if ($product->featuredImage)<img src="{{ $product->featuredImage->url() }}" alt="" class="size-full object-cover">@endif
                                    </div>
                                    <span class="flex-1 font-medium">{{ $product->title }}</span>
                                    <x-ui.badge :tone="$product->status->tone()">{{ $product->status->label() }}</x-ui.badge>
                                </li>
                            @endforeach
                        </ul>
                        @if ($preview['count'] > $preview['products']->count())
                            <p class="border-t border-line px-4 py-2 text-xs text-ink-subdued">… et {{ $preview['count'] - $preview['products']->count() }} autre(s).</p>
                        @endif
                    @endif
                </x-ui.card>
            @else
            <x-ui.card title="Produits" :padding="false">
                <x-slot:actions>
                    <x-ui.select wire:model.live="sortOrder" :options="\App\Enums\CollectionSort::options()" label="Trier" label-hidden class="w-48" />
                </x-slot:actions>

                <div class="relative px-4 pt-3">
                    <x-ui.input wire:model.live.debounce.300ms="productSearch" placeholder="Rechercher des produits à ajouter" label="Rechercher" label-hidden search maxlength="100" />
                    @if ($results->isNotEmpty())
                        <div class="absolute inset-x-4 z-30 mt-1 rounded-xl bg-white p-1.5 shadow-popover">
                            @foreach ($results as $result)
                                <button type="button" wire:click="addProduct({{ $result->id }})" class="flex w-full items-center gap-2 rounded-lg px-2 py-1.5 text-left text-sm hover:bg-surface-hover">
                                    <flux:icon.plus variant="micro" class="size-4 text-ink-subdued" /> {{ $result->title }}
                                </button>
                            @endforeach
                        </div>
                    @endif
                </div>

                @if ($products->isEmpty())
                    <x-ui.empty-state heading="Aucun produit dans cette collection" icon="tag">Recherchez des produits ci-dessus pour les ajouter.</x-ui.empty-state>
                @else
                    <ul class="mt-3" @if ($sortOrder === 'manual') wire:sort="sortProduct" @endif>
                        @foreach ($products as $index => $product)
                            <li wire:sort:item="{{ $product->id }}" wire:key="cp-{{ $product->id }}" class="flex items-center gap-3 border-t border-line px-4 py-2 text-sm">
                                @if ($sortOrder === 'manual')<flux:icon.bars-2 variant="micro" class="size-4 cursor-grab text-ink-subdued" />@endif
                                <span class="w-6 text-ink-subdued">{{ $loop->iteration }}.</span>
                                <div class="size-9 overflow-hidden rounded-md border border-line bg-surface-subdued">
                                    @if ($product->featuredImage)<img src="{{ $product->featuredImage->url() }}" alt="" class="size-full object-cover">@endif
                                </div>
                                <span class="flex-1 font-medium">{{ $product->title }}</span>
                                <x-ui.badge :tone="$product->status->tone()">{{ $product->status->label() }}</x-ui.badge>
                                <button type="button" wire:click="removeProduct({{ $product->id }})" class="rounded-md p-1 text-ink-subdued hover:bg-black/5" aria-label="Retirer"><flux:icon.x-mark variant="micro" class="size-4" /></button>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.card>
            @endif

            @if ($collectionId)
                <livewire:admin.metafields.editor owner-type="collection" :owner-id="$collectionId" :key="'mf-collection-'.$collectionId" />
            @endif

            <x-admin.seo-card prefix="collections" :preview="$this->seoImagePreview($collectionId ? \App\Models\Collection::find($collectionId) : null)"
                              :auto-label="\App\Support\Seo\SeoImage::automaticLabel('collection')"
                              :media="$seoMediaOpen ? $this->seoMedia : null"
                              :content-fields="['description']" placeholder="Titre de la collection" />

            @if ($collectionId)
                <x-ui.button variant="critical" x-on:click="$dispatch('open-modal', 'delete-collection')">Supprimer la collection</x-ui.button>
            @endif
        </div>

        <div class="space-y-4">
            <x-ui.card title="Publication">
                <x-ui.checkbox wire:model="isPublished" label="Visible sur la boutique en ligne" />
            </x-ui.card>

            <x-admin.layout-template-card kind="collection" :options="$this->layoutTemplateOptions()" />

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
                        <label class="inline-flex h-8 cursor-pointer items-center rounded-full border border-[#d4d4d4] bg-white px-3 text-sm font-semibold shadow-btn hover:bg-surface-hover">
                            Choisir <input type="file" wire:model="image" accept="image/jpeg,image/png,image/webp" class="sr-only">
                        </label>
                        @if ($image || $imagePath)<x-ui.button variant="plain" wire:click="removeImage">Retirer</x-ui.button>@endif
                    </div>
                    @error('image') <p class="text-sm text-critical-ink">{{ $message }}</p> @enderror
                </div>
            </x-ui.card>

            <div class="flex justify-end"><x-ui.button type="submit" variant="primary" loading="save">Enregistrer</x-ui.button></div>
        </div>
    </form>

    @if ($collectionId)
        <x-ui.modal name="delete-collection" title="Supprimer {{ $title }} ?" size="sm">
            Les produits ne seront pas supprimés, seulement retirés de cette collection.
            <x-slot:footer>
                <x-ui.button x-on:click="$dispatch('close-modal', 'delete-collection')">Annuler</x-ui.button>
                <x-ui.button variant="critical" wire:click="delete" loading="delete">Supprimer</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endif
</x-ui.page>
