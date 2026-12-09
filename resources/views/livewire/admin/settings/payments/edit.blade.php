<x-ui.page :title="$method->label()" :back="route('admin.settings.payments')" narrow>
    <x-slot:badges><x-ui.badge :tone="$method->statusTone()">{{ $method->statusLabel() }}</x-ui.badge></x-slot:badges>
    @if ($method->isConnected())
        <x-slot:actions>
            <x-ui.button :variant="$method->is_active ? 'secondary' : 'primary'" wire:click="toggleActive">{{ $method->is_active ? 'Désactiver' : 'Activer' }}</x-ui.button>
        </x-slot:actions>
    @endif

    <p class="-mt-2 mb-4 text-sm text-ink-subdued">{{ $description }}</p>

    <form wire:submit="save" class="space-y-4">
        @if ($method->isCashOnDelivery())
            <x-ui.card title="Paiement à la livraison">
                <div class="space-y-4">
                    <x-ui.input label="Détails supplémentaires" wire:model="details" maxlength="255" placeholder="Prévoyez l'appoint"
                                help="Affiché sous le moyen de paiement au moment de la commande." />
                    <x-ui.input label="Instructions de paiement" wire:model="instructions" multiline rows="3" maxlength="1000"
                                help="Affichées sur la page de confirmation et dans l'e-mail de commande." />
                </div>
            </x-ui.card>
        @else
            {{-- Connexion --}}
            <x-ui.card title="Connexion">
                @if ($method->isConnected())
                    <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-success-bg px-4 py-3">
                        <div class="text-sm">
                            <p class="font-semibold text-success-ink">Connecté{{ $method->connection === 'oauth' ? ' avec votre compte '.$method->label() : ' avec vos clés' }}</p>
                            <p class="text-ink">{{ $method->account_name }} · {{ $method->isLive() ? 'Mode réel' : 'Mode test' }}</p>
                        </div>
                        <x-ui.button size="sm" variant="tertiary" wire:click="disconnect" wire:confirm="Déconnecter {{ $method->label() }} ? Les clés enregistrées seront supprimées et ce moyen de paiement désactivé.">Déconnecter</x-ui.button>
                    </div>
                @elseif ($verifyError)
                    <p class="mb-4 rounded-xl bg-critical-bg px-4 py-3 text-sm text-critical-ink">{{ $verifyError }}</p>
                @endif

                <div x-data="{
                        manual: @js(! $oauth || $method->connection === 'manual'),
                        opened: false,
                        login(url) {
                            const popup = window.open(url, 'payment-login', 'popup,width=520,height=760');
                            if (! popup && @js($oauth)) { window.location.href = url; return; }
                            if (! popup) { window.open(url, '_blank', 'noopener'); }
                            this.opened = true;
                        },
                     }"
                     x-on:storage.window="if ($event.key === 'integration-connected') window.location.reload()"
                     @class(['mt-4' => $method->isConnected()])>
                    @if ($loginUrl && ! $method->isConnected())
                        <div class="mt-1 rounded-xl border border-line px-4 py-5 text-center">
                            <x-ui.button variant="primary" icon="arrow-top-right-on-square" data-login-url="{{ $loginUrl }}" x-on:click="login($el.dataset.loginUrl)">Se connecter avec {{ $method->label() }}</x-ui.button>
                            <p class="mt-3 text-sm text-ink-subdued" x-show="! opened">
                                @if ($oauth)
                                    Une fenêtre {{ $method->label() }} s'ouvre : connectez-vous et autorisez la boutique. C'est tout.
                                @else
                                    Une fenêtre {{ $method->label() }} s'ouvre : connectez-vous, puis copiez vos clés {{ $mode === 'live' ? '' : 'de test ' }}ci-dessous.
                                @endif
                            </p>
                            <p class="mt-3 text-sm font-medium text-ink" x-show="opened" x-cloak>
                                @if ($oauth)
                                    Terminez la connexion dans la fenêtre {{ $method->label() }}. Cette page se met à jour toute seule.
                                @elseif ($provider === 'stripe')
                                    Dans Stripe › Développeurs › Clés API : copiez la clé publiable et la clé secrète ici.
                                @else
                                    Dans PayPal › Apps & Credentials : ouvrez votre application (ou créez-en une) et copiez le Client ID et le Secret ici.
                                @endif
                            </p>
                        </div>
                        <p class="my-4 flex items-center gap-3 text-xs font-medium uppercase tracking-wide text-ink-subdued before:h-px before:flex-1 before:bg-line after:h-px after:flex-1 after:bg-line">ou saisissez vos clés</p>
                    @endif

                    @if ($oauth && $method->isConnected())
                        <button type="button" class="text-sm font-medium text-ink-link hover:underline" @click="manual = !manual" x-show="!manual">Saisir des clés manuellement</button>
                    @endif
                    <div class="space-y-4" x-show="manual" x-cloak>
                        <x-ui.select label="Mode" wire:model.live="mode" :options="['test' => 'Test (sandbox) : aucun vrai paiement', 'live' => 'Réel : les clients sont débités']" />
                        @foreach ($fields as $field => [$label, $secret, $help])
                            <x-ui.input :label="$label" wire:model="credentials.{{ $field }}" :type="$secret ? 'password' : 'text'" autocomplete="off"
                                        maxlength="{{ $secret ? 500 : 255 }}" :help="$help"
                                        :placeholder="$secret && $method->credential($field) ? '•••••••• (enregistrée)' : ''" />
                        @endforeach
                        <p class="text-xs text-ink-subdued">Les clés sont chiffrées et ne sont jamais réaffichées. Laissez une clé secrète vide pour garder celle enregistrée.</p>
                    </div>
                </div>
            </x-ui.card>

            @if ($needsRate)
                <x-ui.card title="Devise PayPal">
                    <p class="mb-3 text-sm text-ink-subdued">PayPal n'accepte pas le {{ $storeCurrency }} : le total est converti avec ce taux au moment du paiement.</p>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-ui.select label="Devise encaissée" wire:model="paypalCurrency" :options="\App\Payments\Gateways\PayPal::CURRENCIES" />
                        <x-ui.input label="Taux : 1 {{ $storeCurrency }} =" wire:model="paypalRate" inputmode="decimal" maxlength="13" placeholder="0.092" :suffix="$paypalCurrency" />
                    </div>
                </x-ui.card>
            @endif

            @if ($webhookUrl)
                <x-ui.card title="Notifications de paiement (webhook)">
                    <p class="text-sm text-ink-subdued">
                        @if ($provider === 'payzone')
                            Cette adresse est envoyée à Payzone avec chaque paiement : rien à configurer.
                        @elseif ($provider === 'stripe')
                            Dans Stripe › Développeurs › Webhooks, ajoutez cette adresse avec l'événement <code class="text-xs">checkout.session.completed</code>, puis copiez son secret ci-dessus.
                        @else
                            Dans PayPal › Apps & Credentials › votre application › Webhooks, ajoutez cette adresse avec l'événement <code class="text-xs">PAYMENT.CAPTURE.COMPLETED</code>, puis copiez son ID ci-dessus.
                        @endif
                    </p>
                    <div class="mt-3 flex items-center gap-2" x-data="{ copied: false }">
                        <code class="min-w-0 flex-1 truncate rounded-lg bg-surface-subdued px-3 py-2 text-xs">{{ $webhookUrl }}</code>
                        <x-ui.button size="sm" icon="clipboard" x-on:click="copied = await $copy(@js($webhookUrl), 'Adresse copiée')"><span x-text="copied ? 'Copié' : 'Copier'"></span></x-ui.button>
                    </div>
                </x-ui.card>
            @endif
        @endif

        <div class="flex justify-end gap-2">
            @if (! $method->isCashOnDelivery() && ! empty($method->credentials))
                <x-ui.button wire:click="verify" loading="verify">Tester la connexion</x-ui.button>
            @endif
            <x-ui.button type="submit" variant="primary" loading="save">Enregistrer</x-ui.button>
        </div>
    </form>
</x-ui.page>
