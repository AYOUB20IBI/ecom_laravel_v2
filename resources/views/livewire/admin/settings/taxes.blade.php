<x-admin.settings-shell title="Taxes">
    <x-ui.save-bar save="save" />

    <form wire:submit="save" class="space-y-4">
        <x-ui.card title="TVA">
            <div class="max-w-xs">
                <x-ui.input label="Taux de TVA" type="number" step="0.01" min="0" max="100" wire:model="rate" suffix="%" />
            </div>
        </x-ui.card>

        <x-ui.card title="Calcul des prix">
            <div class="space-y-3">
                <x-ui.checkbox wire:model="pricesIncludeTax" label="Les prix incluent la TVA (TTC)"
                               help="Décochez si vos prix sont saisis hors taxes (HT) : la TVA sera ajoutée au paiement." />
            </div>
        </x-ui.card>

        <div class="flex justify-end">
            <x-ui.button type="submit" variant="primary" loading="save">Enregistrer</x-ui.button>
        </div>
    </form>
</x-admin.settings-shell>
