<x-ui.page title="Personnaliser le thème" :back="route('admin.theme.index')" full>
    <x-slot:actions>
        <x-ui.button href="{{ url('/') }}" target="_blank" icon="eye">Voir la boutique</x-ui.button>
        <x-ui.button variant="primary" wire:click="save" loading="save">Enregistrer</x-ui.button>
    </x-slot:actions>

    <x-ui.save-bar save="save" />

    <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_320px]">
        {{-- Home page sections --}}
        <x-ui.card title="Page d'accueil" :padding="false">
            <x-slot:actions>
                <x-ui.dropdown>
                    <x-slot:trigger><x-ui.button size="sm" icon="plus">Ajouter une section</x-ui.button></x-slot:trigger>
                    @foreach (\App\Support\Theme::SECTIONS as $type => $meta)
                        <x-ui.dropdown.item :icon="$meta['icon']" wire:click="addSection('{{ $type }}')">{{ $meta['label'] }}</x-ui.dropdown.item>
                    @endforeach
                </x-ui.dropdown>
            </x-slot:actions>

            @if (empty($sections))
                <x-ui.empty-state heading="Aucune section" icon="squares-plus">Ajoutez des sections pour composer votre page d'accueil.</x-ui.empty-state>
            @else
                <ul wire:sort="sortSection" class="mt-3">
                    @foreach ($sections as $i => $section)
                        @php $meta = \App\Support\Theme::SECTIONS[$section['type']]; $s = $section['settings']; $open = $openSection === $section['id']; @endphp
                        <li wire:sort:item="{{ $section['id'] }}" wire:key="sec-{{ $section['id'] }}" class="border-t border-line">
                            <div class="flex items-center gap-2 px-4 py-2.5">
                                <span wire:sort:handle class="cursor-grab text-ink-subdued" title="Déplacer"><flux:icon.bars-2 variant="micro" class="size-4" /></span>
                                <flux:icon :name="$meta['icon']" variant="micro" class="size-4 text-ink-subdued" />
                                <button type="button" class="flex-1 text-left text-sm font-medium" wire:click="$set('openSection', '{{ $open ? '' : $section['id'] }}')">
                                    <span @class(['text-ink-disabled line-through' => ! $section['enabled']])>{{ $meta['label'] }}</span>
                                    @if (! empty($s['heading']))<span class="ml-1 text-ink-subdued">— {{ \Illuminate\Support\Str::limit($s['heading'], 40) }}</span>@endif
                                </button>
                                <button type="button" wire:click="toggleSection('{{ $section['id'] }}')" class="rounded-md p-1 text-ink-subdued hover:bg-black/5" title="{{ $section['enabled'] ? 'Masquer' : 'Afficher' }}">
                                    @if ($section['enabled'])<flux:icon.eye variant="micro" class="size-4" />@else<flux:icon.eye-slash variant="micro" class="size-4" />@endif
                                </button>
                                <button type="button" wire:click="removeSection('{{ $section['id'] }}')" wire:confirm="Supprimer cette section ?" class="rounded-md p-1 text-ink-subdued hover:bg-black/5" title="Supprimer">
                                    <flux:icon.trash variant="micro" class="size-4" />
                                </button>
                                <flux:icon :name="$open ? 'chevron-up' : 'chevron-down'" variant="micro" class="size-4 text-ink-subdued" />
                            </div>

                            @if ($open)
                                <div class="space-y-4 bg-surface-subdued px-4 py-4">
                                    @if (array_key_exists('heading', $s))
                                        <x-ui.input label="Titre" wire:model="sections.{{ $i }}.settings.heading" maxlength="160" />
                                    @endif
                                    @if (array_key_exists('text', $s))
                                        <x-ui.input label="Texte" wire:model="sections.{{ $i }}.settings.text" multiline rows="3" maxlength="2000" />
                                    @endif
                                    @if (array_key_exists('button_label', $s))
                                        <div class="grid gap-4 sm:grid-cols-2">
                                            <x-ui.input label="Texte du bouton" wire:model="sections.{{ $i }}.settings.button_label" maxlength="60" />
                                            <x-ui.input label="Lien du bouton" wire:model="sections.{{ $i }}.settings.button_url" placeholder="/collections/all" maxlength="500" />
                                        </div>
                                    @endif
                                    @if (array_key_exists('image_path', $s))
                                        <div class="flex items-center gap-3">
                                            <div class="flex h-16 w-28 items-center justify-center overflow-hidden rounded-lg border border-line bg-white">
                                                @if ($s['image_path'])<img src="{{ Storage::url($s['image_path']) }}" alt="" class="size-full object-cover">@else<flux:icon.photo class="size-6 text-ink-disabled" />@endif
                                            </div>
                                            <label class="inline-flex h-8 cursor-pointer items-center rounded-lg bg-white px-3 text-sm font-semibold shadow-btn hover:bg-surface-hover">
                                                Choisir une image <input type="file" wire:model="sectionImages.{{ $section['id'] }}" accept="image/jpeg,image/png,image/webp" class="sr-only">
                                            </label>
                                            @if ($s['image_path'])<x-ui.button variant="plain" wire:click="removeSectionImage('{{ $section['id'] }}')">Retirer</x-ui.button>@endif
                                        </div>
                                        @error('sectionImages.'.$section['id']) <p class="text-sm text-critical-ink">{{ $message }}</p> @enderror
                                    @endif
                                    @if (array_key_exists('image_position', $s))
                                        <x-ui.select label="Position de l'image" wire:model="sections.{{ $i }}.settings.image_position" :options="['left' => 'À gauche', 'right' => 'À droite']" />
                                    @endif
                                    @if (array_key_exists('collection_id', $s))
                                        <div class="grid gap-4 sm:grid-cols-2">
                                            <x-ui.select label="Collection" wire:model="sections.{{ $i }}.settings.collection_id" :options="['' => 'Tous les produits'] + $collections" />
                                            <x-ui.select label="Nombre de produits" wire:model="sections.{{ $i }}.settings.limit" :options="['4' => '4', '8' => '8', '12' => '12']" />
                                        </div>
                                    @endif
                                    @if (array_key_exists('collection_ids', $s))
                                        <div class="space-y-1">
                                            <span class="block text-sm">Collections affichées</span>
                                            <div class="grid gap-2 rounded-lg border border-line bg-white p-3 sm:grid-cols-2">
                                                @forelse ($collections as $id => $name)
                                                    <x-ui.checkbox wire:model="sections.{{ $i }}.settings.collection_ids" value="{{ $id }}" :label="$name" />
                                                @empty
                                                    <p class="text-xs text-ink-subdued">Créez d'abord des collections.</p>
                                                @endforelse
                                            </div>
                                        </div>
                                    @endif
                                    @foreach (['button_url', 'heading', 'text'] as $field)
                                        @error("sections.$i.settings.$field") <p class="text-sm text-critical-ink">{{ $message }}</p> @enderror
                                    @endforeach
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ui.card>

        {{-- Theme settings --}}
        <div class="space-y-4">
            <x-ui.card title="Logo">
                <div class="flex items-center gap-3">
                    <div class="flex size-16 items-center justify-center overflow-hidden rounded-lg border border-dashed border-line-strong bg-surface-subdued">
                        @if ($logo)<img src="{{ $logo->temporaryUrl() }}" alt="" class="size-full object-contain">
                        @elseif ($logoPath)<img src="{{ Storage::url($logoPath) }}" alt="" class="size-full object-contain">
                        @else<flux:icon.photo class="size-6 text-ink-subdued" />@endif
                    </div>
                    <label class="inline-flex h-8 cursor-pointer items-center rounded-lg bg-white px-3 text-sm font-semibold shadow-btn hover:bg-surface-hover">
                        Choisir <input type="file" wire:model="logo" accept="image/png,image/jpeg,image/webp" class="sr-only">
                    </label>
                </div>
                @error('logo') <p class="mt-2 text-sm text-critical-ink">{{ $message }}</p> @enderror
            </x-ui.card>

            <x-ui.card title="Couleurs">
                <div class="space-y-3">
                    @foreach (['primaryColor' => 'Couleur principale (boutons, bandeau)', 'accentColor' => 'Couleur d\'accent (promotions)', 'backgroundColor' => 'Arrière-plan'] as $prop => $label)
                        <label class="flex items-center justify-between gap-3 text-sm">
                            <span>{{ $label }}</span>
                            <span class="flex items-center gap-2">
                                <input type="color" wire:model.live="{{ $prop }}" class="size-8 cursor-pointer rounded-md border border-line bg-white p-0.5">
                                <span class="w-16 font-mono text-xs text-ink-subdued">{{ $this->{$prop} }}</span>
                            </span>
                        </label>
                    @endforeach
                    @error('primaryColor') <p class="text-sm text-critical-ink">{{ $message }}</p> @enderror
                </div>
            </x-ui.card>

            <x-ui.card title="Typographie">
                <div class="space-y-3">
                    <x-ui.select label="Police des titres" wire:model="headingFont" :options="\App\Support\Theme::FONTS" />
                    <x-ui.select label="Police du texte" wire:model="font" :options="\App\Support\Theme::FONTS" />
                </div>
            </x-ui.card>

            <x-ui.card title="Bandeau d'annonce">
                <x-ui.input label="Texte" wire:model="announcement" maxlength="160" help="Laisser vide pour masquer le bandeau." />
            </x-ui.card>
        </div>
    </div>
</x-ui.page>
