@php use App\Support\Money; @endphp
<x-ui.page title="Clients" full>
    <x-slot:actions>
        <x-admin.export-button />
        <x-ui.button x-on:click="$dispatch('open-modal', 'import')">Importer</x-ui.button>
        <x-ui.button variant="primary" x-on:click="$dispatch('open-modal', 'new-customer')">Ajouter un client</x-ui.button>
    </x-slot:actions>

    @if (! $hasAny)
        <x-ui.card>
            <x-ui.empty-state heading="Tout ce qui concerne vos clients" icon="users">
                Les clients sont ajoutés automatiquement à chaque commande. Vous pouvez aussi les ajouter manuellement.
                <x-slot:actions><x-ui.button variant="primary" x-on:click="$dispatch('open-modal', 'new-customer')">Ajouter un client</x-ui.button></x-slot:actions>
            </x-ui.empty-state>
        </x-ui.card>
    @else
        <x-ui.card :padding="false">
            <div class="flex items-center gap-3 border-b border-line px-4 py-2.5 text-sm">
                <span class="font-semibold">{{ number_format($total, 0, ',', ' ') }} client(s)</span>
                <span class="text-ink-subdued">100 % de votre base</span>
            </div>
            <x-admin.filter-bar :active="collect([$marketing, $orders])->filter()->count()">
                <x-slot:search>
                    <x-ui.input wire:model.live.debounce.400ms="search" placeholder="Nom, e-mail, téléphone" label="Rechercher" label-hidden search maxlength="100" />
                </x-slot:search>
                <x-ui.select wire:model.live="marketing" :options="\App\Livewire\Admin\Customers\Index::MARKETING" label="Marketing" label-hidden chip class="w-[calc(50%-0.25rem)] sm:w-44" />
                <x-ui.select wire:model.live="orders" :options="\App\Livewire\Admin\Customers\Index::ORDERS" label="Commandes" label-hidden chip class="w-[calc(50%-0.25rem)] sm:w-48" />
                <x-ui.select wire:model.live="sort" :options="\App\Livewire\Admin\Customers\Index::SORTS" label="Trier" label-hidden chip class="w-[calc(50%-0.25rem)] sm:w-48" />
            </x-admin.filter-bar>

            @if ($customers->isEmpty())
                <x-ui.empty-state heading="Aucun client trouvé" icon="magnifying-glass">Essayez de modifier les filtres ou la recherche.</x-ui.empty-state>
            @else
                <ul class="divide-y divide-line sm:hidden">
                    @foreach ($customers as $customer)
                        <li wire:key="cm-{{ $customer->id }}">
                            <a href="{{ route('admin.customers.show', $customer) }}" wire:navigate class="flex items-center gap-3 px-3 py-3">
                                <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-surface-selected text-xs font-semibold text-ink-subdued">{{ mb_strtoupper(mb_substr($customer->first_name, 0, 1).mb_substr($customer->last_name, 0, 1)) }}</span>
                                <span class="min-w-0 flex-1">
                                    <span class="flex items-baseline justify-between gap-2">
                                        <span class="truncate text-sm font-semibold">{{ $customer->name() }}</span>
                                        <span class="whitespace-nowrap text-sm">{{ Money::format($customer->total_spent) }}</span>
                                    </span>
                                    <span class="flex items-baseline justify-between gap-2 text-xs text-ink-subdued">
                                        <span class="truncate">{{ $customer->defaultAddress?->city ?: $customer->email }}</span>
                                        <span class="whitespace-nowrap">{{ $customer->orders_count }} cmd</span>
                                    </span>
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>

                <x-ui.table class="hidden sm:block">
                    <x-slot:head><th>Nom du client</th><th>Abonnement e-mail</th><th>Ville</th><th class="text-right">Commandes</th><th class="text-right">Montant dépensé</th></x-slot:head>
                    @foreach ($customers as $customer)
                        <tr wire:key="c-{{ $customer->id }}">
                            <td>
                                <a href="{{ route('admin.customers.show', $customer) }}" wire:navigate class="font-semibold hover:underline">{{ $customer->name() }}</a>
                                <span class="block text-xs text-ink-subdued">{{ $customer->email }}</span>
                            </td>
                            <td>@if ($customer->accepts_marketing)<x-ui.badge tone="success">Abonné</x-ui.badge>@else<x-ui.badge>Non abonné</x-ui.badge>@endif
                                @if ($customer->is_disabled)<x-ui.badge tone="critical">Désactivé</x-ui.badge>@endif</td>
                            <td class="whitespace-nowrap text-ink-subdued">{{ $customer->defaultAddress ? $customer->defaultAddress->city.', '.$customer->defaultAddress->country : '—' }}</td>
                            <td class="whitespace-nowrap text-right">{{ $customer->orders_count }} commande{{ $customer->orders_count > 1 ? 's' : '' }}</td>
                            <td class="whitespace-nowrap text-right">{{ Money::format($customer->total_spent) }}</td>
                        </tr>
                    @endforeach
                </x-ui.table>
                <x-admin.list-footer :paginator="$customers" />
            @endif
        </x-ui.card>
    @endif

    <x-ui.modal name="new-customer" title="Ajouter un client">
        <form wire:submit="create" class="space-y-4">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-ui.input label="Prénom" wire:model="firstName" maxlength="80" />
                <x-ui.input label="Nom" wire:model="lastName" maxlength="80" />
            </div>
            <x-ui.input label="E-mail" type="email" wire:model="email" maxlength="190" />
            <x-ui.input label="Téléphone" type="tel" wire:model="phone" maxlength="30" />
            <x-ui.checkbox wire:model="acceptsMarketing" label="Le client accepte de recevoir des e-mails marketing" />
        </form>
        <x-slot:footer>
            <x-ui.button x-on:click="$dispatch('close-modal', 'new-customer')">Annuler</x-ui.button>
            <x-ui.button variant="primary" wire:click="create" loading="create">Enregistrer</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
    <x-admin.import-modal title="Importer des clients (CSV ou Excel)" :template="route('admin.customers.import-template')">
            <p class="text-ink-subdued">Colonnes : <code class="text-xs">Prénom, Nom, E-mail, Téléphone, Adresse, Complément, Ville, Code postal, Pays, Marketing, Tags, Note</code> (le fichier de l'export convient).</p>
            <ul class="list-disc space-y-1 pl-5 text-ink-subdued">
                <li>Un client existant (même e-mail) est mis à jour ; une cellule vide garde la valeur actuelle.</li>
                <li>Les clients importés n'ont pas de mot de passe : ils peuvent en créer un avec « Mot de passe oublié ».</li>
            </ul>
    </x-admin.import-modal>
</x-ui.page>
