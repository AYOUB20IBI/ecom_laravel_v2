{{--
    Référencement (SEO) card shared by products, collections, pages and blog posts:
    Google preview, live score (seoScore in app.js, same rules as App\Support\Seo\SeoScore),
    title / description / URL, and the « Image de partage » (automatic, uploaded or picked in Fichiers).
    The Livewire component uses WithSeoImage and has seoTitle, seoDescription and slug.
--}}
@props([
    'prefix',                    // URL path before the slug: produits, collections, pages, blog
    'preview' => null,           // $this->seoImagePreview($model)
    'autoLabel' => '',           // what « Automatique » uses
    'media' => null,             // Fichiers images when the picker is open
    'titleField' => 'title',
    'contentFields' => ['description'],
    'placeholder' => 'Titre',
])
@php
    $host = parse_url(config('app.url'), PHP_URL_HOST);
    $custom = $preview && ! $preview['auto'];
@endphp

<x-ui.card title="Référencement (SEO)"
           x-data="seoScore({ titleField: {{ Js::from($titleField) }}, contentFields: {{ Js::from($contentFields) }}, autoImage: {{ Js::from((bool) ($preview['auto'] ?? false)) }} })">
    {{-- SEO Score (mis à jour pendant la saisie) --}}
    <div x-data="{ tips: false }" class="mb-4 border-b border-line pb-4">
        <x-admin.seo-ring live />
        <button type="button" class="mt-3 text-sm font-medium text-ink-link hover:underline" @click="tips = !tips"
                x-text="tips ? 'Masquer les conseils' : 'Voir les conseils (' + checks.filter(c => c.status !== 'good').length + ')'"></button>
        <ul x-show="tips" x-cloak class="mt-2 space-y-1.5">
            <template x-for="check in checks" :key="check.key">
                <li class="flex items-start gap-2 text-sm">
                    <span class="mt-1.5 size-2 shrink-0 rounded-full"
                          :class="check.status === 'good' ? 'bg-emerald-500' : (check.status === 'warning' ? 'bg-amber-400' : 'bg-critical')"></span>
                    <span class="min-w-0 flex-1" x-text="check.message"></span>
                    <span class="shrink-0 text-xs tabular-nums text-ink-subdued" x-text="check.points + '/' + check.max"></span>
                </li>
            </template>
        </ul>
    </div>

    {{-- Aperçu Google --}}
    <div class="rounded-lg border border-line p-3">
        <p class="truncate text-xs text-[#202124]">{{ $host }} › {{ $prefix }} › <span x-text="$wire.slug || '…'"></span></p>
        <p class="mt-0.5 truncate text-base text-[#1a0dab]" x-text="$wire.seoTitle || $wire[titleField] || {{ Js::from($placeholder) }}"></p>
        <p class="mt-0.5 line-clamp-2 text-sm text-[#4d5156]" x-text="$wire.seoDescription || excerpt() || 'Ajoutez une méta-description pour voir comment cette page apparaît dans les résultats de recherche.'"></p>
    </div>

    <div class="mt-4 space-y-4">
        <div>
            <x-ui.input label="Titre de la page" wire:model="seoTitle" maxlength="70" />
            <p class="mt-1 text-xs text-ink-subdued"><span x-text="($wire.seoTitle || '').length"></span> / 60 caractères conseillés · vide = titre de la page</p>
        </div>
        <div>
            <x-ui.input label="Méta-description" wire:model="seoDescription" multiline rows="3" maxlength="320" />
            <p class="mt-1 text-xs text-ink-subdued"><span x-text="($wire.seoDescription || '').length"></span> / 160 caractères conseillés</p>
        </div>
        <x-ui.input label="Identifiant d'URL" wire:model="slug" prefix="/{{ $prefix }}/" maxlength="190" />

        {{-- Image de partage --}}
        <div>
            <p class="text-sm font-medium">Image de partage</p>
            <p class="text-xs text-ink-subdued">Affichée dans Google Images et quand le lien est partagé (WhatsApp, Facebook…). 1200 × 630 px conseillé.</p>
            <div class="mt-2 flex flex-wrap items-start gap-4">
                <div class="relative flex aspect-[1.91/1] w-48 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-line bg-surface-subdued">
                    @if ($preview)
                        <img src="{{ $preview['url'] }}" alt="{{ $preview['alt'] }}" class="size-full object-cover">
                    @else
                        <flux:icon.photo class="size-8 text-ink-disabled" />
                    @endif
                    <div wire:loading.flex wire:target="seoImageUpload" class="absolute inset-0 items-center justify-center bg-white/70 text-xs font-medium">Envoi…</div>
                </div>
                <div class="min-w-0 flex-1 space-y-2">
                    <p class="text-sm">
                        @if (! $preview)
                            <span class="text-ink-subdued">Aucune image : automatique ({{ $autoLabel }}) dès qu'il y en a une, ou choisissez-en une.</span>
                        @elseif ($preview['auto'])
                            <x-ui.badge tone="info">Automatique</x-ui.badge> <span class="text-ink-subdued">{{ ucfirst($autoLabel) }}.</span>
                        @elseif ($preview['pending'] ?? false)
                            <x-ui.badge tone="attention">Nouvelle image</x-ui.badge> <span class="text-ink-subdued">Enregistrée avec la page.</span>
                        @else
                            <x-ui.badge tone="success">Personnalisée</x-ui.badge>
                        @endif
                    </p>
                    <div class="flex flex-wrap gap-2">
                        <label class="inline-flex h-7 cursor-pointer items-center gap-1.5 rounded-full bg-white px-2.5 text-sm font-semibold text-ink shadow-btn hover:bg-surface-hover focus-within:outline-2 focus-within:outline-ink-link">
                            <flux:icon.arrow-up-tray variant="micro" class="size-4" /> Téléverser
                            <input type="file" wire:model="seoImageUpload" accept="image/jpeg,image/png,image/webp,image/gif" class="sr-only">
                        </label>
                        <x-ui.button size="sm" icon="photo" wire:click="$set('seoMediaOpen', true)" x-on:click="$dispatch('open-modal', 'seo-media')">Choisir dans les fichiers</x-ui.button>
                        @if ($custom)
                            <x-ui.button size="sm" variant="plain" wire:click="useAutomaticSeoImage">Utiliser l'image automatique</x-ui.button>
                        @endif
                    </div>
                    @error('seoImageUpload') <p class="text-sm text-critical-ink">{{ $message }}</p> @enderror
                    @if ($custom)
                        <x-ui.input label="Texte alternatif" wire:model="seoImageAlt" maxlength="190" placeholder="Décrivez l'image (pour Google et l'accessibilité)" />
                    @endif
                </div>
            </div>
        </div>
    </div>
</x-ui.card>

<x-ui.modal name="seo-media" title="Choisir une image dans les fichiers" size="lg">
    <div class="space-y-3">
        <x-ui.input wire:model.live.debounce.400ms="seoMediaSearch" placeholder="Rechercher une image" label="Rechercher" label-hidden search maxlength="100" />
        @if ($media === null)
            <p class="py-6 text-center text-sm text-ink-subdued">Chargement…</p>
        @elseif ($media->isEmpty())
            <p class="py-6 text-center text-sm text-ink-subdued">Aucune image. Téléversez-en dans Contenu › Fichiers ou avec « Téléverser ».</p>
        @else
            <div class="grid max-h-[60vh] grid-cols-3 gap-2 overflow-y-auto sm:grid-cols-4">
                @foreach ($media as $file)
                    <button type="button" wire:key="seo-media-{{ $file->id }}" wire:click="pickSeoImage({{ $file->id }})"
                            class="group overflow-hidden rounded-lg border border-line text-left hover:border-ink focus:outline-none focus:ring-2 focus:ring-ink">
                        <img src="{{ $file->url() }}" alt="{{ $file->alt }}" loading="lazy" class="aspect-square w-full object-cover">
                        <span class="block truncate px-1.5 py-1 text-[11px] text-ink-subdued">{{ $file->original_name }}</span>
                    </button>
                @endforeach
            </div>
        @endif
    </div>
</x-ui.modal>
