<x-ui.page :title="$definitionId ? $name : 'Ajouter une définition de métaobjet'" :back="route('admin.metaobjects.index')" narrow>
    <x-ui.save-bar save="save" />

    <form wire:submit="save" class="space-y-4">
        <x-ui.card>
            <div class="space-y-4">
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.input label="Nom" wire:model.live.debounce.300ms="name" maxlength="120" placeholder="Guide des tailles" />
                    <x-ui.input label="Type" wire:model="type" maxlength="60" placeholder="guide_des_tailles" help="Identifiant unique : minuscules, chiffres et _." />
                </div>
                <x-ui.input label="Description" wire:model="description" maxlength="255" help="Facultatif." />
            </div>
        </x-ui.card>

        <x-ui.card title="Champs" :padding="false">
            <x-slot:actions>
                <x-ui.button size="sm" icon="plus" wire:click="addField">Ajouter un champ</x-ui.button>
            </x-slot:actions>

            @if (! count($fields))
                <div class="px-4 pb-4 pt-2 text-sm text-ink-subdued">
                    Aucun champ. Ajoutez par exemple « Titre » (texte), « Tableau » (fichier) ou « Conseils » (texte multiligne).
                    @error('fields') <p class="mt-1 text-critical-ink">{{ $message }}</p> @enderror
                </div>
            @else
                <ul class="mt-3 border-t border-line" wire:sort="sortField">
                    @foreach ($fields as $i => $field)
                        <li wire:key="f-{{ $field['key'] }}" wire:sort:item="{{ $field['key'] }}" class="flex items-center gap-3 border-b border-line px-4 py-2.5 last:border-0">
                            <span wire:sort:handle class="cursor-grab text-ink-subdued"><flux:icon.bars-2 variant="micro" class="size-4" /></span>
                            <button type="button" wire:click="editField({{ $i }})" class="min-w-0 flex-1 text-left">
                                <span class="flex items-center gap-2">
                                    <span class="truncate text-sm font-semibold text-ink hover:underline">{{ $field['name'] }}</span>
                                    @if ($field['required'])<x-ui.badge>Obligatoire</x-ui.badge>@endif
                                    @if ($displayField === $field['key'])<x-ui.badge tone="info">Nom d’affichage</x-ui.badge>@endif
                                </span>
                                <span class="block truncate text-xs text-ink-subdued">{{ \App\Models\MetaobjectDefinition::typeLabel($field) }} · <code>{{ $field['key'] }}</code></span>
                            </button>
                            <x-ui.button variant="tertiary" size="sm" icon="trash" wire:click="removeField({{ $i }})" aria-label="Supprimer le champ" />
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ui.card>

        @if (count($fields))
            <x-ui.card title="Nom d’affichage">
                <x-ui.select wire:model="displayField" label="Champ utilisé comme nom des entrées" label-hidden placeholder="Automatique"
                             :options="['' => 'Automatique'] + collect($fields)->mapWithKeys(fn ($f) => [$f['key'] => $f['name']])->all()" />
                <p class="mt-1 text-sm text-ink-subdued">Le nom affiché pour chaque entrée dans les listes et les champs méta.</p>
            </x-ui.card>
        @endif

        <div class="flex items-center justify-between">
            @if ($definitionId)
                <x-ui.button variant="critical" x-on:click="$dispatch('open-modal', 'delete-definition')">Supprimer la définition</x-ui.button>
            @else
                <span></span>
            @endif
            <x-ui.button type="submit" variant="primary" loading="save">Enregistrer</x-ui.button>
        </div>
    </form>

    {{-- Field --}}
    <x-ui.modal name="field" :title="$editingField !== null ? 'Modifier le champ' : 'Ajouter un champ'">
        <div class="space-y-4" x-on:keydown.enter.prevent="$wire.saveField()">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-ui.input label="Nom" wire:model.live.debounce.300ms="fName" maxlength="120" placeholder="Tableau des tailles" />
                <x-ui.input label="Clé" wire:model="fKey" maxlength="60" :disabled="$fieldLocked" help="{{ $fieldLocked ? 'Ne peut plus être modifiée.' : 'Minuscules, chiffres et _.' }}" />
            </div>
            @if ($fieldLocked)
                <div class="space-y-1">
                    <span class="block text-sm">Type</span>
                    <p class="text-sm text-ink-subdued">{{ \App\Support\FieldType::TYPES[$fType][0] ?? $fType }} — le type ne peut plus être modifié.</p>
                </div>
            @else
                <x-ui.select label="Type" wire:model.live="fType" :options="collect(\App\Support\FieldType::TYPES)->map(fn ($t) => $t[0])->all()" />
                <p class="-mt-3 text-sm text-ink-subdued">{{ \App\Support\FieldType::TYPES[$fType][1] ?? '' }}</p>
            @endif

            @if ($fType === 'single_line_text')
                <x-ui.input label="Liste de choix" wire:model="fChoices" multiline rows="3" help="Facultatif. Un choix par ligne." x-on:keydown.enter.stop />
            @elseif (in_array($fType, ['integer', 'decimal'], true))
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.input label="Minimum" wire:model="fMin" inputmode="decimal" />
                    <x-ui.input label="Maximum" wire:model="fMax" inputmode="decimal" />
                </div>
            @elseif ($fType === 'metaobject')
                <x-ui.select label="Métaobjet" wire:model="fMetaobject" placeholder="Choisir une définition" :options="$metaobjectTypes" />
                @error('fMetaobject') <p class="-mt-3 text-sm text-critical-ink">{{ $message }}</p> @enderror
            @endif

            <x-ui.input label="Description" wire:model="fDescription" maxlength="255" help="Facultatif. Aide affichée sous le champ." />
            <x-ui.checkbox wire:model="fRequired" label="Obligatoire" help="Une entrée ne peut pas être enregistrée sans ce champ." />
        </div>
        <x-slot:footer>
            <x-ui.button x-on:click="$dispatch('close-modal', 'field')">Annuler</x-ui.button>
            <x-ui.button variant="primary" wire:click="saveField" loading="saveField">{{ $editingField !== null ? 'Appliquer' : 'Ajouter' }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    @if ($definitionId)
        <x-ui.modal name="delete-definition" title="Supprimer « {{ $name }} » ?" size="sm">
            La définition sera supprimée
            @if ($entriesCount) avec <strong>{{ $entriesCount }} entrée(s)</strong>@endif.
            Les champs méta qui y font référence resteront vides. Cette action est irréversible.
            <x-slot:footer>
                <x-ui.button x-on:click="$dispatch('close-modal', 'delete-definition')">Annuler</x-ui.button>
                <x-ui.button variant="critical" wire:click="delete" loading="delete">Supprimer</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endif
</x-ui.page>
