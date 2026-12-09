<x-admin.profile-shell title="Profil">
    <x-ui.save-bar save="updateProfileInformation" />

    <form wire:submit="updateProfileInformation" class="space-y-4">
        <x-ui.card title="Détails">
            <div class="flex items-center gap-4 border-b border-line pb-4">
                <div class="relative">
                    <x-admin.avatar :user="$user" size="size-16" class="text-base!" />
                    <span wire:loading wire:target="avatar" class="absolute inset-0 rounded-full bg-white/60"></span>
                </div>
                <div class="min-w-0 flex-1">
                    <p class="text-sm font-semibold">{{ $user->name }}</p>
                    <p class="text-sm text-ink-subdued">{{ $user->is_owner ? 'Propriétaire de la boutique' : 'Membre de l\'équipe' }}</p>
                    <div class="mt-2 flex flex-wrap items-center gap-3">
                        <label class="inline-flex">
                            <span class="inline-flex h-8 cursor-pointer items-center rounded-full border border-[#d4d4d4] bg-white px-3 text-sm font-semibold shadow-btn hover:bg-surface-hover">{{ $user->avatar_path ? 'Changer la photo' : 'Ajouter une photo' }}</span>
                            <input type="file" wire:model="avatar" accept="image/png,image/jpeg,image/webp" class="sr-only">
                        </label>
                        @if ($user->avatar_path)
                            <x-ui.button variant="plain" class="text-critical-ink!" wire:click="removeAvatar">Supprimer</x-ui.button>
                        @endif
                        <span class="text-xs text-ink-subdued">PNG, JPG ou WebP, 2 Mo max.</span>
                    </div>
                    @error('avatar') <p class="mt-1 text-sm text-critical-ink">{{ $message }}</p> @enderror
                </div>
            </div>
            <div class="space-y-4 pt-4">
                <x-ui.input label="Nom complet" wire:model="name" autocomplete="name" maxlength="255" />
                <div>
                    <x-ui.input label="Adresse e-mail" type="email" wire:model.live.debounce.500ms="email" autocomplete="email" maxlength="255"
                                help="Utilisée pour vous connecter et recevoir les notifications de la boutique." />
                    @if ($this->hasUnverifiedEmail)
                        <div class="mt-2 flex flex-wrap items-center gap-2 rounded-lg bg-warning-bg px-3 py-2 text-sm text-warning-ink">
                            <flux:icon.exclamation-triangle variant="micro" class="size-4" />
                            Votre adresse e-mail n'est pas vérifiée.
                            <x-ui.button variant="plain" wire:click="resendVerificationNotification">Renvoyer l'e-mail de vérification</x-ui.button>
                        </div>
                    @endif
                </div>
                @if (mb_strtolower(trim($email)) !== mb_strtolower($user->email))
                    <x-ui.input label="Mot de passe actuel" type="password" wire:model="currentPassword" autocomplete="current-password"
                                help="Requis pour changer d'adresse e-mail. Vous devrez vérifier la nouvelle adresse." />
                @endif
            </div>
        </x-ui.card>

        <div class="flex justify-end"><x-ui.button type="submit" variant="primary" loading="updateProfileInformation">Enregistrer</x-ui.button></div>
    </form>

    <x-ui.card title="Rôle et autorisations">
        @if ($user->is_owner)
            <p class="text-sm"><x-ui.badge tone="info">Propriétaire</x-ui.badge> Accès complet à toutes les sections de l'administration.</p>
        @elseif ($permissions === [])
            <p class="text-sm text-ink-subdued">Aucune autorisation. Demandez au propriétaire de vous donner accès.</p>
        @else
            <ul class="grid gap-2 sm:grid-cols-2">
                @foreach ($permissions as $permission)
                    <li class="flex items-start gap-2 text-sm">
                        <flux:icon.check-circle variant="micro" class="mt-0.5 size-4 shrink-0 text-success-ink" />
                        <span><span class="font-medium">{{ $permission->label() }}</span><span class="block text-xs text-ink-subdued">{{ $permission->description() }}</span></span>
                    </li>
                @endforeach
            </ul>
            <p class="mt-3 text-xs text-ink-subdued">Les autorisations sont gérées par le propriétaire dans Paramètres › Utilisateurs et autorisations.</p>
        @endif
    </x-ui.card>

    <x-ui.card title="Activité du compte">
        <dl class="grid gap-3 text-sm sm:grid-cols-2">
            <div><dt class="text-ink-subdued">Dernière connexion</dt><dd class="font-medium">{{ $user->last_login_at?->translatedFormat('j F Y \à H:i') ?? '—' }}</dd></div>
            <div><dt class="text-ink-subdued">Membre depuis</dt><dd class="font-medium">{{ $user->created_at->translatedFormat('j F Y') }}</dd></div>
        </dl>
    </x-ui.card>
</x-admin.profile-shell>
