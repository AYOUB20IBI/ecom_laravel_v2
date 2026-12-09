<x-ui.page title="Métaobjets">
    @if ($canManage)
        <x-slot:actions>
            <x-ui.button variant="primary" href="{{ route('admin.metaobjects.definitions.create') }}" wire:navigate>Ajouter une définition</x-ui.button>
        </x-slot:actions>
    @endif

    <x-ui.card :padding="false">
        @if ($definitions->isEmpty())
            <x-ui.empty-state heading="Organisez votre contenu personnalisé" icon="rectangle-group">
                Créez des structures réutilisables (guide des tailles, ingrédients, FAQ, designers…) puis associez-les à vos produits avec un champ méta de type « Métaobjet ».
                @if ($canManage)
                    <x-slot:actions><x-ui.button variant="primary" href="{{ route('admin.metaobjects.definitions.create') }}" wire:navigate>Ajouter une définition</x-ui.button></x-slot:actions>
                @endif
            </x-ui.empty-state>
        @else
            <x-ui.table>
                <x-slot:head>
                    <th>Nom</th><th>Type</th><th class="text-right">Champs</th><th class="text-right">Entrées</th><th>Dernière modification</th>@if ($canManage)<th class="w-10"></th>@endif
                </x-slot:head>
                @foreach ($definitions as $definition)
                    <tr wire:key="mo-{{ $definition->id }}">
                        <td>
                            <a href="{{ route('admin.metaobjects.entries', $definition) }}" wire:navigate class="font-semibold hover:underline">{{ $definition->name }}</a>
                            @if ($definition->description)<p class="max-w-80 truncate text-xs text-ink-subdued">{{ $definition->description }}</p>@endif
                        </td>
                        <td><code class="rounded bg-surface-selected px-1.5 py-0.5 text-xs">{{ $definition->type }}</code></td>
                        <td class="text-right tabular-nums">{{ count($definition->fieldList()) }}</td>
                        <td class="text-right tabular-nums">{{ $definition->entries_count }}</td>
                        <td class="whitespace-nowrap text-ink-subdued">{{ $definition->entries_max_updated_at ? \Illuminate\Support\Carbon::parse($definition->entries_max_updated_at)->diffForHumans() : '—' }}</td>
                        @if ($canManage)
                            <td><x-ui.button variant="tertiary" size="sm" icon="cog-6-tooth" href="{{ route('admin.metaobjects.definitions.edit', $definition) }}" wire:navigate aria-label="Modifier la définition" /></td>
                        @endif
                    </tr>
                @endforeach
            </x-ui.table>
        @endif
    </x-ui.card>
</x-ui.page>
