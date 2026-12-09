<x-ui.page title="Boutique en ligne">
    <x-slot:badges>
        @if ($visibility === 'private')
            <x-ui.badge tone="attention">Privée</x-ui.badge>
        @endif
    </x-slot:badges>
    <x-slot:actions>
        @can('settings')
            <x-ui.dropdown>
                <x-slot:trigger>
                    <x-ui.button icon-trailing="chevron-down">
                        <span class="inline-flex items-center gap-1.5">
                            <span @class(['size-2 rounded-full', 'bg-[#29845a]' => $visibility === 'public', 'bg-[#b28400]' => $visibility === 'private'])></span>
                            {{ $visibility === 'private' ? 'Privé' : 'Public' }}
                        </span>
                    </x-ui.button>
                </x-slot:trigger>
                <div class="w-72">
                    <button type="button" wire:click="setVisibility('public')" class="flex w-full items-start gap-2 rounded-lg px-2 py-2 text-left hover:bg-surface-hover">
                        <flux:icon.globe-alt variant="micro" class="mt-0.5 size-4 shrink-0 text-ink-subdued" />
                        <span class="min-w-0 flex-1"><span class="block text-sm font-semibold">Public</span><span class="block text-xs text-ink-subdued">Tout le monde peut voir et commander.</span></span>
                        @if ($visibility === 'public')<flux:icon.check variant="micro" class="size-4" />@endif
                    </button>
                    <button type="button" x-on:click="$dispatch('open-modal', 'store-private')" class="flex w-full items-start gap-2 rounded-lg px-2 py-2 text-left hover:bg-surface-hover">
                        <flux:icon.lock-closed variant="micro" class="mt-0.5 size-4 shrink-0 text-ink-subdued" />
                        <span class="min-w-0 flex-1"><span class="block text-sm font-semibold">Privé</span><span class="block text-xs text-ink-subdued">Les visiteurs voient « Bientôt disponible ». Votre équipe connectée voit la boutique.</span></span>
                        @if ($visibility === 'private')<flux:icon.check variant="micro" class="size-4" />@endif
                    </button>
                </div>
            </x-ui.dropdown>
        @endcan
        <x-ui.button href="{{ url('/') }}" target="_blank" icon="eye">Prévisualiser la boutique</x-ui.button>
        <x-ui.dropdown>
            <x-slot:trigger><x-ui.button icon="ellipsis-horizontal" aria-label="Plus d'actions" /></x-slot:trigger>
            <x-ui.dropdown.item icon="paint-brush" href="{{ route('admin.theme.edit') }}" wire:navigate>Personnaliser le thème</x-ui.dropdown.item>
            <x-ui.dropdown.item icon="document-text" href="{{ route('admin.pages.index') }}" wire:navigate>Pages</x-ui.dropdown.item>
            <x-ui.dropdown.item icon="rectangle-group" href="{{ route('admin.page-templates.index') }}" wire:navigate>Modèles de pages</x-ui.dropdown.item>
            <x-ui.dropdown.item icon="bars-3" href="{{ route('admin.menus.index') }}" wire:navigate>Menus</x-ui.dropdown.item>
            <x-ui.dropdown.item icon="link" x-on:click="$copy(@js(url('/')), 'Lien copié')">Copier le lien de la boutique</x-ui.dropdown.item>
        </x-ui.dropdown>
    </x-slot:actions>

    <div class="space-y-4">
        {{-- Thème actuel --}}
        <x-ui.card :padding="false">
            <div class="bg-[#f1f1f1] p-4 sm:p-6">
                <div class="relative mx-auto max-w-4xl">
                    {{-- Desktop preview: the real storefront scaled down --}}
                    <div x-data="{ s: 0.5 }" x-init="const r = () => s = $el.clientWidth / 1280; r(); new ResizeObserver(r).observe($el)"
                         class="relative overflow-hidden rounded-xl border border-black/10 bg-white shadow-sm" :style="{ height: Math.round(800 * s) + 'px' }" style="height: 400px">
                        <iframe src="{{ url('/') }}" title="Aperçu de la boutique (ordinateur)" tabindex="-1" aria-hidden="true" loading="lazy"
                                class="pointer-events-none absolute left-0 top-0 origin-top-left border-0" style="width:1280px;height:800px" :style="{ transform: 'scale(' + s + ')' }"></iframe>
                    </div>
                    {{-- Mobile preview --}}
                    <div class="absolute -bottom-3 right-4 hidden w-[118px] overflow-hidden rounded-[18px] border-4 border-[#1a1a1a] bg-white shadow-lg sm:block" style="height: 236px">
                        <iframe src="{{ url('/') }}" title="Aperçu de la boutique (mobile)" tabindex="-1" aria-hidden="true" loading="lazy"
                                class="pointer-events-none absolute left-0 top-0 origin-top-left border-0" style="width:375px;height:750px;transform:scale(.2987)"></iframe>
                    </div>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-3 border-t border-line px-4 py-3">
                <div class="min-w-0 flex-1">
                    <div class="flex items-center gap-2">
                        <p class="truncate text-sm font-semibold">{{ $themeName }}</p>
                        <x-ui.badge tone="success">Thème actuel</x-ui.badge>
                    </div>
                    <p class="text-xs text-ink-subdued">
                        Ajouté : {{ $installedAt->translatedFormat('j M Y') }}
                        @if ($savedAt) · Dernier enregistrement : {{ $savedAt->diffForHumans() }} @endif
                    </p>
                </div>
                <x-ui.dropdown>
                    <x-slot:trigger><x-ui.button icon="ellipsis-horizontal" aria-label="Actions du thème" /></x-slot:trigger>
                    <x-ui.dropdown.item icon="pencil" x-on:click="$dispatch('open-modal', 'rename-theme')">Renommer</x-ui.dropdown.item>
                    <x-ui.dropdown.item icon="eye" href="{{ url('/') }}" target="_blank">Prévisualiser</x-ui.dropdown.item>
                </x-ui.dropdown>
                <x-ui.button variant="primary" href="{{ route('admin.theme.edit') }}" wire:navigate>Modifier le thème</x-ui.button>
            </div>
        </x-ui.card>

        <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_320px]">
            {{-- Pages --}}
            <x-ui.card title="Pages" :padding="false">
                <x-slot:actions>
                    <x-ui.button size="sm" href="{{ route('admin.pages.create') }}" wire:navigate icon="plus">Ajouter une page</x-ui.button>
                </x-slot:actions>
                @if ($pages->isEmpty())
                    <x-ui.empty-state heading="Aucune page" icon="document-text">Créez des pages et concevez-les par glisser-déposer avec le constructeur.</x-ui.empty-state>
                @else
                    <ul class="mt-3 divide-y divide-line border-t border-line">
                        @foreach ($pages as $page)
                            <li class="flex items-center gap-3 px-4 py-2.5" wire:key="tp-{{ $page->id }}">
                                <div class="min-w-0 flex-1">
                                    <a href="{{ route('admin.pages.edit', $page) }}" wire:navigate class="truncate text-sm font-semibold hover:underline">{{ $page->title }}</a>
                                    <p class="text-xs text-ink-subdued">/pages/{{ $page->slug }} · {{ $page->updated_at->diffForHumans() }}</p>
                                </div>
                                @if ($page->id === $homePageModel?->id)<x-ui.badge tone="success">Page d'accueil</x-ui.badge>@endif
                                @unless ($page->is_published)<x-ui.badge>Masquée</x-ui.badge>@endunless
                                @if ($page->editor === 'builder')<x-ui.badge tone="info">Constructeur</x-ui.badge>@endif
                                <x-ui.button size="sm" href="{{ route('admin.pages.builder', $page) }}" icon="paint-brush">Concevoir</x-ui.button>
                            </li>
                        @endforeach
                    </ul>
                    <div class="border-t border-line px-4 py-2.5">
                        <a href="{{ route('admin.pages.index') }}" wire:navigate class="text-sm font-medium text-ink-link hover:underline">Voir les {{ $pagesCount }} pages</a>
                    </div>
                @endif
            </x-ui.card>

            <div class="space-y-4">
                @include('livewire.admin.theme.partials.home-page')
                @include('livewire.admin.theme.partials.layout-templates')
                <x-ui.card title="En-tête et pied de page">
                    <dl class="space-y-2 text-sm">
                        @foreach (['header' => 'En-tête', 'footer' => 'Pied de page'] as $kind => $label)
                            <div class="flex items-center justify-between gap-3">
                                <dt class="text-ink-subdued">{{ $label }}</dt>
                                <dd class="truncate font-medium">
                                    @if ($parts->has($kind))
                                        <a href="{{ route('admin.page-templates.builder', $parts[$kind]) }}" class="hover:underline">{{ $parts[$kind]->name }}</a>
                                    @else
                                        Par défaut
                                    @endif
                                </dd>
                            </div>
                        @endforeach
                    </dl>
                    <div class="mt-3"><x-ui.button size="sm" href="{{ route('admin.page-templates.index', ['tab' => 'header']) }}" wire:navigate>Concevoir</x-ui.button></div>
                </x-ui.card>
                <x-ui.card title="Modèles">
                    <p class="text-sm text-ink-subdued">Réutilisez une page entière ou une section, et partagez-les en JSON (exporter / importer).</p>
                    <p class="mt-2 text-sm"><span class="font-semibold">{{ $templatesCount }}</span> modèle(s)</p>
                    <div class="mt-3"><x-ui.button size="sm" href="{{ route('admin.page-templates.index') }}" wire:navigate>Gérer les modèles</x-ui.button></div>
                </x-ui.card>
                <x-ui.card title="Préférences">
                    <dl class="space-y-2 text-sm">
                        <div class="flex justify-between gap-3"><dt class="text-ink-subdued">Visibilité</dt><dd class="font-medium">{{ $visibility === 'private' ? 'Privée' : 'Publique' }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-ink-subdued">Adresse</dt><dd class="truncate font-medium">{{ parse_url(url('/'), PHP_URL_HOST) }}</dd></div>
                    </dl>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <x-ui.button size="sm" href="{{ route('admin.theme.edit') }}" wire:navigate>Personnaliser le thème</x-ui.button>
                        <x-ui.button size="sm" href="{{ route('admin.menus.index') }}" wire:navigate>Menus</x-ui.button>
                    </div>
                </x-ui.card>
            </div>
        </div>
    </div>

    @can('settings')
        <x-ui.modal name="store-private" title="Rendre la boutique privée ?" size="sm">
            <div class="space-y-3">
                <p class="text-sm text-ink-subdued">Les visiteurs verront une page « Bientôt disponible » avec ce message. Les membres de l'équipe connectés continuent de voir la boutique.</p>
                <x-ui.input label="Message aux visiteurs" wire:model="privateMessage" multiline rows="3" maxlength="500" :error="$errors->first('privateMessage')" />
            </div>
            <x-slot:footer>
                <x-ui.button x-on:click="$dispatch('close-modal', 'store-private')">Annuler</x-ui.button>
                @if ($visibility === 'private')
                    <x-ui.button variant="primary" wire:click="savePrivateMessage" loading="savePrivateMessage">Enregistrer le message</x-ui.button>
                @else
                    <x-ui.button variant="primary" wire:click="makePrivate" loading="makePrivate">Rendre privée</x-ui.button>
                @endif
            </x-slot:footer>
        </x-ui.modal>
    @endcan

    <x-ui.modal name="rename-theme" title="Renommer le thème" size="sm">
        <x-ui.input label="Nom du thème" wire:model="themeName" maxlength="60" :error="$errors->first('themeName')" />
        <x-slot:footer>
            <x-ui.button x-on:click="$dispatch('close-modal', 'rename-theme')">Annuler</x-ui.button>
            <x-ui.button variant="primary" wire:click="renameTheme" loading="renameTheme">Enregistrer</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</x-ui.page>
