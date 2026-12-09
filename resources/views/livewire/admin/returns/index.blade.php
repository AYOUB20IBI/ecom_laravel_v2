<x-ui.page title="Retours" full>
    @if (! $hasAny)
        <x-ui.card>
            <x-ui.empty-state heading="Gérez les retours et les échanges" icon="arrow-uturn-left">
                Ouvrez une commande traitée puis « Créer un retour » : suivez la réception, remettez en stock, remboursez ou créez la commande d'échange.
                <x-slot:actions><x-ui.button href="{{ route('admin.orders.index') }}" wire:navigate>Voir les commandes</x-ui.button></x-slot:actions>
            </x-ui.empty-state>
        </x-ui.card>
    @else
        <x-ui.card :padding="false">
            <div class="border-b border-line">
                <x-ui.tabs :tabs="\App\Livewire\Admin\Returns\Index::TABS" model="tab" :current="$currentTab" />
            </div>
            <div class="border-b border-line px-3 py-2">
                <x-ui.input wire:model.live.debounce.400ms="search" placeholder="Rechercher par n° de commande ou e-mail" label="Rechercher" label-hidden search maxlength="100" />
            </div>

            @if ($returns->isEmpty())
                <p class="px-4 py-10 text-center text-sm text-ink-subdued">Aucun retour trouvé.</p>
            @else
                <x-ui.table>
                    <x-slot:head><th>Retour</th><th>Date</th><th>Client</th><th>Type</th><th>Articles</th><th>Statut</th></x-slot:head>
                    @foreach ($returns as $return)
                        <tr wire:key="ret-{{ $return->id }}" class="hover:bg-surface-hover">
                            <td><a href="{{ route('admin.orders.show', $return->order_id) }}" wire:navigate class="font-semibold hover:underline">{{ $return->name() }}</a></td>
                            <td class="whitespace-nowrap text-ink-subdued">{{ $return->created_at->translatedFormat('j M, H:i') }}</td>
                            <td>{{ $return->order->customerName() }}</td>
                            <td>
                                <x-ui.badge :tone="$return->isExchange() ? 'info' : 'neutral'">{{ $return->typeLabel() }}</x-ui.badge>
                                @if ($return->exchangeOrder)
                                    <a href="{{ route('admin.orders.show', $return->exchangeOrder) }}" wire:navigate class="ml-1 text-ink-link hover:underline">{{ $return->exchangeOrder->name() }}</a>
                                @endif
                            </td>
                            <td>{{ $return->quantity() }}</td>
                            <td><x-ui.badge :tone="$return->statusTone()" dot :strike="$return->status === 'cancelled'">{{ $return->statusLabel() }}</x-ui.badge></td>
                        </tr>
                    @endforeach
                </x-ui.table>
                <div class="px-4 py-3">{{ $returns->links() }}</div>
            @endif
        </x-ui.card>
    @endif
</x-ui.page>
