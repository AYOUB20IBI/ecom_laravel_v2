<x-admin.settings-shell :title="'Champs méta · '.$ownerLabel" :back="route('admin.settings.metafields.index')">
    <x-ui.card :padding="false">
        <div class="flex items-start justify-between gap-4 px-4 pb-3 pt-4">
            <div>
                <h2 class="text-sm font-semibold text-ink">Définitions de champ méta — {{ $ownerLabel }}</h2>
                <p class="mt-0.5 text-sm text-ink-subdued">Les champs apparaissent dans la carte « Champs méta » de chaque fiche, dans cet ordre.</p>
            </div>
            <x-ui.button variant="primary" wire:click="create">Ajouter une définition</x-ui.button>
        </div>

        @if ($definitions->isEmpty())
            <x-ui.empty-state heading="Aucune définition" icon="rectangle-stack">
                Ajoutez par exemple « Matière », « Guide des tailles » ou « Délai de fabrication ».
            </x-ui.empty-state>
        @else
            <x-ui.table class="border-t border-line" sort="sort">
                <x-slot:head>
                    <th class="w-8"></th><th>Nom</th><th>Espace de noms et clé</th><th>Type</th><th class="text-right">Valeurs</th><th class="w-20"></th>
                </x-slot:head>
                    @foreach ($definitions as $definition)
                        <tr wire:key="def-{{ $definition->id }}" wire:sort:item="{{ $definition->id }}">
                            <td class="cursor-grab text-ink-subdued" wire:sort:handle><flux:icon.bars-2 variant="micro" class="size-4" /></td>
                            <td>
                                <button type="button" wire:click="edit({{ $definition->id }})" class="text-left font-medium hover:underline">{{ $definition->name }}</button>
                                @if ($definition->description)<p class="max-w-72 truncate text-xs text-ink-subdued">{{ $definition->description }}</p>@endif
                            </td>
                            <td><code class="rounded bg-surface-selected px-1.5 py-0.5 text-xs">{{ $definition->handle() }}</code></td>
                            <td class="whitespace-nowrap">{{ $definition->typeLabel() }}</td>
                            <td class="text-right tabular-nums">{{ $definition->metafields_count }}</td>
                            <td>
                                <div class="flex justify-end gap-1">
                                    <x-ui.button variant="tertiary" size="sm" icon="pencil-square" wire:click="edit({{ $definition->id }})" aria-label="Modifier" />
                                    <x-ui.button variant="tertiary" size="sm" icon="trash" wire:click="confirmDelete({{ $definition->id }})" aria-label="Supprimer" />
                                </div>
                            </td>
                        </tr>
                    @endforeach
            </x-ui.table>
        @endif
    </x-ui.card>

    {{-- Add / edit --}}
    <x-ui.modal name="definition" :title="$editing ? 'Modifier la définition' : 'Ajouter une définition'">
        <form wire:submit="save" class="space-y-4" id="definition-form">
            <x-ui.input label="Nom" wire:model.live.debounce.300ms="name" maxlength="120" placeholder="Matière" />
            <x-ui.input label="Espace de noms et clé" wire:model="handle" maxlength="101" placeholder="custom.matiere"
                        help="Identifiant unique utilisé par le thème. Format : espace.cle (minuscules, chiffres, _)." />

            @if ($editing)
                <div class="space-y-1">
                    <span class="block text-sm">Type</span>
                    <p class="text-sm text-ink-subdued">{{ $editing->typeLabel() }} — le type ne peut plus être modifié.</p>
                </div>
            @else
                <x-ui.select label="Type" wire:model.live="type" :options="collect(\App\Models\MetafieldDefinition::TYPES)->map(fn ($t) => $t[0])->all()" />
                <p class="-mt-3 text-sm text-ink-subdued">{{ \App\Models\MetafieldDefinition::TYPES[$type][1] ?? '' }}</p>
            @endif

            <x-ui.input label="Description" wire:model="description" maxlength="255" help="Facultatif. Aide affichée sous le champ." />

            @php $currentType = $editing?->type ?? $type; @endphp
            @if ($currentType === 'single_line_text')
                <x-ui.input label="Liste de choix" wire:model="choices" multiline rows="4"
                            help="Facultatif. Un choix par ligne : le champ devient une liste déroulante." />
            @elseif ($currentType === 'metaobject')
                @if ($metaobjectTypes)
                    <x-ui.select label="Métaobjet" wire:model="metaobjectDefinitionId" placeholder="Choisir une définition" :options="$metaobjectTypes" />
                    @error('metaobjectDefinitionId') <p class="-mt-3 text-sm text-critical-ink">{{ $message }}</p> @enderror
                @else
                    <p class="text-sm text-ink-subdued">Créez d’abord une définition dans <a href="{{ route('admin.metaobjects.index') }}" wire:navigate class="text-ink-link hover:underline">Contenu › Métaobjets</a>.</p>
                @endif
            @elseif (in_array($currentType, ['integer', 'decimal'], true))
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.input label="Minimum" wire:model="min" inputmode="decimal" />
                    <x-ui.input label="Maximum" wire:model="max" inputmode="decimal" />
                </div>
            @endif
        </form>
        <x-slot:footer>
            <x-ui.button x-on:click="$dispatch('close-modal', 'definition')">Annuler</x-ui.button>
            <x-ui.button type="submit" form="definition-form" variant="primary" loading="save">Enregistrer</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    {{-- Delete --}}
    <x-ui.modal name="delete-definition" title="Supprimer la définition ?" size="sm">
        @if ($deleting)
            « {{ $deleting->name }} » sera supprimée
            @if ($deleting->metafields_count) avec <strong>{{ $deleting->metafields_count }} valeur(s)</strong> enregistrée(s)@endif.
            Cette action est irréversible.
        @endif
        <x-slot:footer>
            <x-ui.button x-on:click="$dispatch('close-modal', 'delete-definition')">Annuler</x-ui.button>
            <x-ui.button variant="critical" wire:click="delete" loading="delete">Supprimer</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</x-admin.settings-shell>
