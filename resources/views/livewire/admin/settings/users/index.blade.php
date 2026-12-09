<x-admin.settings-shell title="Utilisateurs et autorisations">
    <x-ui.card title="Propriétaire de la boutique">
        @if ($owner)
            <div class="flex items-center gap-3">
                <x-admin.avatar :user="$owner" size="size-9" />
                <div>
                    <p class="text-sm font-semibold">{{ $owner->name }}</p>
                    <p class="text-xs text-ink-subdued">{{ $owner->email }}</p>
                </div>
                <x-ui.badge class="ml-auto">Accès complet</x-ui.badge>
            </div>
        @endif
    </x-ui.card>

    <x-ui.card :padding="false" title="Équipe ({{ $staff->total() }})">
        <x-slot:actions>
            <x-ui.button variant="primary" size="sm" href="{{ route('admin.settings.users.create') }}" wire:navigate>Inviter un utilisateur</x-ui.button>
        </x-slot:actions>

        @if ($staff->isEmpty())
            <x-ui.empty-state heading="Aucun membre d'équipe" icon="users">
                Invitez des personnes pour vous aider à gérer la boutique et choisissez ce qu'elles peuvent faire.
            </x-ui.empty-state>
        @else
            <x-ui.table class="mt-3">
                <x-slot:head>
                    <th>Nom</th><th>Autorisations</th><th>Dernière connexion</th><th>Statut</th>
                </x-slot:head>
                @foreach ($staff as $member)
                    <tr class="cursor-pointer" wire:key="u-{{ $member->id }}" onclick="Livewire.navigate('{{ route('admin.settings.users.edit', $member) }}')">
                        <td>
                            <p class="font-semibold">{{ $member->name }}</p>
                            <p class="text-xs text-ink-subdued">{{ $member->email }}</p>
                        </td>
                        <td class="text-ink-subdued">{{ count($member->permissions ?? []) }} / 7</td>
                        <td class="text-ink-subdued">{{ $member->last_login_at?->diffForHumans() ?? 'Jamais' }}</td>
                        <td>
                            @if ($member->is_active)
                                <x-ui.badge tone="success">Actif</x-ui.badge>
                            @else
                                <x-ui.badge>Désactivé</x-ui.badge>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </x-ui.table>
            <div class="border-t border-line px-4 py-2">{{ $staff->links() }}</div>
        @endif
    </x-ui.card>
</x-admin.settings-shell>
