@php use App\Support\Money; @endphp
<x-ui.page title="Cartes cadeaux" full>
    <x-slot:actions>
        <x-ui.button variant="primary" href="{{ route('admin.gift-cards.create') }}" wire:navigate>Créer une carte cadeau</x-ui.button>
    </x-slot:actions>

    @if (! $hasAny)
        <x-ui.card>
            <x-ui.empty-state heading="Créez des cartes cadeaux" icon="gift">
                Offrez un montant à un client (geste commercial, remboursement en avoir, cadeau) : il reçoit un code et son solde est suivi ici.
                <x-slot:actions><x-ui.button variant="primary" href="{{ route('admin.gift-cards.create') }}" wire:navigate>Créer une carte cadeau</x-ui.button></x-slot:actions>
            </x-ui.empty-state>
        </x-ui.card>
    @else
        <x-ui.card :padding="false">
            <div class="border-b border-line">
                <x-ui.tabs :tabs="\App\Livewire\Admin\GiftCards\Index::TABS" model="tab" :current="$currentTab" />
            </div>
            <div class="border-b border-line px-3 py-2">
                <x-ui.input wire:model.live.debounce.400ms="search" placeholder="Code complet, 4 derniers caractères ou client" label="Rechercher" label-hidden search maxlength="100" />
            </div>

            @if ($cards->isEmpty())
                <p class="px-4 py-10 text-center text-sm text-ink-subdued">Aucune carte cadeau trouvée.</p>
            @else
                <x-ui.table>
                    <x-slot:head><th>Code</th><th>Statut</th><th>Client</th><th>Créée</th><th>Expire</th><th class="text-right">Solde</th></x-slot:head>
                    @foreach ($cards as $card)
                        <tr wire:key="gc-{{ $card->id }}" class="hover:bg-surface-hover">
                            <td><a href="{{ route('admin.gift-cards.edit', $card) }}" wire:navigate class="font-mono font-semibold hover:underline">•••• {{ $card->last_characters }}</a></td>
                            <td><x-ui.badge :tone="$card->statusTone()">{{ $card->statusLabel() }}</x-ui.badge></td>
                            <td>{{ $card->customer?->name() ?: '—' }}</td>
                            <td class="whitespace-nowrap text-ink-subdued">{{ $card->created_at->translatedFormat('j M Y') }}</td>
                            <td class="whitespace-nowrap text-ink-subdued">{{ $card->expires_on?->translatedFormat('j M Y') ?? 'Jamais' }}</td>
                            <td class="whitespace-nowrap text-right">{{ Money::format($card->balance) }} <span class="text-ink-subdued">/ {{ Money::format($card->initial_value) }}</span></td>
                        </tr>
                    @endforeach
                </x-ui.table>
                <div class="px-4 py-3">{{ $cards->links() }}</div>
            @endif
        </x-ui.card>
    @endif
</x-ui.page>
