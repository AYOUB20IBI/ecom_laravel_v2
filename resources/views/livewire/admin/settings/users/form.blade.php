<x-ui.page :title="$userId ? $name : 'Inviter un utilisateur'" :back="route('admin.settings.users.index')" narrow>
    @if ($userId)
        <x-slot:badges>
            @if ($isOwner) <x-ui.badge>Propriétaire</x-ui.badge>
            @elseif ($isActive) <x-ui.badge tone="success">Actif</x-ui.badge>
            @else <x-ui.badge>Désactivé</x-ui.badge>
            @endif
        </x-slot:badges>
    @endif

    @if ($isOwner)
        <x-ui.card>
            <p class="text-sm text-ink-subdued">Le propriétaire a accès à tout. Ses autorisations ne peuvent pas être modifiées ni supprimées.</p>
        </x-ui.card>
    @else
        <x-ui.save-bar save="save" />

        <form wire:submit="save" class="space-y-4">
            <x-ui.card title="Informations">
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.input label="Nom" wire:model="name" maxlength="255" />
                    <x-ui.input label="Email" type="email" wire:model="email" maxlength="255" />
                </div>
            </x-ui.card>

            <x-ui.card title="Autorisations">
                <x-slot:actions>
                    <x-ui.button variant="plain" wire:click="toggleAll">Tout sélectionner / désélectionner</x-ui.button>
                </x-slot:actions>
                <div class="grid gap-3 sm:grid-cols-2">
                    @foreach ($allPermissions as $permission)
                        <x-ui.checkbox wire:model="permissions" value="{{ $permission->value }}" :label="$permission->label()" :help="$permission->description()" />
                    @endforeach
                </div>
                @error('permissions.*') <p class="mt-2 text-sm text-critical-ink">{{ $message }}</p> @enderror
            </x-ui.card>

            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex gap-2">
                    @if ($userId && $userId !== auth()->id())
                        <x-ui.button wire:click="toggleActive" wire:confirm="{{ $isActive ? 'Désactiver ce compte ? La personne ne pourra plus se connecter.' : 'Réactiver ce compte ?' }}">
                            {{ $isActive ? 'Désactiver' : 'Réactiver' }}
                        </x-ui.button>
                        <x-ui.button variant="critical" x-on:click="$dispatch('open-modal', 'delete-user')">Supprimer</x-ui.button>
                    @endif
                </div>
                <x-ui.button type="submit" variant="primary" loading="save">{{ $userId ? 'Enregistrer' : 'Envoyer l\'invitation' }}</x-ui.button>
            </div>
        </form>

        <x-ui.modal name="delete-user" title="Supprimer {{ $name }} ?" size="sm">
            Cette action est définitive. La personne perdra l'accès à la boutique.
            <x-slot:footer>
                <x-ui.button x-on:click="$dispatch('close-modal', 'delete-user')">Annuler</x-ui.button>
                <x-ui.button variant="critical" wire:click="delete" loading="delete">Supprimer</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endif
</x-ui.page>
