<x-ui.page title="Commandes" full x-data x-on:open-url.window="window.open($event.detail.url, '_blank', 'noopener')">
    <x-slot:actions>
        <x-admin.export-button />
        <x-ui.button x-on:click="$dispatch('open-modal', 'import')">Importer</x-ui.button>
    </x-slot:actions>

    @if (! $hasAny)
        <x-ui.card>
            <x-ui.empty-state heading="Vos commandes apparaîtront ici" icon="inbox">
                Quand un client passe commande sur la boutique, vous la retrouverez ici pour la traiter et suivre son paiement.
            </x-ui.empty-state>
        </x-ui.card>
    @else
        <x-ui.card :padding="false">
            <div class="border-b border-line">
                <x-ui.tabs :tabs="\App\Livewire\Admin\Orders\Index::TABS" model="tab" :current="$tab" />
            </div>

            <x-admin.filter-bar :active="collect([$payment, $fulfillment, $period])->filter()->count()">
                <x-slot:search>
                    <x-ui.input wire:model.live.debounce.400ms="search" placeholder="N°, client, e-mail, téléphone" label="Rechercher" label-hidden search maxlength="100" />
                </x-slot:search>
                <x-ui.select wire:model.live="payment" :options="['' => 'Tous les paiements'] + \App\Enums\FinancialStatus::options()" label="Paiement" label-hidden chip class="w-[calc(50%-0.25rem)] sm:w-48" />
                <x-ui.select wire:model.live="fulfillment" :options="['' => 'Tous les traitements'] + \App\Enums\FulfillmentStatus::options()" label="Traitement" label-hidden chip class="w-[calc(50%-0.25rem)] sm:w-44" />
                <x-admin.date-range :options="\App\Livewire\Admin\Orders\Index::DATES" :period="$period" :from="$from" :to="$to" :label="$rangeLabel" />
                <x-ui.select wire:model.live="sort" :options="\App\Livewire\Admin\Orders\Index::SORTS" label="Trier" label-hidden chip class="w-[calc(50%-0.25rem)] sm:w-44" />
                @if ($search || $payment || $fulfillment || $period)
                    <x-ui.button variant="plain" wire:click="clearFilters">Effacer</x-ui.button>
                @endif
            </x-admin.filter-bar>

            @if (count($selected))
                <div class="flex flex-wrap items-center gap-2 border-b border-line bg-surface-subdued px-3 py-2">
                    <span class="text-sm font-semibold">{{ count($selected) }} sélectionnée(s)</span>
                    <x-ui.button size="sm" wire:click="markConfirmed" loading="markConfirmed">Marquer comme confirmées</x-ui.button>
                    <x-ui.button size="sm" wire:click="markFulfilled" loading="markFulfilled">Marquer comme traitées</x-ui.button>
                    <x-ui.button size="sm" wire:click="markPaid" loading="markPaid">Marquer comme payées</x-ui.button>
                    @if ($tab === 'archived')
                        <x-ui.button size="sm" wire:click="archive(false)">Désarchiver</x-ui.button>
                    @else
                        <x-ui.button size="sm" wire:click="archive">Archiver</x-ui.button>
                    @endif
                    <x-ui.button size="sm" icon="printer" wire:click="print">Imprimer les bons de livraison</x-ui.button>
                </div>
            @endif

            @if ($orders->isEmpty())
                <x-ui.empty-state heading="Aucune commande trouvée" icon="magnifying-glass">Essayez de modifier les filtres ou la recherche.</x-ui.empty-state>
            @else
                {{-- Phones: one compact card per order --}}
                <ul class="divide-y divide-line sm:hidden">
                    @foreach ($orders as $order)
                        <li wire:key="om-{{ $order->id }}" class="flex items-start gap-3 px-3 py-3">
                            <input type="checkbox" wire:model.live="selected" value="{{ $order->id }}" class="mt-1 size-4 shrink-0 cursor-pointer accent-[#303030]" aria-label="Sélectionner {{ $order->name() }}">
                            <a href="{{ route('admin.orders.show', $order) }}" wire:navigate class="min-w-0 flex-1">
                                <span class="flex items-baseline justify-between gap-2">
                                    <span @class(['text-sm font-semibold', 'line-through text-ink-subdued' => $order->isCancelled()])>{{ $order->name() }}</span>
                                    <span class="whitespace-nowrap text-sm font-medium">{{ \App\Support\Money::format($order->total) }}</span>
                                </span>
                                <span class="mt-0.5 flex items-baseline justify-between gap-2 text-xs text-ink-subdued">
                                    <span class="truncate">{{ $order->customer?->name() ?: $order->customerName() }} · {{ (int) $order->items_quantity }} art.</span>
                                    <span class="whitespace-nowrap">{{ $order->placed_at->isToday() ? $order->placed_at->format('H:i') : $order->placed_at->translatedFormat('j M') }}</span>
                                </span>
                                <span class="mt-1.5 flex flex-wrap gap-1">
                                    @if ($order->isCancelled())
                                        <x-ui.badge strike>Annulée</x-ui.badge>
                                    @else
                                        <x-ui.badge :tone="$order->financial_status->tone()" dot>{{ $order->financial_status->label() }}</x-ui.badge>
                                        @if ($order->confirmation_status)
                                            <x-ui.badge :tone="$order->confirmation_status->tone()">{{ $order->confirmation_status->label() }}</x-ui.badge>
                                        @endif
                                    @endif
                                    <x-ui.badge :tone="$order->fulfillment_status->tone()" dot>{{ $order->fulfillment_status->label() }}</x-ui.badge>
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>

                <x-ui.table class="hidden sm:block">
                    <x-slot:head>
                        <th class="w-8"><input type="checkbox" aria-label="Tout sélectionner" class="size-4 cursor-pointer accent-[#303030]" @checked(count($pageIds) && ! array_diff($pageIds, $selected)) wire:click="togglePage($event.target.checked)"></th>
                        <th>Commande</th><th>Date</th><th>Client</th><th class="text-right">Total</th><th>Paiement</th><th>Confirmation</th><th>Traitement</th><th>Articles</th>
                    </x-slot:head>
                    @foreach ($orders as $order)
                        <tr wire:key="o-{{ $order->id }}" @class(['text-ink-subdued' => $order->isCancelled()])>
                            <td><input type="checkbox" wire:model.live="selected" value="{{ $order->id }}" class="size-4 cursor-pointer accent-[#303030]" aria-label="Sélectionner"></td>
                            <td><a href="{{ route('admin.orders.show', $order) }}" wire:navigate @class(['font-semibold hover:underline', 'line-through' => $order->isCancelled()])>{{ $order->name() }}</a></td>
                            <td class="whitespace-nowrap text-ink-subdued">{{ $order->placed_at->isToday() ? "Aujourd'hui à ".$order->placed_at->format('H:i') : $order->placed_at->translatedFormat('j M \à H:i') }}</td>
                            <td class="whitespace-nowrap">{{ $order->customer?->name() ?: $order->customerName() }}</td>
                            <td class="whitespace-nowrap text-right">{{ \App\Support\Money::format($order->total) }}</td>
                            <td>
                                @if ($order->isCancelled())
                                    <x-ui.badge strike>Annulée</x-ui.badge>
                                @else
                                    <x-ui.badge :tone="$order->financial_status->tone()" dot>{{ $order->financial_status->label() }}</x-ui.badge>
                                @endif
                            </td>
                            <td>
                                @if ($order->confirmation_status && ! $order->isCancelled())
                                    <x-ui.badge :tone="$order->confirmation_status->tone()">{{ $order->confirmation_status->label() }}@if ($order->confirmation_attempts) · {{ $order->confirmation_attempts }}@endif</x-ui.badge>
                                @else
                                    <span class="text-ink-subdued">—</span>
                                @endif
                            </td>
                            <td><x-ui.badge :tone="$order->fulfillment_status->tone()" dot>{{ $order->fulfillment_status->label() }}</x-ui.badge></td>
                            <td class="text-ink-subdued">{{ (int) $order->items_quantity }} article{{ (int) $order->items_quantity > 1 ? 's' : '' }}</td>
                        </tr>
                    @endforeach
                </x-ui.table>
                <x-admin.list-footer :paginator="$orders" />
            @endif
        </x-ui.card>
    @endif
    <x-admin.import-modal title="Importer des commandes (CSV ou Excel)" :template="route('admin.orders.import-template')">
            <p class="text-ink-subdued">Utilisez le même fichier que l'export : une ligne par article, les lignes avec le même n° de <strong>Commande</strong> forment une commande.</p>
            <ul class="list-disc space-y-1 pl-5 text-ink-subdued">
                <li>Commande de cette boutique (même n° et même e-mail) : le paiement, le traitement et le suivi sont mis à jour.</li>
                <li>Autre commande (ancienne boutique) : elle est créée avec un nouveau numéro, le n° d'origine est gardé en tag. Les montants du fichier sont repris et le stock n'est pas modifié.</li>
                <li>Le client est retrouvé par e-mail, ou créé.</li>
            </ul>
    </x-admin.import-modal>
</x-ui.page>
