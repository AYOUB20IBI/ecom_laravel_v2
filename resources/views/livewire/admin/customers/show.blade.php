@php use App\Support\Money; @endphp
<x-ui.page :title="$customer->name()" :back="route('admin.customers.index')">
    <x-slot:badges>
        @if ($customer->is_disabled)<x-ui.badge tone="critical">Désactivé</x-ui.badge>@endif
        @if (! $customer->password)<x-ui.badge>Invité</x-ui.badge>@endif
    </x-slot:badges>
    <x-slot:actions>
        <x-ui.dropdown>
            <x-slot:trigger><x-ui.button icon-trailing="chevron-down">Plus d'actions</x-ui.button></x-slot:trigger>
            <x-ui.dropdown.item icon="pencil" x-on:click="$dispatch('open-modal', 'contact')">Modifier les coordonnées</x-ui.dropdown.item>
            <x-ui.dropdown.item :icon="$customer->is_disabled ? 'check-circle' : 'no-symbol'" :danger="! $customer->is_disabled" wire:click="toggleDisabled"
                                wire:confirm="{{ $customer->is_disabled ? 'Réactiver ce compte client ?' : 'Désactiver ce compte ? Le client ne pourra plus se connecter.' }}">
                {{ $customer->is_disabled ? 'Réactiver le compte' : 'Désactiver le compte' }}
            </x-ui.dropdown.item>
        </x-ui.dropdown>
    </x-slot:actions>

    <p class="-mt-2 mb-4 text-sm text-ink-subdued">Client depuis {{ $customer->created_at->diffForHumans(syntax: \Carbon\CarbonInterface::DIFF_ABSOLUTE) }}</p>

    <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_320px]">
        <div class="space-y-4">
            <x-ui.card :padding="false">
                <div class="grid grid-cols-2 divide-line sm:grid-cols-4 sm:divide-x">
                    <div class="px-4 py-3"><p class="text-xs text-ink-subdued">Montant dépensé</p><p class="mt-0.5 font-semibold">{{ Money::format($customer->total_spent) }}</p></div>
                    <div class="px-4 py-3"><p class="text-xs text-ink-subdued">Commandes</p><p class="mt-0.5 font-semibold">{{ $customer->orders_count }}</p></div>
                    <div class="px-4 py-3"><p class="text-xs text-ink-subdued">Panier moyen</p><p class="mt-0.5 font-semibold">{{ Money::format($average) }}</p></div>
                    <div class="px-4 py-3"><p class="text-xs text-ink-subdued">Première commande</p><p class="mt-0.5 font-semibold">{{ $firstOrderAt ? \Illuminate\Support\Carbon::parse($firstOrderAt)->translatedFormat('j M Y') : '—' }}</p></div>
                </div>
            </x-ui.card>

            @if ($lastOrder)
                <x-ui.card title="Dernière commande passée">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            @can('orders')
                                <a href="{{ route('admin.orders.show', $lastOrder) }}" wire:navigate class="font-semibold text-ink-link hover:underline">{{ $lastOrder->name() }}</a>
                            @else
                                <span class="font-semibold">{{ $lastOrder->name() }}</span>
                            @endcan
                            <x-ui.badge :tone="$lastOrder->financial_status->tone()" dot>{{ $lastOrder->financial_status->label() }}</x-ui.badge>
                            <x-ui.badge :tone="$lastOrder->fulfillment_status->tone()" dot>{{ $lastOrder->fulfillment_status->label() }}</x-ui.badge>
                        </div>
                        <span class="font-semibold">{{ Money::format($lastOrder->total) }}</span>
                    </div>
                    <p class="mt-1 text-sm text-ink-subdued">{{ $lastOrder->placed_at->translatedFormat('j F Y \à H:i') }}</p>
                </x-ui.card>
            @endif

            <x-ui.card title="Commandes" :padding="false">
                @if ($orders->isEmpty())
                    <p class="px-4 pb-4 text-sm text-ink-subdued">Ce client n'a pas encore passé de commande.</p>
                @else
                    <x-ui.table>
                        <x-slot:head><th>Commande</th><th>Date</th><th>Paiement</th><th>Traitement</th><th class="text-right">Total</th></x-slot:head>
                        @foreach ($orders as $order)
                            <tr wire:key="co-{{ $order->id }}">
                                <td>
                                    @can('orders')
                                        <a href="{{ route('admin.orders.show', $order) }}" wire:navigate @class(['font-semibold hover:underline', 'line-through' => $order->isCancelled()])>{{ $order->name() }}</a>
                                    @else
                                        {{ $order->name() }}
                                    @endcan
                                </td>
                                <td class="text-ink-subdued">{{ $order->placed_at->translatedFormat('j M Y') }}</td>
                                <td><x-ui.badge :tone="$order->financial_status->tone()" dot>{{ $order->financial_status->label() }}</x-ui.badge></td>
                                <td><x-ui.badge :tone="$order->fulfillment_status->tone()" dot>{{ $order->fulfillment_status->label() }}</x-ui.badge></td>
                                <td class="whitespace-nowrap text-right">{{ Money::format($order->total) }}</td>
                            </tr>
                        @endforeach
                    </x-ui.table>
                    @can('orders')
                        @if ($customer->orders_count > 10)
                            <div class="border-t border-line px-4 py-2"><x-ui.button variant="plain" href="{{ route('admin.orders.index', ['q' => $customer->email]) }}" wire:navigate>Voir toutes les commandes</x-ui.button></div>
                        @endif
                    @endcan
                @endif
            </x-ui.card>

            <x-ui.card title="Notes et tags">
                <form wire:submit="saveNote" class="space-y-3">
                    <x-ui.input label="Note" wire:model="note" multiline rows="3" maxlength="5000" placeholder="Visible uniquement par votre équipe" />
                    <x-ui.input label="Tags" wire:model="tags" placeholder="vip, grossiste" maxlength="500" />
                    <div class="flex justify-end"><x-ui.button type="submit" loading="saveNote">Enregistrer</x-ui.button></div>
                </form>
            </x-ui.card>

            <livewire:admin.metafields.editor owner-type="customer" :owner-id="$customerId" :key="'mf-customer-'.$customerId" />
        </div>

        <div class="space-y-4">
            <x-ui.card title="Client">
                <x-slot:actions><x-ui.button size="sm" variant="tertiary" icon="pencil" aria-label="Modifier" x-on:click="$dispatch('open-modal', 'contact')" /></x-slot:actions>
                <h3 class="text-sm font-semibold">Coordonnées</h3>
                <p class="mt-1 break-all text-sm text-ink-link"><a href="mailto:{{ $customer->email }}" class="hover:underline">{{ $customer->email }}</a></p>
                <p class="text-sm {{ $customer->phone ? '' : 'text-ink-subdued' }}">{{ $customer->phone ?: 'Aucun numéro de téléphone' }}</p>
                <h3 class="mt-4 text-sm font-semibold">Marketing</h3>
                <p class="mt-1">@if ($customer->accepts_marketing)<x-ui.badge tone="success">Abonné aux e-mails</x-ui.badge>@else<x-ui.badge>Non abonné</x-ui.badge>@endif</p>
            </x-ui.card>

            <x-ui.card title="Adresses">
                <x-slot:actions><x-ui.button size="sm" variant="tertiary" icon="plus" aria-label="Ajouter une adresse" wire:click="editAddress" /></x-slot:actions>
                @forelse ($customer->addresses->sortByDesc('is_default') as $addr)
                    <div wire:key="addr-{{ $addr->id }}" class="mb-3 border-b border-line pb-3 text-sm last:mb-0 last:border-0 last:pb-0">
                        @if ($addr->is_default)<x-ui.badge class="mb-1">Par défaut</x-ui.badge>@endif
                        <address class="not-italic leading-relaxed">
                            {{ $addr->first_name }} {{ $addr->last_name }}<br>{{ $addr->address1 }}<br>
                            @if ($addr->address2){{ $addr->address2 }}<br>@endif
                            {{ trim($addr->zip.' '.$addr->city) }}, {{ $addr->country }}
                            @if ($addr->phone)<br>{{ $addr->phone }}@endif
                        </address>
                        <div class="mt-1 flex gap-3">
                            <x-ui.button variant="plain" wire:click="editAddress({{ $addr->id }})">Modifier</x-ui.button>
                            <x-ui.button variant="plain" wire:click="deleteAddress({{ $addr->id }})" wire:confirm="Supprimer cette adresse ?">Supprimer</x-ui.button>
                        </div>
                    </div>
                @empty
                    <p class="text-sm text-ink-subdued">Aucune adresse enregistrée.</p>
                @endforelse
            </x-ui.card>
        </div>
    </div>

    <x-ui.modal name="contact" title="Modifier les coordonnées">
        <form wire:submit="saveContact" class="space-y-4">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-ui.input label="Prénom" wire:model="firstName" maxlength="80" />
                <x-ui.input label="Nom" wire:model="lastName" maxlength="80" />
            </div>
            <x-ui.input label="E-mail" type="email" wire:model="email" maxlength="190" />
            <x-ui.input label="Téléphone" type="tel" wire:model="phone" maxlength="30" />
            <x-ui.checkbox wire:model="acceptsMarketing" label="Le client accepte de recevoir des e-mails marketing" />
        </form>
        <x-slot:footer>
            <x-ui.button x-on:click="$dispatch('close-modal', 'contact')">Annuler</x-ui.button>
            <x-ui.button variant="primary" wire:click="saveContact" loading="saveContact">Enregistrer</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    <x-ui.modal name="address" :title="$addressId ? 'Modifier l\'adresse' : 'Ajouter une adresse'">
        <form wire:submit="saveAddress" class="space-y-4">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-ui.input label="Prénom" wire:model="address.first_name" maxlength="80" />
                <x-ui.input label="Nom" wire:model="address.last_name" maxlength="80" />
            </div>
            <x-ui.input label="Adresse" wire:model="address.address1" maxlength="190" />
            <x-ui.input label="Appartement, étage (facultatif)" wire:model="address.address2" maxlength="190" />
            <div class="grid gap-4 sm:grid-cols-3">
                <x-ui.input label="Ville" wire:model="address.city" maxlength="120" />
                <x-ui.input label="Code postal" wire:model="address.zip" maxlength="20" />
                <x-ui.input label="Pays" wire:model="address.country" maxlength="2" help="Code à 2 lettres" />
            </div>
            <x-ui.input label="Téléphone" type="tel" wire:model="address.phone" maxlength="30" />
            <x-ui.checkbox wire:model="address.is_default" label="Adresse par défaut" />
        </form>
        <x-slot:footer>
            <x-ui.button x-on:click="$dispatch('close-modal', 'address')">Annuler</x-ui.button>
            <x-ui.button variant="primary" wire:click="saveAddress" loading="saveAddress">Enregistrer</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</x-ui.page>
