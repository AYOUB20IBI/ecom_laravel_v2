<x-ui.page title="Tâches planifiées" full>
    <x-slot:actions>
        <x-ui.button variant="primary" href="{{ route('admin.scheduled-imports.create') }}" wire:navigate>Créer une tâche</x-ui.button>
    </x-slot:actions>

    @include('livewire.admin.scheduled-imports.partials.scheduler-notice')

    @if ($feeds->isEmpty())
        <x-ui.card>
            <x-ui.empty-state heading="Mettez à jour le stock et les prix automatiquement" icon="arrow-path">
                Connectez le fichier de votre fournisseur (SFTP, FTP, Google Drive ou lien web, en CSV ou Excel) :
                la boutique le lit à l'heure choisie et met à jour le stock, les prix et la position des produits.
                <x-slot:actions><x-ui.button variant="primary" href="{{ route('admin.scheduled-imports.create') }}" wire:navigate>Créer une tâche</x-ui.button></x-slot:actions>
            </x-ui.empty-state>
        </x-ui.card>
    @else
        <x-ui.card :padding="false">
            <x-ui.table>
                <x-slot:head><th>Tâche</th><th>Source</th><th>Met à jour</th><th>Fréquence</th><th>Dernière exécution</th><th>Prochaine</th><th></th></x-slot:head>
                @foreach ($feeds as $feed)
                    <tr wire:key="feed-{{ $feed->id }}" class="hover:bg-surface-hover">
                        <td>
                            <a href="{{ route('admin.scheduled-imports.edit', $feed) }}" wire:navigate class="font-semibold hover:underline">{{ $feed->name }}</a>
                            @unless ($feed->is_active)<x-ui.badge class="ml-1">En pause</x-ui.badge>@endunless
                        </td>
                        <td class="max-w-56 truncate text-ink-subdued" title="{{ $feed->sourceSummary() }}">{{ $feed->sourceSummary() }}</td>
                        <td class="text-ink-subdued">{{ $feed->fieldsLabel() }}</td>
                        <td class="whitespace-nowrap text-ink-subdued">{{ $feed->frequencyLabel() }}</td>
                        <td class="whitespace-nowrap">
                            @if ($run = $feed->latestRun)
                                <x-ui.badge :tone="$run->statusTone()" dot>{{ $run->statusLabel() }}</x-ui.badge>
                                <span class="ml-1 text-ink-subdued" title="{{ $run->started_at?->format('d/m/Y H:i') }}">{{ $run->started_at?->diffForHumans() }}</span>
                            @else
                                <span class="text-ink-subdued">Jamais</span>
                            @endif
                        </td>
                        <td class="whitespace-nowrap text-ink-subdued">{{ $feed->is_active && $feed->next_run_at ? $feed->next_run_at->translatedFormat('j M, H:i') : '—' }}</td>
                        <td class="whitespace-nowrap text-right">
                            <x-ui.button size="sm" variant="tertiary" icon="play" wire:click="runNow({{ $feed->id }})">Exécuter</x-ui.button>
                            <x-ui.button size="sm" variant="tertiary" wire:click="toggle({{ $feed->id }})">{{ $feed->is_active ? 'Mettre en pause' : 'Activer' }}</x-ui.button>
                        </td>
                    </tr>
                @endforeach
            </x-ui.table>
        </x-ui.card>
    @endif
</x-ui.page>
