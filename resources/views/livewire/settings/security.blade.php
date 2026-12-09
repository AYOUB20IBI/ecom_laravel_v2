<x-admin.profile-shell title="Sécurité">
    {{-- Mot de passe --}}
    <x-ui.card title="Mot de passe">
        <p class="mb-4 text-sm text-ink-subdued">Utilisez un mot de passe long et unique, que vous n'utilisez sur aucun autre site.</p>
        <form wire:submit="updatePassword" class="space-y-4">
            <x-ui.input label="Mot de passe actuel" type="password" wire:model="current_password" required autocomplete="current-password" />
            <div class="grid gap-4 sm:grid-cols-2">
                <x-ui.input label="Nouveau mot de passe" type="password" wire:model="password" required autocomplete="new-password"
                            passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}" />
                <x-ui.input label="Confirmer le mot de passe" type="password" wire:model="password_confirmation" required autocomplete="new-password" />
            </div>
            <div class="flex justify-end"><x-ui.button type="submit" variant="primary" loading="updatePassword" data-test="update-password-button">Changer le mot de passe</x-ui.button></div>
        </form>
    </x-ui.card>

    {{-- Double authentification --}}
    @if ($canManageTwoFactor)
        <x-ui.card title="Double authentification">
            <x-slot:actions>
                @if ($twoFactorEnabled)<x-ui.badge tone="success" dot>Activée</x-ui.badge>@else<x-ui.badge dot>Désactivée</x-ui.badge>@endif
            </x-slot:actions>
            <div class="space-y-4" wire:cloak>
                @if ($twoFactorEnabled)
                    <p class="text-sm text-ink-subdued">À chaque connexion, un code à usage unique vous est demandé depuis votre application d'authentification.</p>
                    <livewire:settings.two-factor.recovery-codes :$requiresConfirmation />
                    <div class="flex justify-end">
                        <x-ui.button variant="critical" wire:click="disable" wire:confirm="Désactiver la double authentification ? Votre compte sera moins protégé.">Désactiver</x-ui.button>
                    </div>
                @else
                    <div class="flex items-start gap-3 rounded-lg bg-warning-bg/60 px-3 py-2.5 text-sm text-warning-ink">
                        <flux:icon.shield-exclamation variant="micro" class="mt-0.5 size-4 shrink-0" />
                        Protégez votre boutique : avec la double authentification, un mot de passe volé ne suffit plus pour accéder à votre compte.
                    </div>
                    <div class="flex justify-end"><x-ui.button variant="primary" wire:click="enable" loading="enable">Activer la double authentification</x-ui.button></div>
                @endif
            </div>
        </x-ui.card>

        {{-- 2FA setup modal (state lives on the server: showModal) --}}
        <div x-data x-show="$wire.showModal" x-cloak class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto px-4 py-16" role="dialog" aria-modal="true"
             x-on:keydown.escape.window="$wire.showModal && $wire.closeModal()">
            <div class="fixed inset-0 bg-black/50" x-on:click="$wire.closeModal()"></div>
            <div class="relative w-full max-w-md overflow-hidden rounded-xl bg-white shadow-popover">
                <header class="flex items-center justify-between border-b border-line bg-surface-subdued px-4 py-3">
                    <h2 class="text-sm font-semibold">{{ $this->modalConfig['title'] }}</h2>
                    <button type="button" class="rounded-lg p-1 text-ink-subdued hover:bg-black/5" x-on:click="$wire.closeModal()" aria-label="Fermer"><flux:icon.x-mark variant="micro" class="size-5" /></button>
                </header>
                <div class="space-y-4 p-4 text-sm">
                    <p class="text-ink-subdued">{{ $this->modalConfig['description'] }}</p>

                    @if ($showVerificationStep)
                        <x-ui.input label="Code à 6 chiffres" wire:model="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" autofocus />
                        <div class="flex gap-2">
                            <x-ui.button class="flex-1" wire:click="resetVerification">Retour</x-ui.button>
                            <x-ui.button class="flex-1" variant="primary" wire:click="confirmTwoFactor" loading="confirmTwoFactor">Confirmer</x-ui.button>
                        </div>
                    @else
                        @error('setupData')<p class="rounded-lg bg-critical-bg px-3 py-2 text-critical-ink">{{ $message }}</p>@enderror
                        <div class="mx-auto flex size-56 items-center justify-center rounded-xl border border-line bg-white p-3">
                            @empty($qrCodeSvg)
                                <span class="size-6 animate-spin rounded-full border-2 border-line border-t-ink"></span>
                            @else
                                {!! $qrCodeSvg !!}
                            @endempty
                        </div>
                        @if ($manualSetupKey)
                            <div x-data="{ copied: false }" class="flex items-stretch overflow-hidden rounded-lg border border-line">
                                <input type="text" readonly value="{{ $manualSetupKey }}" class="w-full bg-surface-subdued px-3 py-2 font-mono text-xs outline-none" aria-label="Clé de configuration">
                                <button type="button" class="border-l border-line px-3 hover:bg-surface-hover" aria-label="Copier"
                                        x-on:click="copied = await $copy(@js($manualSetupKey), 'Clé copiée'); setTimeout(() => copied = false, 1500)">
                                    <flux:icon.document-duplicate x-show="!copied" variant="micro" class="size-4" />
                                    <flux:icon.check x-show="copied" x-cloak variant="micro" class="size-4 text-success-ink" />
                                </button>
                            </div>
                        @endif
                        <x-ui.button class="w-full" variant="primary" wire:click="showVerificationIfNecessary" :disabled="$errors->has('setupData')">{{ $this->modalConfig['buttonText'] }}</x-ui.button>
                    @endif
                </div>
            </div>
        </div>
    @endif

    {{-- Clés d'accès --}}
    @if ($canManagePasskeys)
        <x-ui.card title="Clés d'accès" :padding="false">
            <p class="px-4 pt-3 text-sm text-ink-subdued">Connectez-vous sans mot de passe avec Touch ID, Face ID, Windows Hello ou une clé de sécurité.</p>
            <ul class="mt-3 border-t border-line" wire:cloak>
                @forelse ($passkeys as $passkey)
                    <li class="flex items-center justify-between gap-3 border-b border-line px-4 py-3 last:border-0">
                        <div class="flex items-center gap-3">
                            <span class="flex size-9 items-center justify-center rounded-lg bg-surface-selected"><flux:icon.key variant="micro" class="size-4 text-ink-subdued" /></span>
                            <div>
                                <p class="text-sm font-semibold">{{ $passkey['name'] }} @if ($passkey['authenticator'])<x-ui.badge>{{ $passkey['authenticator'] }}</x-ui.badge>@endif</p>
                                <p class="text-xs text-ink-subdued">Ajoutée {{ $passkey['created_at_diff'] }}@if ($passkey['last_used_at_diff']) · utilisée {{ $passkey['last_used_at_diff'] }}@endif</p>
                            </div>
                        </div>
                        <x-ui.button size="sm" variant="tertiary" icon="trash" aria-label="Supprimer" wire:click="confirmDelete({{ $passkey['id'] }})" />
                    </li>
                @empty
                    <li class="px-4 py-4 text-sm text-ink-subdued">Aucune clé d'accès pour le moment.</li>
                @endforelse
            </ul>
            <div class="border-t border-line px-4 py-3"><x-passkey-registration /></div>
        </x-ui.card>

        <div x-data x-show="$wire.showDeleteModal" x-cloak class="fixed inset-0 z-50 flex items-start justify-center px-4 py-16" role="dialog" aria-modal="true">
            <div class="fixed inset-0 bg-black/50" x-on:click="$wire.closeDeleteModal()"></div>
            <div class="relative w-full max-w-sm overflow-hidden rounded-xl bg-white shadow-popover">
                <header class="border-b border-line bg-surface-subdued px-4 py-3"><h2 class="text-sm font-semibold">Supprimer la clé d'accès ?</h2></header>
                <p class="p-4 text-sm">Vous ne pourrez plus utiliser « {{ $deletingPasskeyName }} » pour vous connecter.</p>
                <footer class="flex justify-end gap-2 border-t border-line px-4 py-3">
                    <x-ui.button wire:click="closeDeleteModal">Annuler</x-ui.button>
                    <x-ui.button variant="critical" wire:click="deletePasskey" loading="deletePasskey">Supprimer</x-ui.button>
                </footer>
            </div>
        </div>
    @endif

    {{-- Sessions --}}
    @if ($this->sessions)
        <x-ui.card title="Appareils connectés" :padding="false">
            <x-slot:actions>
                @if (count($this->sessions) > 1)
                    <x-ui.button size="sm" x-on:click="$dispatch('open-modal', 'logout-others')">Se déconnecter des autres appareils</x-ui.button>
                @endif
            </x-slot:actions>
            <ul class="mt-3 border-t border-line">
                @foreach ($this->sessions as $session)
                    <li class="flex items-center gap-3 border-b border-line px-4 py-3 last:border-0">
                        <span class="flex size-9 items-center justify-center rounded-lg bg-surface-selected">
                            <flux:icon :name="str_contains($session['device'], 'iPhone') || str_contains($session['device'], 'Android') ? 'device-phone-mobile' : 'computer-desktop'" variant="micro" class="size-4 text-ink-subdued" />
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-semibold">{{ $session['device'] }} @if ($session['current'])<x-ui.badge tone="success">Cet appareil</x-ui.badge>@endif</p>
                            <p class="text-xs text-ink-subdued">{{ $session['ip'] ?? 'IP inconnue' }} · {{ $session['current'] ? 'Actif maintenant' : 'Dernière activité '.$session['last_active'] }}</p>
                        </div>
                    </li>
                @endforeach
            </ul>
        </x-ui.card>

        <x-ui.modal name="logout-others" title="Se déconnecter des autres appareils" size="sm">
            <form wire:submit="logoutOtherSessions" class="space-y-3">
                <p class="text-sm text-ink-subdued">Saisissez votre mot de passe pour fermer toutes vos autres sessions.</p>
                <x-ui.input label="Mot de passe" type="password" wire:model="sessionPassword" autocomplete="current-password" />
            </form>
            <x-slot:footer>
                <x-ui.button x-on:click="$dispatch('close-modal', 'logout-others')">Annuler</x-ui.button>
                <x-ui.button variant="primary" wire:click="logoutOtherSessions" loading="logoutOtherSessions">Se déconnecter</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endif
</x-admin.profile-shell>
