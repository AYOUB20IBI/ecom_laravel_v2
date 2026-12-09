@php
    $hasOptions = collect($options)->contains(fn ($o) => count($o['values']) > 0);
    $statusEnum = \App\Enums\ProductStatus::from($status);
@endphp

<x-ui.page :title="$productId ? $title : 'Ajouter un produit'" :back="route('admin.products.index')">
    @if ($productId)
        <x-slot:badges><x-ui.badge :tone="$statusEnum->tone()">{{ $statusEnum->label() }}</x-ui.badge></x-slot:badges>
        <x-slot:actions>
            <x-ui.button href="{{ url('/produits/'.$slug) }}" target="_blank" icon="eye">Aperçu</x-ui.button>
        </x-slot:actions>
    @endif

    <x-ui.save-bar save="save" />

    <form wire:submit="save" class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_300px]">
        {{-- ==== Main column ==== --}}
        <div class="space-y-4">
            <x-ui.card>
                <div class="space-y-4">
                    <x-ui.input label="Titre" wire:model.blur="title" placeholder="T-shirt manches courtes" maxlength="190" />
                    <x-ui.rich-editor label="Description" wire:model="description" />
                </div>
            </x-ui.card>

            {{-- Media --}}
            <x-ui.card title="Médias">
                <div x-data="{ over: false }"
                     @dragover.prevent="over = true" @dragleave.prevent="over = false"
                     @drop.prevent="over = false; $wire.uploadMultiple('uploads', $event.dataTransfer.files)">
                    @if (count($images))
                        <div wire:sort="sortImage" class="mb-3 grid grid-cols-3 gap-2 sm:grid-cols-5">
                            @foreach ($images as $i => $image)
                                <div wire:sort:item="{{ $image['key'] }}" wire:key="img-{{ $image['key'] }}"
                                     @class(['group relative aspect-square cursor-grab overflow-hidden rounded-lg border border-line bg-surface-subdued', 'col-span-2 row-span-2' => $i === 0])>
                                    <img src="{{ $image['url'] ?? null ?: Storage::url($image['path']) }}" alt="{{ $image['alt'] }}" class="size-full object-cover" referrerpolicy="no-referrer">
                                    @if (! empty($image['url']))
                                        <span class="absolute bottom-1 left-1 inline-flex items-center gap-1 rounded-md bg-white/90 px-1.5 py-0.5 text-[11px] font-medium shadow" title="{{ $image['url'] }}"><flux:icon.link variant="micro" class="size-3" /> Lien</span>
                                    @endif
                                    <div class="absolute inset-x-1 top-1 flex justify-end gap-1 opacity-0 transition group-hover:opacity-100">
                                        <button type="button" title="Texte alternatif" class="rounded-md bg-white/90 p-1 shadow"
                                                @click="const alt = prompt('Texte alternatif', @js($image['alt'])); if (alt !== null) $wire.setImageAlt(@js($image['key']), alt)">
                                            <flux:icon.pencil variant="micro" class="size-3.5" />
                                        </button>
                                        <button type="button" title="Supprimer" class="rounded-md bg-white/90 p-1 text-critical-ink shadow" wire:click="removeImage('{{ $image['key'] }}')">
                                            <flux:icon.trash variant="micro" class="size-3.5" />
                                        </button>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif

                    <label :class="over ? 'border-ink-link bg-info-bg/40' : 'border-line-strong'"
                           class="flex cursor-pointer flex-col items-center justify-center gap-2 rounded-xl border border-dashed px-4 py-8 text-center hover:bg-surface-hover">
                        <span class="inline-flex h-8 items-center rounded-lg bg-white px-3 text-sm font-semibold shadow-btn">Ajouter des fichiers</span>
                        <span class="text-xs text-ink-subdued">ou glissez-déposez des images (JPG, PNG, WebP — 10 Mo max)</span>
                        <input type="file" multiple accept="image/jpeg,image/png,image/webp,image/gif" wire:model="uploads" class="sr-only">
                    </label>
                    <div class="mt-2 flex justify-center">
                        <button type="button" class="inline-flex items-center gap-1 text-sm font-medium text-ink-link hover:underline" x-on:click="$dispatch('open-modal', 'image-url')">
                            <flux:icon.link variant="micro" class="size-4" /> Ajouter depuis un lien (image externe)
                        </button>
                    </div>
                    <div wire:loading wire:target="uploads" class="mt-2 text-xs text-ink-subdued">Téléversement…</div>
                    @error('uploads.*') <p class="mt-2 text-sm text-critical-ink">{{ $message }}</p> @enderror
                </div>
            </x-ui.card>

            @unless ($hasOptions)
                {{-- Pricing --}}
                <x-ui.card title="Prix">
                    @include('livewire.admin.products.partials.variant-pricing', ['v' => 0])
                </x-ui.card>

                {{-- Inventory --}}
                <x-ui.card title="Stock">
                    <div class="space-y-4">
                        <x-ui.checkbox wire:model.live="variants.0.track_inventory" label="Suivre la quantité" />
                        @if ($variants[0]['track_inventory'] ?? true)
                            <div class="max-w-48"><x-ui.input label="Quantité" type="number" wire:model="variants.0.stock" /></div>
                            <x-ui.checkbox wire:model="variants.0.continue_selling" label="Continuer à vendre en cas de rupture de stock" />
                        @endif
                        <div class="grid gap-4 border-t border-line pt-4 sm:grid-cols-2">
                            <x-ui.input label="SKU (unité de gestion des stocks)" wire:model="variants.0.sku" maxlength="80" />
                            <x-ui.input label="EAN / Code-barres" wire:model="variants.0.barcode" inputmode="numeric" maxlength="14" help="EAN-13, UPC ou GTIN (8, 12, 13 ou 14 chiffres)." />
                        </div>
                    </div>
                </x-ui.card>

                {{-- Shipping --}}
                <x-ui.card title="Expédition">
                    <div class="max-w-48"><x-ui.input label="Poids" type="number" min="0" wire:model="variants.0.weight_grams" suffix="g" /></div>
                </x-ui.card>
            @endunless

            {{-- Variants --}}
            <x-ui.card title="Variantes" :padding="false">
                <div class="space-y-3 px-4 pb-4 pt-3">
                    @foreach ($options as $i => $option)
                        <div class="rounded-lg border border-line p-3" wire:key="opt-{{ $i }}">
                            <div class="flex items-end gap-2">
                                <div class="flex-1"><x-ui.input label="Nom de l'option" wire:model.blur="options.{{ $i }}.name" maxlength="60" /></div>
                                <x-ui.button variant="tertiary" icon="trash" wire:click="removeOption({{ $i }})" aria-label="Supprimer l'option" />
                            </div>
                            <div class="mt-3 flex flex-wrap items-center gap-1.5">
                                @foreach ($option['values'] as $j => $value)
                                    <span class="inline-flex items-center gap-1 rounded-lg bg-surface-selected px-2 py-1 text-xs font-medium" wire:key="opt-{{ $i }}-{{ $j }}">
                                        {{ $value }}
                                        <button type="button" wire:click="removeOptionValue({{ $i }}, {{ $j }})" aria-label="Retirer {{ $value }}" class="text-ink-subdued hover:text-ink"><flux:icon.x-mark variant="micro" class="size-3" /></button>
                                    </span>
                                @endforeach
                                <input type="text" maxlength="60" placeholder="Ajouter une valeur puis Entrée"
                                       class="field h-7! w-56! text-xs!"
                                       @keydown.enter.prevent="$wire.addOptionValue({{ $i }}, $el.value); $el.value = ''"
                                       @blur="if ($el.value) { $wire.addOptionValue({{ $i }}, $el.value); $el.value = '' }">
                            </div>
                            @error("options.$i.values") <p class="mt-1 text-sm text-critical-ink">{{ $message }}</p> @enderror
                            @error("options.$i.name") <p class="mt-1 text-sm text-critical-ink">{{ $message }}</p> @enderror
                        </div>
                    @endforeach

                    @if (count($options) < \App\Livewire\Admin\Products\Form::MAX_OPTIONS)
                        <x-ui.button variant="plain" icon="plus-circle" wire:click="addOption">
                            {{ count($options) ? 'Ajouter une autre option' : 'Ajouter des options comme la taille ou la couleur' }}
                        </x-ui.button>
                    @endif
                </div>

                @if ($hasOptions)
                    @if (count($selectedVariants))
                        <div class="flex items-center gap-2 border-t border-line bg-surface-subdued px-4 py-2">
                            <span class="text-sm font-semibold">{{ count($selectedVariants) }} sélectionnée(s)</span>
                            <x-ui.button size="sm" x-on:click="$dispatch('open-modal', 'bulk-variants')">Modifier en masse</x-ui.button>
                        </div>
                    @endif
                    <x-ui.table class="border-t border-line">
                        <x-slot:head>
                            <th class="w-8"></th><th class="w-12"></th><th>Variante</th><th class="w-32">Prix normal</th><th class="w-32">Prix promo</th><th class="w-24">Stock</th><th class="w-10"></th>
                        </x-slot:head>
                        @foreach ($variants as $v => $variant)
                            @php
                                $thumb = collect($images)->firstWhere('key', $variant['image_key'] ?? '');
                                $rowHasError = $errors->has("variants.$v.*");
                            @endphp
                            <tr wire:key="var-{{ $variant['option1'] }}-{{ $variant['option2'] }}-{{ $variant['option3'] }}" @class(['bg-critical-bg/40' => $rowHasError])>
                                <td><input type="checkbox" wire:model.live="selectedVariants" value="{{ $v }}" class="size-4 accent-[#303030]" aria-label="Sélectionner"></td>
                                <td>
                                    <button type="button" wire:click="editVariant({{ $v }})" class="flex size-10 items-center justify-center overflow-hidden rounded-lg border border-line bg-surface-subdued hover:border-line-strong" aria-label="Image de la variante">
                                        @if ($thumb)
                                            <img src="{{ Storage::url($thumb['path']) }}" alt="" class="size-full object-cover">
                                        @else
                                            <flux:icon.photo variant="micro" class="size-4 text-ink-subdued" />
                                        @endif
                                    </button>
                                </td>
                                <td>
                                    <button type="button" wire:click="editVariant({{ $v }})" class="text-left">
                                        <span class="block font-medium hover:underline">{{ implode(' / ', array_filter([$variant['option1'], $variant['option2'], $variant['option3']])) }}</span>
                                        <span class="block text-xs whitespace-nowrap text-ink-subdued">
                                            {{ ($variant['sku'] ?? '') !== '' ? 'SKU '.$variant['sku'] : 'Sans SKU' }}@if (($variant['barcode'] ?? '') !== '') · EAN {{ $variant['barcode'] }}@endif
                                        </span>
                                        @if ($rowHasError)<span class="block text-xs text-critical-ink">Corriger cette variante</span>@endif
                                    </button>
                                </td>
                                <td>
                                    <input wire:model="variants.{{ $v }}.regular_price" inputmode="decimal" class="field" aria-label="Prix normal">
                                    @error("variants.$v.regular_price") <p class="text-xs text-critical-ink">{{ $message }}</p> @enderror
                                </td>
                                <td>
                                    <input wire:model="variants.{{ $v }}.sale_price" inputmode="decimal" class="field" placeholder="—" aria-label="Prix promo">
                                    @error("variants.$v.sale_price") <p class="text-xs text-critical-ink">{{ $message }}</p> @enderror
                                </td>
                                <td>
                                    <input wire:model="variants.{{ $v }}.stock" type="number" class="field" aria-label="Stock" @disabled(! ($variant['track_inventory'] ?? true))>
                                    @error("variants.$v.stock") <p class="text-xs text-critical-ink">{{ $message }}</p> @enderror
                                </td>
                                <td>
                                    <x-ui.button variant="tertiary" size="sm" icon="pencil-square" wire:click="editVariant({{ $v }})" aria-label="Modifier la variante" />
                                </td>
                            </tr>
                        @endforeach
                    </x-ui.table>
                @endif
            </x-ui.card>

            @if ($productId)
                <livewire:admin.metafields.editor owner-type="product" :owner-id="$productId" :key="'mf-product-'.$productId" />
            @endif

            <x-admin.seo-card prefix="produits" :preview="$this->seoImagePreview($productId ? \App\Models\Product::with('images')->find($productId) : null)"
                              :auto-label="\App\Support\Seo\SeoImage::automaticLabel('product')"
                              :media="$seoMediaOpen ? $this->seoMedia : null"
                              :content-fields="['description']" placeholder="Titre du produit" />

            @if ($productId)
                <div class="flex justify-start">
                    <x-ui.button variant="critical" x-on:click="$dispatch('open-modal', 'delete-product')">Supprimer le produit</x-ui.button>
                </div>
            @endif
        </div>

        {{-- ==== Side column ==== --}}
        <div class="space-y-4">
            <x-ui.card title="Statut">
                <x-ui.select wire:model="status" :options="\App\Enums\ProductStatus::options()" label="Statut" label-hidden />
            </x-ui.card>

            <x-admin.layout-template-card kind="product" :options="$this->layoutTemplateOptions()" />

            <x-ui.card title="Organisation du produit" :clip="false">
                <div class="space-y-4">
                    <x-ui.combobox label="Type de produit" wire:model="productType" :options="$productTypes" :max="120" placeholder="Rechercher ou saisir un type" />
                    <x-ui.combobox label="Fournisseur" wire:model="vendor" :options="$vendors" :max="120" placeholder="Rechercher ou saisir un fournisseur" />
                    <x-ui.combobox label="Collections" wire:model="collectionIds" :options="$allCollections" multiple placeholder="Rechercher des collections" />
                    <x-ui.combobox label="Tags" wire:model="tags" :options="$allTags" multiple creatable :max="40" placeholder="Rechercher ou créer des tags" />
                    <x-ui.input label="Position" wire:model="position" inputmode="numeric" maxlength="6" placeholder="Non classé"
                                help="1 = affiché en premier dans la boutique et la liste. Vide = après les produits classés." />
                </div>
            </x-ui.card>

            @include('livewire.admin.products.partials.categories-card')

            <div class="flex justify-end">
                <x-ui.button type="submit" variant="primary" loading="save">Enregistrer</x-ui.button>
            </div>
        </div>
    </form>

    <x-ui.modal name="bulk-variants" title="Modifier les variantes sélectionnées" size="sm">
        <div class="space-y-3">
            <x-ui.input label="Prix normal" wire:model="bulkPrice" inputmode="decimal" :suffix="$currency" help="Laisser vide pour ne pas changer." />
            <x-ui.input label="Prix promo" wire:model="bulkSalePrice" inputmode="decimal" :suffix="$currency" help="Laisser vide pour ne pas changer." />
            <x-ui.input label="Stock" type="number" wire:model="bulkStock" help="Laisser vide pour ne pas changer." />
        </div>
        <x-slot:footer>
            <x-ui.button x-on:click="$dispatch('close-modal', 'bulk-variants')">Annuler</x-ui.button>
            <x-ui.button variant="primary" wire:click="applyBulk">Appliquer</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    @include('livewire.admin.products.partials.variant-editor')

    @if ($productId)
        <x-ui.modal name="delete-product" title="Supprimer {{ $title }} ?" size="sm">
            Le produit sera retiré de la boutique et des collections.
            <x-slot:footer>
                <x-ui.button x-on:click="$dispatch('close-modal', 'delete-product')">Annuler</x-ui.button>
                <x-ui.button variant="critical" wire:click="delete" loading="delete">Supprimer</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endif
    <x-ui.modal name="image-url" title="Ajouter une image depuis un lien" size="sm">
        <div class="space-y-2 text-sm">
            <x-ui.input label="Lien de l'image" wire:model="imageUrl" type="url" placeholder="https://exemple.com/image.jpg" maxlength="2048" wire:keydown.enter="addImageUrl" />
            <p class="text-xs text-ink-subdued">L'image reste hébergée sur l'autre site (elle n'est pas téléversée) : si elle y est supprimée, elle disparaît aussi de la boutique. Lien en https uniquement.</p>
        </div>
        <x-slot:footer>
            <x-ui.button x-on:click="$dispatch('close-modal', 'image-url')">Annuler</x-ui.button>
            <x-ui.button variant="primary" wire:click="addImageUrl" loading="addImageUrl">Ajouter</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</x-ui.page>
