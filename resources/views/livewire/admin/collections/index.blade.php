<x-ui.page title="Collections">
    <x-slot:actions>
        <x-admin.export-button />
        <x-ui.button x-on:click="$dispatch('open-modal', 'import')">Importer</x-ui.button>
        <x-ui.button variant="primary" href="{{ route('admin.collections.create') }}" wire:navigate>Créer une collection</x-ui.button>
    </x-slot:actions>

    <x-ui.card :padding="false">
        @if (! $hasAny)
            <x-ui.empty-state heading="Regroupez vos produits en collections" icon="rectangle-stack">
                Les collections aident les clients à trouver vos produits par catégorie (Homme, Soldes, Nouveautés…).
                <x-slot:actions>
                    <x-ui.button variant="primary" href="{{ route('admin.collections.create') }}" wire:navigate>Créer une collection</x-ui.button>
                </x-slot:actions>
            </x-ui.empty-state>
        @else
            <div class="border-b border-line px-3 py-2">
                <x-ui.input wire:model.live.debounce.400ms="search" placeholder="Rechercher des collections" label="Rechercher" label-hidden search maxlength="100" />
            </div>
            <x-ui.table>
                <x-slot:head><th class="w-12"></th><th>Titre</th><th>Produits</th><th>Conditions</th><th>Statut</th></x-slot:head>
                @forelse ($collections as $collection)
                    <tr wire:key="c-{{ $collection->id }}">
                        <td>
                            <div class="flex size-10 items-center justify-center overflow-hidden rounded-lg border border-line bg-surface-subdued">
                                @if ($collection->imageUrl())<img src="{{ $collection->imageUrl() }}" alt="" class="size-full object-cover">@else<flux:icon.photo variant="micro" class="size-4 text-ink-disabled" />@endif
                            </div>
                        </td>
                        <td><a href="{{ route('admin.collections.edit', $collection) }}" wire:navigate class="font-semibold hover:underline">{{ $collection->title }}</a></td>
                        <td class="text-ink-subdued">{{ $collection->products_count }}</td>
                        <td class="max-w-72 truncate text-ink-subdued">
                            @if ($collection->isAutomatic())
                                {{ collect($collection->rules ?? [])->map(fn ($r) => \App\Support\CollectionRules::describe($r))->implode($collection->rules_match_all ? ' et ' : ' ou ') }}
                            @else
                                Manuelle
                            @endif
                        </td>
                        <td>
                            @if ($collection->is_published)<x-ui.badge tone="success">Publiée</x-ui.badge>@else<x-ui.badge>Masquée</x-ui.badge>@endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="py-8 text-center text-ink-subdued">Aucune collection trouvée.</td></tr>
                @endforelse
            </x-ui.table>
            @if ($collections->hasPages())<div class="border-t border-line px-4 py-2">{{ $collections->links() }}</div>@endif
        @endif
    </x-ui.card>

    <x-admin.import-modal title="Importer des collections (CSV ou Excel)" :template="route('admin.collections.import-template')">
            <p class="text-ink-subdued">Colonnes : <code class="text-xs">handle, title, description, type, sort_order, published, seo_title, seo_description, conditions_match, conditions, products</code>.</p>
            <ul class="list-disc space-y-1 pl-5 text-ink-subdued">
                <li>Une collection existante (même <code>handle</code>) est mise à jour.</li>
                <li><code>seo_title</code> (70 caractères) et <code>seo_description</code> (320) : vide = inchangé, « - » = supprimé.</li>
                <li><code>type</code> : <code>manual</code> ou <code>automatic</code>. Collection manuelle : <code>products</code> liste les handles des produits, séparés par des virgules.</li>
                <li>Collection automatique : <code>conditions</code> au format <code>champ|condition|valeur</code>, séparées par « ; » (ex. <code>tag|equals|été; price|less_than|100.00</code>).</li>
            </ul>
    </x-admin.import-modal>
</x-ui.page>
