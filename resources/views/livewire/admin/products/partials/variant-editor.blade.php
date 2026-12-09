{{-- Éditeur de variante (b7al Shopify). Les modifications sont enregistrées avec le produit. --}}
@php
    $e = $editingVariant;
    $editing = $e !== null ? ($variants[$e] ?? null) : null;
    $editingName = $editing ? implode(' / ', array_filter([$editing['option1'], $editing['option2'], $editing['option3']])) : '';
    $variantCount = count($variants);
@endphp

<x-ui.modal name="edit-variant" :title="$editing ? 'Modifier la variante · '.$editingName : 'Modifier la variante'" size="lg">
    @if ($editing)
        <div class="grid gap-4 md:grid-cols-[180px_minmax(0,1fr)]" wire:key="variant-editor-{{ $e }}">
            {{-- Image --}}
            <div class="space-y-2">
                <span class="block text-sm font-semibold">Image</span>
                @php $current = collect($images)->firstWhere('key', $editing['image_key'] ?? ''); @endphp
                <div class="flex aspect-square items-center justify-center overflow-hidden rounded-xl border border-line bg-surface-subdued">
                    @if ($current)
                        <img src="{{ Storage::url($current['path']) }}" alt="{{ $current['alt'] }}" class="size-full object-cover">
                    @else
                        <flux:icon.photo class="size-8 text-ink-disabled" />
                    @endif
                </div>
                @if (count($images))
                    <div class="grid grid-cols-4 gap-1.5">
                        <button type="button" wire:click="setVariantImage({{ $e }}, '')" title="Aucune image"
                                @class(['flex aspect-square items-center justify-center rounded-lg border text-ink-subdued', 'border-ink ring-2 ring-ink/20' => ! $current, 'border-line hover:border-line-strong' => $current])>
                            <flux:icon.no-symbol variant="micro" class="size-4" />
                        </button>
                        @foreach ($images as $n => $image)
                            <button type="button" wire:click="setVariantImage({{ $e }}, '{{ $image['key'] }}')" title="Image {{ $n + 1 }}"
                                    @class(['aspect-square overflow-hidden rounded-lg border', 'border-ink ring-2 ring-ink/20' => ($current['key'] ?? null) === $image['key'], 'border-line hover:border-line-strong' => ($current['key'] ?? null) !== $image['key']])>
                                <img src="{{ $image['url'] ?? null ?: Storage::url($image['path']) }}" alt="" class="size-full object-cover">
                            </button>
                        @endforeach
                    </div>
                @else
                    <p class="text-xs text-ink-subdued">Ajoutez des images dans « Médias » pour en associer une à cette variante.</p>
                @endif
            </div>

            <div class="space-y-4">
                {{-- Prix --}}
                <section class="rounded-xl border border-line p-3">
                    <h3 class="mb-3 text-sm font-semibold">Prix</h3>
                    @include('livewire.admin.products.partials.variant-pricing', ['v' => $e])
                </section>

                {{-- Stock --}}
                <section class="space-y-3 rounded-xl border border-line p-3">
                    <h3 class="text-sm font-semibold">Stock</h3>
                    <x-ui.checkbox wire:model.live="variants.{{ $e }}.track_inventory" label="Suivre la quantité" />
                    @if ($editing['track_inventory'] ?? true)
                        <div class="max-w-40"><x-ui.input label="Quantité disponible" type="number" wire:model="variants.{{ $e }}.stock" /></div>
                        <x-ui.checkbox wire:model="variants.{{ $e }}.continue_selling" label="Continuer à vendre en cas de rupture de stock" />
                    @endif
                </section>

                {{-- Identifiants --}}
                <section class="rounded-xl border border-line p-3">
                    <h3 class="mb-3 text-sm font-semibold">Identifiants</h3>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-ui.input label="SKU" wire:model="variants.{{ $e }}.sku" maxlength="80" />
                        <x-ui.input label="EAN / Code-barres" wire:model="variants.{{ $e }}.barcode" inputmode="numeric" maxlength="14" help="8, 12, 13 ou 14 chiffres." />
                    </div>
                </section>

                {{-- Expédition --}}
                <section class="rounded-xl border border-line p-3">
                    <h3 class="mb-3 text-sm font-semibold">Expédition</h3>
                    <div class="max-w-40"><x-ui.input label="Poids" type="number" min="0" wire:model="variants.{{ $e }}.weight_grams" suffix="g" /></div>
                </section>

                {{-- Champs méta (own save; only for a saved variant) --}}
                @if ($editing['id'])
                    <livewire:admin.metafields.editor owner-type="variant" :owner-id="$editing['id']" :key="'mf-variant-'.$editing['id']" />
                @else
                    <p class="text-xs text-ink-subdued">Enregistrez le produit pour ajouter des champs méta à cette variante.</p>
                @endif
            </div>
        </div>
    @endif

    <x-slot:footer>
        <div class="mr-auto flex items-center gap-2">
            <x-ui.button size="sm" icon="chevron-left" :disabled="$e === null || $e <= 0" wire:click="editVariant({{ ($e ?? 0) - 1 }})" aria-label="Variante précédente" />
            <span class="text-xs text-ink-subdued">{{ $e !== null ? ($e + 1).' / '.$variantCount : '' }}</span>
            <x-ui.button size="sm" icon="chevron-right" :disabled="$e === null || $e >= $variantCount - 1" wire:click="editVariant({{ ($e ?? 0) + 1 }})" aria-label="Variante suivante" />
        </div>
        <x-ui.button variant="primary" x-on:click="$dispatch('close-modal', 'edit-variant')">Terminé</x-ui.button>
    </x-slot:footer>
</x-ui.modal>
