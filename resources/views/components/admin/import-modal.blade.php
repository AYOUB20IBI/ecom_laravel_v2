{{-- Import modal (CSV or Excel): wire:model="importFile" + wire:click="import" by default. Slot = column help. --}}
@props(['title', 'template' => null, 'name' => 'import', 'model' => 'importFile', 'action' => 'import', 'metafields' => true])

<x-ui.modal :name="$name" :title="$title">
    <div class="space-y-3 text-sm">
        {{ $slot }}
        <input type="file" wire:model="{{ $model }}" accept="{{ \App\Support\Spreadsheet\ImportFile::ACCEPT }}"
               class="block w-full text-sm file:mr-3 file:rounded-lg file:border-0 file:bg-surface-selected file:px-3 file:py-1.5 file:font-semibold">
        @if ($metafields)
            <p class="text-xs text-ink-subdued">Champs méta : une colonne par champ, avec son identifiant entre parenthèses, ex. « Matière (product.metafields.custom.matiere) » (comme l'export). Cellule vide = valeur supprimée.</p>
        @endif
        <p class="text-xs text-ink-subdued">Fichier CSV ou Excel (.xlsx), 10 Mo maximum. L'import continue en arrière-plan : vous pouvez quitter la page.</p>
        @error($model) <p class="text-critical-ink">{{ $message }}</p> @enderror
        @if ($template)
            <a href="{{ $template }}" class="inline-block text-ink-link hover:underline">Télécharger un modèle</a>
        @endif
    </div>
    <x-slot:footer>
        <x-ui.button x-on:click="$dispatch('close-modal', @js($name))">Annuler</x-ui.button>
        <x-ui.button variant="primary" wire:click="{{ $action }}" loading="{{ $action }},{{ $model }}">Importer</x-ui.button>
    </x-slot:footer>
</x-ui.modal>
