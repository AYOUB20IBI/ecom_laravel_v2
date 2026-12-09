{{-- « Modèle de thème » of a product / collection form (WithLayoutTemplate). --}}
@props(['kind' => 'product', 'options' => []])
<x-ui.card title="Modèle de thème" :clip="false">
    <x-ui.select wire:model="templateId" :options="$options" label="Modèle de thème" label-hidden :error="$errors->first('templateId')" />
    <p class="mt-2 text-xs text-ink-subdued">
        {{ $kind === 'product' ? 'Mise en page de la fiche produit sur la boutique.' : 'Mise en page de la collection sur la boutique.' }}
        Créez et concevez les modèles dans
        <a href="{{ route('admin.page-templates.index', ['tab' => $kind]) }}" wire:navigate class="text-ink-link hover:underline">Modèles</a>.
    </p>
</x-ui.card>
