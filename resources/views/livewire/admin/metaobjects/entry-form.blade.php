<x-ui.page :title="$title" :back="route('admin.metaobjects.entries', $definition)" narrow>
    <x-slot:badges><x-ui.badge>{{ $definition->name }}</x-ui.badge></x-slot:badges>

    <x-ui.save-bar save="save" />

    <form wire:submit="save" class="space-y-4">
        <x-ui.card>
            <div class="divide-y divide-line">
                @foreach ($fields as $field)
                    @php $model = "values.{$field['key']}"; @endphp
                    <div class="grid gap-1 py-3 first:pt-0 last:pb-0 sm:grid-cols-[200px_minmax(0,1fr)] sm:items-start sm:gap-4" wire:key="fld-{{ $field['key'] }}">
                        <label for="mo-{{ $field['key'] }}" class="pt-1.5 text-sm font-medium text-ink">
                            {{ $field['name'] }}@if ($field['required'])<span class="text-critical-ink"> *</span>@endif
                            <span class="block text-[11px] font-normal text-ink-subdued">{{ \App\Support\FieldType::TYPES[$field['type']][0] ?? $field['type'] }}</span>
                        </label>
                        <div class="min-w-0">
                            @include('livewire.admin.partials.field-input', [
                                'type' => $field['type'],
                                'validations' => $field['validations'],
                                'model' => $model,
                                'inputId' => 'mo-'.$field['key'],
                                'label' => $field['name'],
                            ])
                            @if ($field['description'])<p class="mt-1 text-xs text-ink-subdued">{{ $field['description'] }}</p>@endif
                        </div>
                    </div>
                @endforeach
            </div>
        </x-ui.card>

        <x-ui.card title="Identifiant">
            <x-ui.input label="Identifiant" label-hidden wire:model="handle" maxlength="120" placeholder="Généré automatiquement"
                        help="Utilisé pour retrouver l’entrée (minuscules, chiffres et tirets)." />
        </x-ui.card>

        <div class="flex items-center justify-between">
            @if ($metaobjectId)
                <x-ui.button variant="critical" x-on:click="$dispatch('open-modal', 'delete-entry')">Supprimer l’entrée</x-ui.button>
            @else
                <span></span>
            @endif
            <x-ui.button type="submit" variant="primary" loading="save">Enregistrer</x-ui.button>
        </div>
    </form>

    @if ($metaobjectId)
        <x-ui.modal name="delete-entry" title="Supprimer cette entrée ?" size="sm">
            Les champs méta qui y font référence seront vidés. Cette action est irréversible.
            <x-slot:footer>
                <x-ui.button x-on:click="$dispatch('close-modal', 'delete-entry')">Annuler</x-ui.button>
                <x-ui.button variant="critical" wire:click="delete" loading="delete">Supprimer</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endif
</x-ui.page>
