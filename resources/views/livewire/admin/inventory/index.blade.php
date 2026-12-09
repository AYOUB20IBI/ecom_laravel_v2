<x-ui.page title="Stock" full>
    <x-ui.card :padding="false">
        <x-ui.tabs :tabs="\App\Livewire\Admin\Inventory\Index::FILTERS" model="filter" :current="$filter" class="border-b border-line" />
        <div class="border-b border-line px-3 py-2">
            <x-ui.input wire:model.live.debounce.400ms="search" placeholder="Rechercher par produit ou SKU" label="Rechercher" label-hidden search maxlength="100" />
        </div>

        @if ($variants->isEmpty())
            <x-ui.empty-state heading="Aucune variante trouvée" icon="archive-box">Ajoutez des produits pour suivre leur stock ici.</x-ui.empty-state>
        @else
            <x-ui.table>
                <x-slot:head><th class="w-12"></th><th>Produit</th><th>SKU</th><th>Suivi</th><th class="w-40">Disponible</th><th class="w-24"></th></x-slot:head>
                @foreach ($variants as $variant)
                    @php $img = $variant->image ?? $variant->product->featuredImage; @endphp
                    <tr wire:key="v-{{ $variant->id }}-{{ $variant->stock }}">
                        <td>
                            <div class="size-10 overflow-hidden rounded-lg border border-line bg-surface-subdued">
                                @if ($img)<img src="{{ $img->url() }}" alt="" class="size-full object-cover" loading="lazy">@endif
                            </div>
                        </td>
                        <td>
                            <a href="{{ route('admin.products.edit', $variant->product_id) }}" wire:navigate class="font-semibold hover:underline">{{ $variant->product->title }}</a>
                            @if ($variant->title())<p class="text-xs text-ink-subdued">{{ $variant->title() }}</p>@endif
                        </td>
                        <td class="text-ink-subdued">{{ $variant->sku ?? '—' }}</td>
                        <td>@if ($variant->track_inventory)<x-ui.badge tone="info">Suivi</x-ui.badge>@else<x-ui.badge>Non suivi</x-ui.badge>@endif</td>
                        <td>
                            @if ($variant->track_inventory)
                                <input type="number" value="{{ $variant->stock }}" aria-label="Quantité disponible"
                                       @class(['field w-28!', 'text-critical-ink' => $variant->stock <= 0])
                                       @keydown.enter.prevent="$el.blur()"
                                       @change="$wire.setStock({{ $variant->id }}, $el.value)">
                            @else
                                <span class="text-ink-subdued">∞</span>
                            @endif
                        </td>
                        <td><x-ui.button variant="plain" wire:click="showHistory({{ $variant->id }})">Historique</x-ui.button></td>
                    </tr>
                @endforeach
            </x-ui.table>
            @if ($variants->hasPages())<div class="border-t border-line px-4 py-2">{{ $variants->links() }}</div>@endif
        @endif
    </x-ui.card>

    <x-ui.modal name="history" title="Historique du stock" size="lg">
        @if ($this->history->isEmpty())
            <p class="text-ink-subdued">Aucun mouvement de stock.</p>
        @else
            <x-ui.table>
                <x-slot:head><th>Date</th><th>Motif</th><th>Changement</th><th>Après</th><th>Par</th></x-slot:head>
                @foreach ($this->history as $movement)
                    <tr>
                        <td class="text-ink-subdued">{{ $movement->created_at->format('d/m/Y H:i') }}</td>
                        <td>{{ \App\Models\InventoryMovement::REASONS[$movement->reason] ?? $movement->reason }}@if ($movement->order_id) · #{{ $movement->order_id + 1000 }}@endif</td>
                        <td @class(['font-semibold', 'text-success-ink' => $movement->change > 0, 'text-critical-ink' => $movement->change < 0])>{{ $movement->change > 0 ? '+' : '' }}{{ $movement->change }}</td>
                        <td>{{ $movement->stock_after }}</td>
                        <td class="text-ink-subdued">{{ $movement->user?->name ?? 'Système' }}</td>
                    </tr>
                @endforeach
            </x-ui.table>
        @endif
    </x-ui.modal>
</x-ui.page>
