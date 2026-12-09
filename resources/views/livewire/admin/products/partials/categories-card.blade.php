{{-- Catégories (b7al WordPress): arbre de cases à cocher + ajout rapide. Facultatif. --}}
@php
    $parentOptions = ['' => '— Aucune (catégorie principale) —']
        + collect($allCategories)->mapWithKeys(fn ($c) => [$c['id'] => str_repeat('— ', $c['depth']).$c['name']])->all();
@endphp

<x-ui.card title="Catégories" x-data="{ q: '', adding: false }">
    <x-slot:actions><span class="text-xs text-ink-subdued">Facultatif</span></x-slot:actions>

    @if (count($allCategories) > 6)
        <div class="field-box mb-2 flex items-center gap-1.5 px-2.5">
            <flux:icon.magnifying-glass variant="micro" class="size-4 text-ink-subdued" />
            <input type="search" x-model="q" placeholder="Rechercher une catégorie" maxlength="120" aria-label="Rechercher une catégorie"
                   x-on:keydown.enter.prevent class="h-8 w-full bg-transparent text-sm outline-none placeholder:text-ink-disabled">
        </div>
    @endif

    <div class="max-h-60 space-y-1.5 overflow-auto rounded-lg border border-line p-2.5">
        @forelse ($allCategories as $category)
            <div wire:key="cat-{{ $category['id'] }}" style="padding-left: {{ $category['depth'] * 18 }}px"
                 x-show="!q || @js(mb_strtolower($category['name'])).includes(q.toLowerCase())">
                <x-ui.checkbox wire:model="categoryIds" value="{{ $category['id'] }}" :label="$category['name']" />
            </div>
        @empty
            <p class="text-sm text-ink-subdued">Aucune catégorie pour l’instant.</p>
        @endforelse
    </div>
    @error('categoryIds.*') <p class="mt-1 text-sm text-critical-ink">{{ $message }}</p> @enderror

    <button type="button" x-show="!adding" @click="adding = true; $nextTick(() => $refs.newCategory.querySelector('input').focus())"
            class="mt-3 inline-flex items-center gap-1 text-sm font-medium text-ink-link hover:underline">
        <flux:icon.plus variant="micro" class="size-4" /> Ajouter une nouvelle catégorie
    </button>

    <div x-show="adding" x-cloak class="mt-3 space-y-3 border-t border-line pt-3">
        <div x-ref="newCategory">
            <x-ui.input label="Nom de la catégorie" wire:model="newCategory" maxlength="120" x-on:keydown.enter.prevent="$wire.addCategory()" />
        </div>
        @if (count($allCategories))
            <x-ui.select wire:model="newCategoryParent" label="Catégorie parente" :options="$parentOptions" placeholder="— Aucune (catégorie principale) —" />
        @endif
        <div class="flex gap-2">
            <x-ui.button size="sm" wire:click="addCategory" loading="addCategory">Ajouter la catégorie</x-ui.button>
            <x-ui.button size="sm" variant="tertiary" @click="adding = false">Annuler</x-ui.button>
        </div>
    </div>
</x-ui.card>
