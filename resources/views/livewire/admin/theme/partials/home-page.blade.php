{{-- Boutique en ligne › Page d'accueil: sections du thème or a page (b7al WordPress). --}}
<x-ui.card title="Page d'accueil">
    <p class="mb-3 text-sm text-ink-subdued">Ce que les visiteurs voient à l'adresse de la boutique.</p>
    <x-ui.select wire:model.live="homePage" :options="$homeOptions" label="La page d'accueil affiche" label-hidden :error="$errors->first('homePage')" />
    @if ($homePageModel)
        @unless ($homePageModel->is_published)
            <p class="mt-2 text-sm text-critical-ink">Cette page est masquée : les sections du thème sont affichées à la place.</p>
        @endunless
        <div class="mt-3 flex flex-wrap gap-2">
            <x-ui.button size="sm" href="{{ route('admin.pages.edit', $homePageModel) }}" wire:navigate>Modifier la page</x-ui.button>
            <x-ui.button size="sm" href="{{ route('admin.pages.builder', $homePageModel) }}" icon="paint-brush">Concevoir</x-ui.button>
        </div>
    @else
        <div class="mt-3"><x-ui.button size="sm" href="{{ route('admin.theme.edit') }}" wire:navigate>Modifier les sections</x-ui.button></div>
    @endif
</x-ui.card>
