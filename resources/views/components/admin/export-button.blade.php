{{-- « Exporter » with the file format: Excel (.xlsx, recommended) or CSV. Calls export('xlsx'|'csv'). --}}
<x-ui.dropdown width="w-52">
    <x-slot:trigger>
        <x-ui.button icon-trailing="chevron-down" wire:loading.attr="disabled" wire:target="export">Exporter</x-ui.button>
    </x-slot:trigger>
    <x-ui.dropdown.item icon="table-cells" wire:click="export('xlsx')">Excel (.xlsx)</x-ui.dropdown.item>
    <x-ui.dropdown.item icon="document-text" wire:click="export('csv')">CSV</x-ui.dropdown.item>
</x-ui.dropdown>
