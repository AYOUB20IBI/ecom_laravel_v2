@php use App\Payments\Gateways; @endphp
<x-admin.settings-shell title="Paiements">
    <div class="space-y-4">
        <x-ui.card title="Moyens de paiement manuels" :padding="false">
            @php $cod = $methods['cod']; @endphp
            <div class="mt-3 flex flex-wrap items-center gap-3 border-t border-line px-5 py-4">
                <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-surface-selected"><flux:icon.banknotes class="size-5 text-ink-subdued" /></span>
                <div class="min-w-0 flex-1">
                    <p class="flex flex-wrap items-center gap-2 text-sm font-semibold">{{ Gateways::ALL['cod'][0] }} <x-ui.badge :tone="$cod->statusTone()">{{ $cod->statusLabel() }}</x-ui.badge></p>
                    <p class="text-sm text-ink-subdued">{{ Gateways::ALL['cod'][1] }}</p>
                </div>
                <div class="flex items-center gap-2">
                    <x-ui.button size="sm" href="{{ route('admin.settings.payments.edit', 'cod') }}" wire:navigate>Modifier</x-ui.button>
                    <x-ui.button size="sm" wire:click="toggle('cod')">{{ $cod->is_active ? 'Désactiver' : 'Activer' }}</x-ui.button>
                </div>
            </div>
        </x-ui.card>

        <x-ui.card title="Prestataires de paiement en ligne" :padding="false">
            <p class="px-5 pt-1 text-sm text-ink-subdued">Le client est redirigé vers la page sécurisée du prestataire : la boutique ne voit jamais les numéros de carte.</p>
            <ul class="mt-3">
                @foreach (['stripe', 'paypal', 'payzone'] as $key)
                    @php $method = $methods[$key]; @endphp
                    <li class="flex flex-wrap items-center gap-3 border-t border-line px-5 py-4" wire:key="pm-{{ $key }}">
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-surface-selected text-sm font-bold text-ink-subdued">{{ mb_substr(Gateways::ALL[$key][0], 0, 1) }}</span>
                        <div class="min-w-0 flex-1">
                            <p class="flex flex-wrap items-center gap-2 text-sm font-semibold">{{ Gateways::ALL[$key][0] }} <x-ui.badge :tone="$method->statusTone()">{{ $method->statusLabel() }}</x-ui.badge></p>
                            <p class="text-sm text-ink-subdued">
                                @if ($method->isConnected()) Connecté : {{ $method->account_name }} @else {{ Gateways::ALL[$key][1] }} @endif
                            </p>
                        </div>
                        <div class="flex items-center gap-2">
                            <x-ui.button size="sm" :variant="$method->isConnected() ? 'secondary' : 'primary'" href="{{ route('admin.settings.payments.edit', $key) }}" wire:navigate>
                                {{ $method->isConnected() ? 'Gérer' : 'Configurer' }}
                            </x-ui.button>
                            @if ($method->isConnected())
                                <x-ui.button size="sm" wire:click="toggle('{{ $key }}')">{{ $method->is_active ? 'Désactiver' : 'Activer' }}</x-ui.button>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        </x-ui.card>
    </div>
</x-admin.settings-shell>
