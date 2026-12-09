{{-- Product / collection picker of a discount. $scope = all | same | collections | products, $model = Livewire property. --}}
@if ($scope === 'collections')
    <div class="mt-3" wire:key="{{ $model }}-collections">
        <x-ui.combobox wire:model.live="{{ $model }}" :options="$this->collectionOptions" multiple label="Collections" placeholder="Rechercher des collections" />
    </div>
@elseif ($scope === 'products')
    <div class="mt-3" wire:key="{{ $model }}-products">
        <x-ui.combobox wire:model.live="{{ $model }}" :options="$this->productOptions" multiple label="Produits" placeholder="Rechercher des produits" />
    </div>
@endif
