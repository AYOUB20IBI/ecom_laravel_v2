<x-ui.page :title="$definition->name" :back="route('admin.metaobjects.index')" full>
    <x-slot:actions>
        @if ($canManage)
            <x-ui.button icon="cog-6-tooth" href="{{ route('admin.metaobjects.definitions.edit', $definition) }}" wire:navigate>Modifier la définition</x-ui.button>
        @endif
        <x-ui.button variant="primary" href="{{ route('admin.metaobjects.entries.create', $definition) }}" wire:navigate>Ajouter une entrée</x-ui.button>
    </x-slot:actions>

    <x-ui.card :padding="false">
        <div class="border-b border-line px-3 py-2">
            <x-ui.input wire:model.live.debounce.400ms="search" placeholder="Rechercher des entrées" label="Rechercher" label-hidden search maxlength="100" />
        </div>

        @if ($entries->isEmpty())
            <x-ui.empty-state heading="{{ trim($search) !== '' ? 'Aucun résultat' : 'Aucune entrée' }}" icon="rectangle-group">
                @if (trim($search) === '')Ajoutez une première entrée « {{ $definition->name }} ».@endif
            </x-ui.empty-state>
        @else
            <x-ui.table>
                <x-slot:head>
                    <th>Nom</th>
                    @foreach ($columns as $column)<th>{{ $column['name'] }}</th>@endforeach
                    <th>Identifiant</th><th>Modifiée</th>
                </x-slot:head>
                @foreach ($entries as $entry)
                    <tr wire:key="e-{{ $entry->id }}">
                        <td class="font-semibold">
                            <a href="{{ route('admin.metaobjects.entries.edit', [$definition, $entry]) }}" wire:navigate class="hover:underline">{{ $entry->displayName() }}</a>
                        </td>
                        @foreach ($columns as $column)
                            <td class="max-w-56 truncate text-ink-subdued">
                                @if ($column['type'] === 'color' && $entry->value($column['key']))
                                    <span class="inline-flex items-center gap-1.5"><span class="size-3.5 rounded-full border border-line" style="background: {{ $entry->value($column['key']) }}"></span>{{ $entry->value($column['key']) }}</span>
                                @else
                                    {{ \App\Livewire\Admin\Metaobjects\Entries::cell($column, $entry->value($column['key']), $lookups) }}
                                @endif
                            </td>
                        @endforeach
                        <td><code class="text-xs text-ink-subdued">{{ $entry->handle }}</code></td>
                        <td class="whitespace-nowrap text-ink-subdued">{{ $entry->updated_at->diffForHumans() }}</td>
                    </tr>
                @endforeach
            </x-ui.table>
            @if ($entries->hasPages())<div class="border-t border-line px-4 py-2">{{ $entries->links() }}</div>@endif
        @endif
    </x-ui.card>
</x-ui.page>
