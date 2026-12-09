<div>
    <x-ui.card title="Champs méta">
        <x-slot:actions>
            @if ($canManage)
                <a href="{{ route('admin.settings.metafields.definitions', $ownerType) }}" wire:navigate class="text-sm text-ink-link hover:underline">
                    {{ $definitions->isEmpty() ? 'Ajouter une définition' : 'Gérer' }}
                </a>
            @endif
        </x-slot:actions>

        @if ($definitions->isEmpty())
            <p class="text-sm text-ink-subdued">
                Aucun champ méta pour les {{ mb_strtolower(\App\Models\MetafieldDefinition::ownerLabel($ownerType)) }}.
                Ajoutez des données personnalisées (matière, guide des tailles…) dans Paramètres › Champs méta.
            </p>
        @else
            {{-- No <form>: this card is often inside the resource form. Enter saves the champs méta. --}}
            <div class="space-y-4" x-on:keydown.enter="if ($event.target.tagName !== 'TEXTAREA') { $event.preventDefault(); $wire.save() }">
                <div class="divide-y divide-line">
                    @foreach ($definitions as $definition)
                        @php $model = "values.{$definition->id}"; @endphp
                        <div class="grid gap-1 py-2.5 first:pt-0 sm:grid-cols-[180px_minmax(0,1fr)] sm:items-start sm:gap-4" wire:key="mf-{{ $definition->id }}">
                            <label for="mf-{{ $ownerType }}-{{ $definition->id }}" class="pt-1.5 text-sm font-medium text-ink">
                                {{ $definition->name }}
                                <span class="block text-[11px] font-normal text-ink-subdued">{{ $definition->handle() }}</span>
                            </label>
                            <div class="min-w-0">
                                @include('livewire.admin.partials.field-input', [
                                    'type' => $definition->type,
                                    'validations' => $definition->validations ?? [],
                                    'model' => $model,
                                    'inputId' => "mf-{$ownerType}-{$definition->id}",
                                    'label' => $definition->name,
                                ])
                                @if ($definition->description)<p class="mt-1 text-xs text-ink-subdued">{{ $definition->description }}</p>@endif
                            </div>
                        </div>
                    @endforeach
                </div>
                <div class="flex items-center justify-end gap-3">
                    <span wire:dirty class="text-xs text-ink-subdued">Modifications non enregistrées</span>
                    <x-ui.button size="sm" variant="primary" wire:click="save" loading="save">Enregistrer les champs méta</x-ui.button>
                </div>
            </div>
        @endif
    </x-ui.card>
</div>
