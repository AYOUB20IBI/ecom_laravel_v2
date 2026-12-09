@php
    use App\Livewire\Admin\Products\BulkEditor;
    $cols = collect(BulkEditor::COLUMNS)->only($columns);
    $statusOptions = \App\Enums\ProductStatus::options();
@endphp
<x-ui.page title="Modifier des produits en masse" :back="route('admin.products.index')" full>
    <x-slot:actions>
        <x-ui.dropdown>
            <x-slot:trigger><x-ui.button icon="view-columns" icon-trailing="chevron-down">Colonnes ({{ count($columns) }})</x-ui.button></x-slot:trigger>
            <div class="w-56 space-y-1 p-2">
                @foreach (BulkEditor::COLUMNS as $key => [$label])
                    <label class="flex cursor-pointer items-center gap-2 rounded-lg px-2 py-1 text-sm hover:bg-surface-hover">
                        <input type="checkbox" wire:model.live="columns" value="{{ $key }}" class="size-4 accent-[#303030]"> {{ $label }}
                    </label>
                @endforeach
            </div>
        </x-ui.dropdown>
        <x-ui.button icon="calculator" x-on:click="$dispatch('open-modal', 'adjust-prices')">Ajuster les prix</x-ui.button>
        <x-ui.button variant="primary" wire:click="save" loading="save">Enregistrer</x-ui.button>
    </x-slot:actions>

    @if ($rows->isEmpty())
        <x-ui.card>
            <x-ui.empty-state heading="Aucun produit sélectionné" icon="table-cells">
                Sélectionnez des produits dans la liste, puis « Modifier en masse ».
                <x-slot:actions><x-ui.button href="{{ route('admin.products.index') }}" wire:navigate>Voir les produits</x-ui.button></x-slot:actions>
            </x-ui.empty-state>
        </x-ui.card>
    @else
        @error('sheet')<p class="mb-3 rounded-xl bg-critical-bg px-4 py-3 text-sm text-critical-ink">{{ $message }}</p>@enderror
        @if ($errors->any() && ! $errors->has('sheet'))
            <p class="mb-3 rounded-xl bg-critical-bg px-4 py-3 text-sm text-critical-ink">Certaines cellules sont invalides (en rouge) : {{ $errors->first() }}</p>
        @endif

        <x-ui.card :padding="false">
            <div class="max-h-[calc(100vh-14rem)] overflow-auto"
                 x-data
                 x-on:keydown.enter.prevent="
                    const el = $event.target; if (!el.dataset.col) return;
                    const cells = [...$root.querySelectorAll('[data-col=&quot;' + el.dataset.col + '&quot;]')];
                    const next = cells[cells.indexOf(el) + ($event.shiftKey ? -1 : 1)];
                    if (next) { next.focus(); next.select?.(); }">
                <table class="w-full border-separate border-spacing-0 text-sm">
                    <thead class="sticky top-0 z-20 bg-surface-subdued text-left text-xs font-semibold text-ink-subdued">
                        <tr>
                            <th class="sticky left-0 z-30 min-w-64 border-b border-r border-line bg-surface-subdued px-3 py-2">Produit / variante</th>
                            @foreach ($cols as $key => [$label])
                                <th @class(['border-b border-line px-2 py-2 whitespace-nowrap', 'min-w-56' => $key === 'title', 'min-w-40' => in_array($key, ['tags', 'product_type', 'vendor', 'status'], true), 'min-w-28' => ! in_array($key, ['title', 'tags', 'product_type', 'vendor', 'status'], true)])>{{ $label }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $product)
                            @php
                                $pKey = 'p'.$product->id;
                                $single = $product->variants->count() === 1 && ! $product->variants->first()->option1;
                            @endphp
                            {{-- Product row (with the variant fields when there is only one variant) --}}
                            <tr wire:key="row-{{ $pKey }}" class="bg-white">
                                <td class="sticky left-0 z-10 border-b border-r border-line bg-white px-3 py-1.5">
                                    <div class="flex items-center gap-2">
                                        <span class="flex size-8 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-line bg-surface-subdued">
                                            @if ($product->featuredImage)<img src="{{ $product->featuredImage->url() }}" alt="" class="size-full object-cover">@else<flux:icon.photo variant="micro" class="size-4 text-ink-disabled" />@endif
                                        </span>
                                        <a href="{{ route('admin.products.edit', $product) }}" wire:navigate class="truncate font-semibold hover:underline">{{ $products[$pKey]['title'] ?? $product->title }}</a>
                                    </div>
                                </td>
                                @foreach ($cols as $key => [$label, $level])
                                    <td class="border-b border-line px-1 py-1">
                                        @if ($level === 'product')
                                            @include('livewire.admin.products.partials.bulk-cell', ['model' => "products.$pKey.$key", 'key' => $key, 'label' => $label, 'statusOptions' => $statusOptions])
                                        @elseif ($single)
                                            @include('livewire.admin.products.partials.bulk-cell', ['model' => 'variants.v'.$product->variants->first()->id.'.'.$key, 'key' => $key, 'label' => $label, 'statusOptions' => $statusOptions])
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                            @unless ($single)
                                @foreach ($product->variants as $variant)
                                    @continue(! isset($variants['v'.$variant->id]))
                                    <tr wire:key="row-v{{ $variant->id }}" class="bg-surface-subdued/40">
                                        <td class="sticky left-0 z-10 border-b border-r border-line bg-[#fafafa] py-1.5 pl-12 pr-3 text-ink-subdued">{{ $variant->title() ?? 'Variante unique' }}</td>
                                        @foreach ($cols as $key => [$label, $level])
                                            <td class="border-b border-line px-1 py-1">
                                                @if ($level === 'variant')
                                                    @include('livewire.admin.products.partials.bulk-cell', ['model' => 'variants.v'.$variant->id.'.'.$key, 'key' => $key, 'label' => $label, 'statusOptions' => $statusOptions])
                                                @endif
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            @endunless
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-ui.card>
        <p class="mt-2 px-1 text-xs text-ink-subdued">{{ $rows->count() }} produit(s) · {{ count($variants) }} variante(s). Entrée : cellule suivante dans la colonne (Maj + Entrée : précédente). Rien n'est enregistré avant « Enregistrer ».</p>
    @endif

    <x-ui.modal name="adjust-prices" title="Ajuster les prix">
        <div class="space-y-4">
            <x-ui.select wire:model="adjustMode" label="Action" :options="[
                'percent_up' => 'Augmenter de (%)', 'percent_down' => 'Baisser de (%)',
                'amount_up' => 'Augmenter de (MAD)', 'amount_down' => 'Baisser de (MAD)', 'set' => 'Fixer le prix à (MAD)',
            ]" />
            <x-ui.input wire:model="adjustValue" label="Valeur" inputmode="decimal" maxlength="12" />
            <p class="text-sm text-ink-subdued">S'applique à la colonne Prix de toutes les variantes affichées. Vérifiez puis cliquez sur « Enregistrer ».</p>
        </div>
        <x-slot:footer>
            <x-ui.button x-on:click="$dispatch('close-modal', 'adjust-prices')">Annuler</x-ui.button>
            <x-ui.button variant="primary" wire:click="adjustPrices" loading="adjustPrices">Appliquer</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</x-ui.page>
