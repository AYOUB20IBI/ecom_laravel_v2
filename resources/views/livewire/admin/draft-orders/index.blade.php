@php use App\Support\Money; @endphp
<x-ui.page title="Commandes brouillons" full>
    <x-slot:actions>
        <x-ui.button variant="primary" href="{{ route('admin.draft-orders.create') }}" wire:navigate>Créer une commande</x-ui.button>
    </x-slot:actions>

    @if (! $hasAny)
        <x-ui.card>
            <x-ui.empty-state heading="Créer des commandes manuellement" icon="document-text">
                Utilisez les commandes brouillons pour prendre une commande par téléphone, WhatsApp ou en boutique, puis la convertir en commande.
                <x-slot:actions><x-ui.button variant="primary" href="{{ route('admin.draft-orders.create') }}" wire:navigate>Créer une commande</x-ui.button></x-slot:actions>
            </x-ui.empty-state>
        </x-ui.card>
    @else
        <x-ui.card :padding="false">
            <div class="border-b border-line">
                <x-ui.tabs :tabs="\App\Livewire\Admin\DraftOrders\Index::TABS" model="tab" :current="$currentTab" />
            </div>
            <div class="border-b border-line px-3 py-2">
                <x-ui.input wire:model.live.debounce.400ms="search" placeholder="Rechercher par n°, client, e-mail" label="Rechercher" label-hidden search maxlength="100" />
            </div>

            @if ($drafts->isEmpty())
                <p class="px-4 py-10 text-center text-sm text-ink-subdued">Aucun brouillon trouvé.</p>
            @else
                <x-ui.table>
                    <x-slot:head><th>Brouillon</th><th>Mis à jour</th><th>Client</th><th>Statut</th><th class="text-right">Total</th></x-slot:head>
                    @foreach ($drafts as $draft)
                        <tr wire:key="draft-{{ $draft->id }}" class="hover:bg-surface-hover">
                            <td><a href="{{ route('admin.draft-orders.edit', $draft) }}" wire:navigate class="font-semibold hover:underline">{{ $draft->name() }}</a></td>
                            <td class="whitespace-nowrap text-ink-subdued">{{ $draft->updated_at->translatedFormat('j M, H:i') }}</td>
                            <td>{{ $draft->customer?->name() ?: ($draft->email ?: '—') }}</td>
                            <td>
                                @if ($draft->isOpen())
                                    <x-ui.badge tone="info">Ouvert</x-ui.badge>
                                @else
                                    <x-ui.badge>Terminé</x-ui.badge>
                                    @if ($draft->order)
                                        <a href="{{ route('admin.orders.show', $draft->order) }}" wire:navigate class="ml-1 text-ink-link hover:underline">{{ $draft->order->name() }}</a>
                                    @endif
                                @endif
                            </td>
                            <td class="whitespace-nowrap text-right">{{ $totals[$draft->id] !== null ? Money::format($totals[$draft->id]) : '—' }}</td>
                        </tr>
                    @endforeach
                </x-ui.table>
                <div class="px-4 py-3">{{ $drafts->links() }}</div>
            @endif
        </x-ui.card>
    @endif
</x-ui.page>
