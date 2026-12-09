{{-- Boutique en ligne › Modèles des fiches: default layout of product and collection pages. --}}
<x-ui.card title="Modèles des fiches">
    <p class="mb-3 text-sm text-ink-subdued">Mise en page utilisée par défaut. Chaque produit ou collection peut choisir un autre modèle.</p>
    <div class="space-y-3">
        <x-ui.select wire:model.live="productTemplate" :options="$productTemplates" label="Fiches produit" :error="$errors->first('productTemplate')" />
        <x-ui.select wire:model.live="collectionTemplate" :options="$collectionTemplates" label="Pages collection" :error="$errors->first('collectionTemplate')" />
    </div>
    <div class="mt-3 flex flex-wrap gap-2">
        <x-ui.button size="sm" href="{{ route('admin.page-templates.index', ['tab' => 'product']) }}" wire:navigate>Fiches produit</x-ui.button>
        <x-ui.button size="sm" href="{{ route('admin.page-templates.index', ['tab' => 'collection']) }}" wire:navigate>Pages collection</x-ui.button>
    </div>
</x-ui.card>
