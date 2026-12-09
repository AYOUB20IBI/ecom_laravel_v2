<x-ui.page title="Produits" full>
    <x-slot:actions>
        <div class="hidden items-center gap-2 sm:flex">
            <x-ui.button x-on:click="$dispatch('open-modal', 'export')">Exporter</x-ui.button>
            <x-ui.button x-on:click="$dispatch('open-modal', 'import')">Importer</x-ui.button>
        </div>
        <div class="sm:hidden">
            <x-ui.dropdown>
                <x-slot:trigger><x-ui.button icon="ellipsis-horizontal" aria-label="Plus d'actions" /></x-slot:trigger>
                <x-ui.dropdown.item icon="arrow-up-tray" x-on:click="$dispatch('open-modal', 'export')">Exporter</x-ui.dropdown.item>
                <x-ui.dropdown.item icon="arrow-down-tray" x-on:click="$dispatch('open-modal', 'import')">Importer</x-ui.dropdown.item>
            </x-ui.dropdown>
        </div>
        <x-ui.button variant="primary" icon="plus" href="{{ route('admin.products.create') }}" wire:navigate>Ajouter<span class="hidden sm:inline">&nbsp;un produit</span></x-ui.button>
    </x-slot:actions>

    @if (! $hasAny)
        <x-ui.card>
            <x-ui.empty-state heading="Ajoutez vos produits" icon="tag">
                Commencez par ajouter des produits à votre boutique, ou importez-les depuis un fichier CSV.
                <x-slot:actions>
                    <x-ui.button x-on:click="$dispatch('open-modal', 'import')">Importer</x-ui.button>
                    <x-ui.button variant="primary" href="{{ route('admin.products.create') }}" wire:navigate>Ajouter un produit</x-ui.button>
                </x-slot:actions>
            </x-ui.empty-state>
        </x-ui.card>
    @else
        <div>
        <x-ui.card :padding="false">
            <div class="border-b border-line">
                <x-ui.tabs :tabs="\App\Livewire\Admin\Products\Index::TABS" model="tab" :current="$tab" />
            </div>

            <x-admin.filter-bar :active="collect([$collection, $type, $vendor, $stock])->filter()->count()">
                <x-slot:search>
                    <x-ui.input wire:model.live.debounce.400ms="search" placeholder="Titre, SKU, code-barres" label="Rechercher" label-hidden search prefix="" maxlength="100" />
                </x-slot:search>
                <x-ui.select wire:model.live="collection" :options="['' => 'Toutes les collections'] + $collections" label="Collection" label-hidden chip class="w-[calc(50%-0.25rem)] sm:w-44" />
                <x-ui.select wire:model.live="type" :options="['' => 'Tous les types'] + $types" label="Type" label-hidden chip class="w-[calc(50%-0.25rem)] sm:w-40" />
                <x-ui.select wire:model.live="vendor" :options="['' => 'Tous les fournisseurs'] + $vendors" label="Fournisseur" label-hidden chip class="w-[calc(50%-0.25rem)] sm:w-44" />
                <x-ui.select wire:model.live="stock" :options="\App\Livewire\Admin\Products\Index::STOCK_FILTERS" label="Stock" label-hidden chip class="w-[calc(50%-0.25rem)] sm:w-40" />
                <x-ui.select wire:model.live="sort" :options="\App\Livewire\Admin\Products\Index::SORTS" label="Trier" label-hidden chip class="w-[calc(50%-0.25rem)] sm:w-44" />
                @if ($search || $collection || $type || $vendor || $stock)
                    <x-ui.button variant="plain" wire:click="clearFilters">Effacer</x-ui.button>
                @endif
            </x-admin.filter-bar>

            @if (count($selected))
                <div class="flex flex-wrap items-center gap-2 border-b border-line bg-surface-subdued px-3 py-2">
                    <span class="text-sm font-semibold">{{ count($selected) }} sélectionné(s)</span>
                    <x-ui.button size="sm" icon="table-cells" wire:click="bulkEdit">Modifier en masse</x-ui.button>
                    <x-ui.button size="sm" wire:click="setStatus('active')">Activer</x-ui.button>
                    <x-ui.button size="sm" wire:click="setStatus('draft')">Brouillon</x-ui.button>
                    <x-ui.button size="sm" wire:click="setStatus('archived')">Archiver</x-ui.button>
                    <x-ui.dropdown align="left">
                        <x-slot:trigger><x-ui.button size="sm" icon-trailing="chevron-down">Plus d'actions</x-ui.button></x-slot:trigger>
                        <x-ui.dropdown.item icon="tag" x-on:click="$dispatch('open-modal', 'bulk-tags')">Ajouter des tags</x-ui.dropdown.item>
                        <x-ui.dropdown.item icon="rectangle-stack" x-on:click="$dispatch('open-modal', 'bulk-collection')">Ajouter à une collection</x-ui.dropdown.item>
                        <x-ui.dropdown.item icon="trash" danger x-on:click="$dispatch('open-modal', 'bulk-delete')">Supprimer</x-ui.dropdown.item>
                    </x-ui.dropdown>
                </div>
            @endif

            @if ($products->isEmpty())
                <x-ui.empty-state heading="Aucun produit trouvé" icon="magnifying-glass">Essayez de modifier les filtres ou la recherche.</x-ui.empty-state>
            @else
                {{-- Phones: one compact row per product, like the orders --}}
                <label class="flex items-center gap-3 border-b border-line px-3 py-2 text-sm text-ink-subdued sm:hidden">
                    <input type="checkbox" class="size-4 cursor-pointer accent-[#303030]" @checked(count($pageIds) && ! array_diff($pageIds, $selected)) wire:click="togglePage($event.target.checked)">
                    Tout sélectionner
                </label>
                <ul class="divide-y divide-line sm:hidden">
                    @foreach ($products as $product)
                        <li wire:key="pm-{{ $product->id }}" class="flex items-center gap-3 px-3 py-2.5">
                            <input type="checkbox" wire:model.live="selected" value="{{ $product->id }}" class="size-4 shrink-0 cursor-pointer accent-[#303030]" aria-label="Sélectionner {{ $product->title }}">
                            <a href="{{ route('admin.products.edit', $product) }}" wire:navigate class="flex min-w-0 flex-1 items-center gap-3">
                                <span class="flex size-11 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-line bg-surface-subdued">
                                    @if ($product->featuredImage)
                                        <img src="{{ $product->featuredImage->url() }}" alt="" class="size-full object-cover" loading="lazy">
                                    @else
                                        <flux:icon.photo variant="micro" class="size-4 text-ink-disabled" />
                                    @endif
                                </span>
                                <span class="min-w-0 flex-1">
                                    <span class="flex items-baseline justify-between gap-2">
                                        <span class="truncate text-sm font-semibold text-ink">{{ $product->title }}</span>
                                        @if ($product->position)
                                            <span class="shrink-0 text-xs font-medium tabular-nums text-ink-subdued" title="Position">#{{ $product->position }}</span>
                                        @endif
                                    </span>
                                    <span class="mt-1 flex items-center justify-between gap-2">
                                        <span @class(['truncate text-xs', 'text-critical-ink' => (int) $product->total_stock <= 0, 'text-ink-subdued' => (int) $product->total_stock > 0])>
                                            {{ (int) $product->total_stock }} en stock{{ $product->variants_count > 1 ? ' · '.$product->variants_count.' variantes' : '' }}
                                        </span>
                                        <x-ui.badge :tone="$product->status->tone()">{{ $product->status->label() }}</x-ui.badge>
                                    </span>
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>

                <x-ui.table class="hidden sm:block">
                    <x-slot:head>
                        <th class="w-8">
                            <input type="checkbox" aria-label="Tout sélectionner" class="size-4 cursor-pointer accent-[#303030]" @checked(count($pageIds) && ! array_diff($pageIds, $selected)) wire:click="togglePage($event.target.checked)">
                        </th>
                        <th class="w-12"></th>
                        <th>Produit</th><th>Statut</th><th>Stock</th><th>Type</th><th>Fournisseur</th><th class="w-24 text-right">Position</th>
                    </x-slot:head>
                    @foreach ($products as $product)
                        <tr wire:key="p-{{ $product->id }}">
                            <td><input type="checkbox" wire:model.live="selected" value="{{ $product->id }}" class="size-4 cursor-pointer accent-[#303030]" aria-label="Sélectionner"></td>
                            <td>
                                <div class="flex size-10 items-center justify-center overflow-hidden rounded-lg border border-line bg-surface-subdued">
                                    @if ($product->featuredImage)
                                        <img src="{{ $product->featuredImage->url() }}" alt="" class="size-full object-cover" loading="lazy">
                                    @else
                                        <flux:icon.photo variant="micro" class="size-4 text-ink-disabled" />
                                    @endif
                                </div>
                            </td>
                            <td><a href="{{ route('admin.products.edit', $product) }}" wire:navigate class="font-semibold hover:underline">{{ $product->title }}</a></td>
                            <td><x-ui.badge :tone="$product->status->tone()">{{ $product->status->label() }}</x-ui.badge></td>
                            <td @class(['text-critical-ink' => (int) $product->total_stock <= 0, 'text-ink-subdued' => (int) $product->total_stock > 0])>
                                {{ (int) $product->total_stock }} en stock
                                @if ($product->variants_count > 1) pour {{ $product->variants_count }} variantes @endif
                            </td>
                            <td class="text-ink-subdued">{{ $product->product_type }}</td>
                            <td class="text-ink-subdued">{{ $product->vendor }}</td>
                            <td class="text-right">
                                <input type="text" inputmode="numeric" maxlength="6" value="{{ $product->position }}" placeholder="—"
                                       wire:key="pos-{{ $product->id }}-{{ $product->position }}"
                                       wire:change="setPosition({{ $product->id }}, $event.target.value)" aria-label="Position de {{ $product->title }}"
                                       class="h-8 w-16 rounded-md border border-transparent bg-transparent px-2 text-right text-sm tabular-nums outline-none hover:border-line focus:border-ink focus:bg-white">
                            </td>
                        </tr>
                    @endforeach
                </x-ui.table>
                <x-admin.list-footer :paginator="$products" />
            @endif
        </x-ui.card>
        </div>
    @endif


    <x-ui.modal name="bulk-tags" title="Ajouter des tags" size="sm">
        <x-ui.input wire:model="bulkTags" label="Tags (séparés par des virgules)" placeholder="été, promo" maxlength="255" />
        <x-slot:footer>
            <x-ui.button x-on:click="$dispatch('close-modal', 'bulk-tags')">Annuler</x-ui.button>
            <x-ui.button variant="primary" wire:click="addTags" loading="addTags">Ajouter</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    <x-ui.modal name="bulk-collection" title="Ajouter à une collection" size="sm">
        <x-ui.select wire:model="bulkCollection" :options="$collections" label="Collection" placeholder="Choisir une collection" />
        <x-slot:footer>
            <x-ui.button x-on:click="$dispatch('close-modal', 'bulk-collection')">Annuler</x-ui.button>
            <x-ui.button variant="primary" wire:click="addToCollection" loading="addToCollection">Ajouter</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    <x-ui.modal name="bulk-delete" title="Supprimer {{ count($selected) }} produit(s) ?" size="sm">
        Les produits seront supprimés de la boutique. Cette action est enregistrée dans l'historique.
        <x-slot:footer>
            <x-ui.button x-on:click="$dispatch('close-modal', 'bulk-delete')">Annuler</x-ui.button>
            <x-ui.button variant="critical" wire:click="deleteSelected" loading="deleteSelected">Supprimer</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    @include('livewire.admin.products.partials.csv-modals')
</x-ui.page>
