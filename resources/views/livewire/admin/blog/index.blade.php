<x-ui.page title="Articles de blog">
    <x-slot:actions>
        <x-admin.export-button />
        <x-ui.button x-on:click="$dispatch('open-modal', 'import')">Importer</x-ui.button>
        <x-ui.button variant="primary" href="{{ route('admin.blog.create') }}" wire:navigate>Créer un article</x-ui.button>
    </x-slot:actions>

    <x-ui.card :padding="false">
        @if (! $hasAny)
            <x-ui.empty-state heading="Rédigez votre premier article" icon="newspaper">
                Partagez des nouveautés, des conseils ou l'histoire de votre marque avec vos clients.
                <x-slot:actions><x-ui.button variant="primary" href="{{ route('admin.blog.create') }}" wire:navigate>Créer un article</x-ui.button></x-slot:actions>
            </x-ui.empty-state>
        @else
            <div class="border-b border-line"><x-ui.tabs :tabs="\App\Livewire\Admin\Blog\Index::TABS" model="tab" :current="$tab" /></div>
            <div class="border-b border-line px-3 py-2">
                <x-ui.input wire:model.live.debounce.400ms="search" placeholder="Rechercher des articles" label="Rechercher" label-hidden search maxlength="100" />
            </div>
            <x-ui.table>
                <x-slot:head><th class="w-12"></th><th>Titre</th><th>Statut</th><th>Auteur</th><th>Modifié</th></x-slot:head>
                @forelse ($posts as $post)
                    <tr wire:key="bp-{{ $post->id }}">
                        <td>
                            <div class="flex size-10 items-center justify-center overflow-hidden rounded-lg border border-line bg-surface-subdued">
                                @if ($post->image_path)<img src="{{ $post->imageUrl() }}" alt="" class="size-full object-cover" loading="lazy">@else<flux:icon.photo variant="micro" class="size-4 text-ink-disabled" />@endif
                            </div>
                        </td>
                        <td><a href="{{ route('admin.blog.edit', $post) }}" wire:navigate class="font-semibold hover:underline">{{ $post->title }}</a></td>
                        <td>
                            @if ($post->status === 'published' && $post->published_at?->isFuture())
                                <x-ui.badge tone="info">Programmé</x-ui.badge>
                            @elseif ($post->status === 'published')
                                <x-ui.badge tone="success">Publié</x-ui.badge>
                            @else
                                <x-ui.badge>Brouillon</x-ui.badge>
                            @endif
                        </td>
                        <td class="whitespace-nowrap text-ink-subdued">{{ $post->author?->name ?? '—' }}</td>
                        <td class="whitespace-nowrap text-ink-subdued">{{ $post->updated_at->diffForHumans() }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="py-8 text-center text-ink-subdued">Aucun article trouvé.</td></tr>
                @endforelse
            </x-ui.table>
            @if ($posts->hasPages())<div class="border-t border-line px-4 py-2">{{ $posts->links() }}</div>@endif
        @endif
    </x-ui.card>

    <x-admin.import-modal :metafields="false" title="Importer des articles (CSV ou Excel)" :template="route('admin.blog.import-template')">
        <p class="text-ink-subdued">Colonnes : <code class="text-xs">{{ implode(', ', \App\Jobs\ImportBlogPosts::COLUMNS) }}</code>.</p>
        <ul class="list-disc space-y-1 pl-5 text-ink-subdued">
            <li>Un article existant (même <code>handle</code>) est mis à jour.</li>
            <li><code>status</code> : <code>published</code> ou <code>draft</code>. <code>published_at</code> : <code>2026-12-09 14:30</code>. <code>tags</code> séparés par des virgules.</li>
            <li><code>seo_title</code> (70 caractères) et <code>seo_description</code> (320) : vide = inchangé, « - » = supprimé.</li>
        </ul>
    </x-admin.import-modal>
</x-ui.page>
