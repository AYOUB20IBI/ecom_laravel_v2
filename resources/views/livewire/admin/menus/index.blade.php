<x-ui.page title="Menus">
    <x-slot:actions>
        <x-ui.button variant="primary" href="{{ route('admin.menus.create') }}" wire:navigate>Créer un menu</x-ui.button>
    </x-slot:actions>

    <x-ui.card :padding="false">
        <x-ui.table>
            <x-slot:head><th>Menu</th><th>Éléments</th></x-slot:head>
            @forelse ($menus as $menu)
                <tr wire:key="mn-{{ $menu->id }}">
                    <td>
                        <a href="{{ route('admin.menus.edit', $menu) }}" wire:navigate class="font-semibold hover:underline">{{ $menu->title }}</a>
                        <p class="text-xs text-ink-subdued">{{ $menu->handle }}</p>
                    </td>
                    <td class="text-ink-subdued">{{ collect($menu->items)->pluck('label')->implode(', ') ?: '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="2" class="py-8 text-center text-ink-subdued">Aucun menu.</td></tr>
            @endforelse
        </x-ui.table>
    </x-ui.card>
</x-ui.page>
