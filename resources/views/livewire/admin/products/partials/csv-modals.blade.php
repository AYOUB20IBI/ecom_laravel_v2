{{-- Products export / import, each with two tabs: Standard (our file) and WooCommerce (WordPress CSV). --}}
@php
    $tabClass = "whitespace-nowrap rounded-full px-3 py-1.5 text-sm font-medium transition";
    $columns = implode(', ', \App\Jobs\ImportProducts::COLUMNS);
@endphp

<x-ui.modal name="export" title="Exporter les produits">
    <div x-data="{ tab: 'standard', format: 'xlsx' }" class="space-y-4 text-sm">
        <div class="flex gap-1 rounded-full bg-surface-subdued p-1" role="tablist" aria-label="Type d'export">
            <button type="button" role="tab" :aria-selected="tab === 'standard'" @click="tab = 'standard'" class="{{ $tabClass }} flex-1" :class="tab === 'standard' ? 'bg-white text-ink shadow-card' : 'text-ink-subdued hover:text-ink'">Standard</button>
            <button type="button" role="tab" :aria-selected="tab === 'woocommerce'" @click="tab = 'woocommerce'" class="{{ $tabClass }} flex-1" :class="tab === 'woocommerce' ? 'bg-white text-ink shadow-card' : 'text-ink-subdued hover:text-ink'">WooCommerce</button>
        </div>

        <div x-show="tab === 'standard'" class="space-y-3">
            <p class="text-ink-subdued">Tous les produits avec leurs variantes, prix et stock. Le fichier peut être modifié puis réimporté.</p>
            <fieldset class="space-y-2">
                <legend class="mb-1 font-semibold">Format</legend>
                <label class="flex items-start gap-2"><input type="radio" value="xlsx" x-model="format" class="mt-0.5"> <span><span class="font-medium">Excel (.xlsx)</span> <span class="block text-ink-subdued">Recommandé : accents, prix et SKU s'affichent correctement dans Excel.</span></span></label>
                <label class="flex items-start gap-2"><input type="radio" value="csv" x-model="format" class="mt-0.5"> <span><span class="font-medium">CSV</span> <span class="block text-ink-subdued">Pour Google Sheets ou un autre logiciel.</span></span></label>
            </fieldset>
        </div>

        <div x-show="tab === 'woocommerce'" x-cloak class="space-y-2 text-ink-subdued">
            <p>Fichier CSV au format de WooCommerce, à importer dans WordPress (<span class="font-medium text-ink">Produits › Importer</span>).</p>
            <ul class="list-disc space-y-1 pl-5">
                <li>Produit sans option : produit « simple » ; avec options : produit « variable » et ses variations.</li>
                <li>Prix barré → prix normal, prix → prix promo. Catégories, tags, stock, poids et liens des images inclus.</li>
            </ul>
        </div>

        <div class="flex justify-end gap-2 border-t border-line pt-3">
            <x-ui.button x-on:click="$dispatch('close-modal', 'export')">Annuler</x-ui.button>
            <x-ui.button variant="primary" x-on:click="$wire.export(tab === 'woocommerce' ? 'csv' : format, tab)" loading="export">Exporter</x-ui.button>
        </div>
    </div>
</x-ui.modal>

<x-ui.modal name="import" title="Importer des produits">
    <div x-data="{ tab: 'standard' }" class="space-y-4 text-sm">
        <div class="flex gap-1 rounded-full bg-surface-subdued p-1" role="tablist" aria-label="Type d'import">
            <button type="button" role="tab" :aria-selected="tab === 'standard'" @click="tab = 'standard'" class="{{ $tabClass }} flex-1" :class="tab === 'standard' ? 'bg-white text-ink shadow-card' : 'text-ink-subdued hover:text-ink'">Standard</button>
            <button type="button" role="tab" :aria-selected="tab === 'woocommerce'" @click="tab = 'woocommerce'" class="{{ $tabClass }} flex-1" :class="tab === 'woocommerce' ? 'bg-white text-ink shadow-card' : 'text-ink-subdued hover:text-ink'">WooCommerce</button>
        </div>

        <div x-show="tab === 'standard'" class="space-y-2">
            <p class="text-ink-subdued">Colonnes : <code class="text-xs">{{ $columns }}</code>. Les lignes avec le même <code>handle</code> deviennent des variantes du même produit ; un produit existant (même <code>handle</code>) est mis à jour.</p>
            <ul class="list-disc space-y-1 pl-5 text-ink-subdued">
                <li><code>images</code> : liens d'images <strong>téléversées</strong> dans la boutique (copiées depuis le lien).</li>
                <li><code>images_external</code> : liens d'images <strong>externes</strong>, affichées depuis l'autre site sans téléversement (https).</li>
                <li>Plusieurs liens séparés par des virgules, sur la première ligne du produit ; 10 images par produit.</li>
                <li><code>seo_title</code> (70 caractères) et <code>seo_description</code> (320) : titre et description pour Google. Vide = inchangé, « - » = supprimé.</li>
            </ul>
            <a href="{{ route('admin.products.import-template') }}" class="inline-block text-ink-link hover:underline">Télécharger un modèle</a>
        </div>

        <div x-show="tab === 'woocommerce'" x-cloak class="space-y-2 text-ink-subdued">
            <p>Le fichier CSV exporté depuis WordPress (<span class="font-medium text-ink">Produits › Exporter</span>), en anglais ou en français.</p>
            <ul class="list-disc space-y-1 pl-5">
                <li>Produits simples et variables avec leurs variations, attributs (3 maximum), catégories, tags, marques, stock et poids.</li>
                <li>Prix promo → prix, prix normal → prix barré.</li>
                <li>Colonne <code>Images</code> : les images sont téléversées dans la boutique depuis leurs liens (10 par produit) ; le site WordPress doit être en ligne.</li>
                <li>Colonne <code>Images externes</code> (à ajouter) : liens gardés tels quels, sans téléversement.</li>
                <li>Un produit déjà importé (même SKU ou même nom) est mis à jour.</li>
            </ul>
        </div>

        <input type="file" wire:model="importFile" accept="{{ \App\Support\Spreadsheet\ImportFile::ACCEPT }}"
               class="block w-full text-sm file:mr-3 file:rounded-lg file:border-0 file:bg-surface-selected file:px-3 file:py-1.5 file:font-semibold">
        <p class="text-xs text-ink-subdued">Fichier CSV ou Excel (.xlsx), 10 Mo maximum. L'import continue en arrière-plan : vous pouvez quitter la page.</p>
        @error('importFile') <p class="text-critical-ink">{{ $message }}</p> @enderror

        <div class="flex justify-end gap-2 border-t border-line pt-3">
            <x-ui.button x-on:click="$dispatch('close-modal', 'import')">Annuler</x-ui.button>
            <x-ui.button variant="primary" x-on:click="$wire.import(tab)" loading="import,importFile">Importer</x-ui.button>
        </div>
    </div>
</x-ui.modal>
