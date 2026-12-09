@php use App\Support\Money; @endphp
<x-ui.page :title="$card ? $card->maskedCode() : 'Créer une carte cadeau'" :back="route('admin.gift-cards.index')">
    @if ($card)
        <x-slot:badges><x-ui.badge :tone="$card->statusTone()">{{ $card->statusLabel() }}</x-ui.badge></x-slot:badges>
        <x-slot:actions>
            <x-ui.button wire:click="toggleDisabled" wire:confirm="{{ $card->disabled_at ? 'Réactiver cette carte ?' : 'Désactiver cette carte ? Elle ne pourra plus être utilisée.' }}">{{ $card->disabled_at ? 'Réactiver' : 'Désactiver' }}</x-ui.button>
        </x-slot:actions>
    @endif

    @if ($newCode)
        <div class="mb-4 rounded-xl border border-success-ink/30 bg-success-bg px-4 py-3" x-data="{ copied: false }">
            <p class="text-sm font-semibold text-success-ink">Carte créée. Notez le code : il ne sera plus affiché en entier.</p>
            <div class="mt-2 flex items-center gap-3">
                <code class="rounded-lg bg-white px-3 py-1.5 font-mono text-lg tracking-wider">{{ $newCode }}</code>
                <x-ui.button size="sm" icon="clipboard" x-on:click="copied = await $copy(@js($newCode), 'Code copié')"><span x-text="copied ? 'Copié' : 'Copier'"></span></x-ui.button>
            </div>
        </div>
    @endif

    <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_320px]">
        <div class="space-y-4">
            @if (! $card)
                <x-ui.card title="Détails de la carte cadeau">
                    <div class="space-y-4">
                        <div class="flex items-end gap-2">
                            <div class="flex-1"><x-ui.input label="Code" wire:model="code" maxlength="30" class="font-mono" help="Entre 8 et 20 lettres ou chiffres. Il ne sera affiché en entier qu'une seule fois." /></div>
                            <x-ui.button wire:click="generate">Générer</x-ui.button>
                        </div>
                        <div class="max-w-xs"><x-ui.input label="Valeur initiale" wire:model.live.debounce.300ms="initialValue" suffix="MAD" inputmode="decimal" /></div>
                    </div>
                </x-ui.card>
            @else
                <x-ui.card title="Solde">
                    <div class="flex items-end justify-between gap-4">
                        <div>
                            <p class="text-2xl font-semibold">{{ Money::format($card->balance) }}</p>
                            <p class="text-sm text-ink-subdued">sur {{ Money::format($card->initial_value) }} émis</p>
                        </div>
                        @unless ($card->disabled_at)
                            <x-ui.button x-on:click="$dispatch('open-modal', 'adjust-balance')">Ajuster le solde</x-ui.button>
                        @endunless
                    </div>
                </x-ui.card>

                <x-ui.card title="Historique" :padding="false">
                    <x-ui.table>
                        <x-slot:head><th>Date</th><th>Détail</th><th>Par</th><th class="text-right">Montant</th></x-slot:head>
                        @foreach ($card->transactions as $tx)
                            <tr wire:key="tx-{{ $tx->id }}">
                                <td class="whitespace-nowrap text-ink-subdued">{{ $tx->created_at->translatedFormat('j M Y, H:i') }}</td>
                                <td>
                                    {{ $tx->note ?: ($tx->amount > 0 ? 'Crédit' : 'Débit') }}
                                    @if ($tx->order)<a href="{{ route('admin.orders.show', $tx->order) }}" wire:navigate class="ml-1 text-ink-link hover:underline">{{ $tx->order->name() }}</a>@endif
                                </td>
                                <td class="text-ink-subdued">{{ $tx->user?->name ?? '—' }}</td>
                                <td @class(['whitespace-nowrap text-right', 'text-success-ink' => $tx->amount > 0])>{{ $tx->amount > 0 ? '+' : '−' }}{{ Money::format(abs($tx->amount)) }}</td>
                            </tr>
                        @endforeach
                    </x-ui.table>
                </x-ui.card>
            @endif
        </div>

        <div class="space-y-4">
            <x-ui.card title="Client">
                <x-ui.input label="E-mail du client" wire:model="customerEmail" type="email" maxlength="190" placeholder="client@exemple.ma" help="Facultatif. Le client doit déjà exister." />
                @if ($card?->customer)
                    <p class="mt-2 text-sm">
                        @can('customers')
                            <a href="{{ route('admin.customers.show', $card->customer) }}" wire:navigate class="text-ink-link hover:underline">{{ $card->customer->name() }}</a>
                        @else
                            {{ $card->customer->name() }}
                        @endcan
                    </p>
                @endif
                @unless ($card)
                    <div class="mt-3"><x-ui.checkbox wire:model="sendEmail" label="Envoyer le code au client par e-mail" /></div>
                @endunless
            </x-ui.card>

            <x-ui.card title="Date d'expiration">
                <x-ui.date-picker label="Expire le" wire:model="expiresOn" help="Laissez vide : n'expire jamais." />
            </x-ui.card>

            <x-ui.card title="Note interne">
                <x-ui.input label="Note" label-hidden wire:model="note" multiline rows="3" maxlength="1000" placeholder="Ex. : geste commercial pour la commande #1042" />
            </x-ui.card>

            <div class="flex justify-end"><x-ui.button variant="primary" wire:click="save" loading="save">{{ $card ? 'Enregistrer' : 'Créer la carte cadeau' }}</x-ui.button></div>
        </div>
    </div>

    @if ($card)
        <x-ui.modal name="adjust-balance" title="Ajuster le solde">
            <div class="space-y-4">
                <div class="grid grid-cols-2 gap-2">
                    <label class="flex items-center gap-2 text-sm"><input type="radio" wire:model.live="adjustDirection" value="credit" class="accent-[#303030]"> Ajouter</label>
                    <label class="flex items-center gap-2 text-sm"><input type="radio" wire:model.live="adjustDirection" value="debit" class="accent-[#303030]"> Retirer (utilisation)</label>
                </div>
                <x-ui.input label="Montant" wire:model="adjustAmount" suffix="MAD" inputmode="decimal" :help="'Solde actuel : '.Money::format($card->balance)" />
                <x-ui.input label="Motif (facultatif)" wire:model="adjustNote" maxlength="255" placeholder="Ex. : utilisée en boutique" />
            </div>
            <x-slot:footer>
                <x-ui.button x-on:click="$dispatch('close-modal', 'adjust-balance')">Annuler</x-ui.button>
                <x-ui.button variant="primary" wire:click="adjust" loading="adjust">Enregistrer</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endif
</x-ui.page>
