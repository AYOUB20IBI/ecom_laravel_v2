{{-- One level of the menu tree (recursive, 3 levels max). --}}
@foreach ($items as $index => $item)
    <li wire:sort:item="{{ $parent ? $parent.':'.$item['id'] : $item['id'] }}" wire:key="mi-{{ $item['id'] }}" @class(['border-t border-line' => $depth === 1])>
        <div @class(['flex items-center gap-2 px-4 text-sm', 'py-2.5' => $depth === 1, 'py-2' => $depth > 1])>
            <span wire:sort:handle class="cursor-grab text-ink-subdued"><flux:icon.bars-2 variant="micro" class="size-4" /></span>
            <span @class(['flex-1 min-w-0 truncate', 'font-medium' => $depth === 1, 'font-medium text-ink' => $depth === 2 && ! empty($item['children']), 'text-ink' => $depth === 3])>
                {{ $item['label'] }}
                <span class="ml-1 text-xs font-normal text-ink-subdued">{{ \App\Models\Menu::TYPES[$item['type']] ?? '' }}</span>
                @if ($depth === 1 && ! empty($item['mega']['enabled']))
                    <x-ui.badge tone="info" class="ml-1">Méga menu</x-ui.badge>
                @endif
            </span>
            @if ($depth > 1)
                <button type="button" wire:click="outdent('{{ $parent }}', '{{ $item['id'] }}')" class="rounded-md p-1 text-ink-subdued hover:bg-black/5" title="Remonter d'un niveau" aria-label="Remonter d'un niveau"><flux:icon.arrow-left variant="micro" class="size-4" /></button>
            @endif
            @if ($index > 0 && $depth < \App\Livewire\Admin\Menus\Form::MAX_DEPTH)
                <button type="button" wire:click="indent('{{ $item['id'] }}')" class="rounded-md p-1 text-ink-subdued hover:bg-black/5" title="Mettre sous l'élément au-dessus" aria-label="Mettre en sous-menu"><flux:icon.arrow-right variant="micro" class="size-4" /></button>
            @endif
            @if ($depth < \App\Livewire\Admin\Menus\Form::MAX_DEPTH)
                <button type="button" wire:click="openItem(null, '{{ $item['id'] }}')" class="rounded-md p-1 text-ink-subdued hover:bg-black/5" title="{{ $depth === 1 ? 'Ajouter une colonne / un sous-élément' : 'Ajouter un lien' }}" aria-label="Ajouter un sous-élément"><flux:icon.plus variant="micro" class="size-4" /></button>
            @endif
            <button type="button" wire:click="openItem('{{ $item['id'] }}')" class="rounded-md p-1 text-ink-subdued hover:bg-black/5" title="Modifier" aria-label="Modifier"><flux:icon.pencil variant="micro" class="size-4" /></button>
            <button type="button" wire:click="removeItem('{{ $item['id'] }}')" wire:confirm="{{ empty($item['children']) ? 'Supprimer cet élément ?' : 'Supprimer cet élément et ses sous-éléments ?' }}" class="rounded-md p-1 text-ink-subdued hover:bg-black/5" title="Supprimer" aria-label="Supprimer"><flux:icon.trash variant="micro" class="size-4" /></button>
        </div>
        @if (! empty($item['children']))
            <ul wire:sort="sortChild" class="ml-10 border-l border-line">
                @include('livewire.admin.menus.partials.items', ['items' => $item['children'], 'parent' => $item['id'], 'depth' => $depth + 1])
            </ul>
        @endif
    </li>
@endforeach
