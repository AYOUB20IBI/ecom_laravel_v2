<?php

namespace App\Livewire\Admin\Products;

use App\Enums\ProductStatus;
use App\Jobs\ExportProducts;
use App\Jobs\ExportWooProducts;
use App\Jobs\ImportProducts;
use App\Jobs\ImportWooProducts;
use App\Livewire\Concerns\WithPerPage;
use App\Models\ActivityLog;
use App\Models\Collection;
use App\Models\Product;
use App\Support\Spreadsheet\ImportFile;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

#[Title('Produits')]
class Index extends Component
{
    use WithFileUploads, WithPagination, WithPerPage;

    public const TABS = ['all' => 'Tous', 'active' => 'Actifs', 'draft' => 'Brouillons', 'archived' => 'Archivés'];

    public const STOCK_FILTERS = ['' => 'Tout le stock', 'in' => 'En stock', 'low' => 'Stock faible (≤ 5)', 'out' => 'En rupture'];

    public const SORTS = [
        'position' => 'Position', 'newest' => 'Plus récents', 'oldest' => 'Plus anciens', 'title' => 'Titre A–Z',
        'title_desc' => 'Titre Z–A', 'stock' => 'Stock croissant', 'stock_desc' => 'Stock décroissant',
    ];

    #[Url]
    public string $tab = 'all';

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $collection = '';

    #[Url]
    public string $type = '';

    #[Url]
    public string $vendor = '';

    #[Url]
    public string $stock = '';

    #[Url]
    public string $sort = 'position';

    /** @var list<string> */
    public array $selected = [];

    public string $bulkTags = '';

    public string $bulkCollection = '';

    public $importFile = null;

    public function mount(): void
    {
        $this->authorize('products');
    }

    public function updating(string $name): void
    {
        if (in_array($name, ['tab', 'search', 'collection', 'type', 'vendor', 'stock', 'sort'], true)) {
            $this->resetPage();
            $this->selected = [];
        }
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'collection', 'type', 'vendor', 'stock');
    }

    private function query(): Builder
    {
        $validSort = array_key_exists($this->sort, self::SORTS) ? $this->sort : 'position';

        return Product::query()
            ->with(['featuredImage'])
            ->withSum('variants as total_stock', 'stock')
            ->withCount('variants')
            ->when($this->tab !== 'all' && array_key_exists($this->tab, self::TABS), fn ($q) => $q->where('status', $this->tab))
            ->when(trim($this->search) !== '', function ($q) {
                $term = '%'.str_replace(['%', '_'], ['\%', '\_'], Str::limit(trim($this->search), 100, '')).'%';
                $q->where(fn ($q) => $q->where('title', 'like', $term)
                    ->orWhereHas('variants', fn ($v) => $v->where('sku', 'like', $term)->orWhere('barcode', 'like', $term)));
            })
            ->when($this->collection !== '', fn ($q) => $q->whereHas('collections', fn ($c) => $c->whereKey((int) $this->collection)))
            ->when($this->type !== '', fn ($q) => $q->where('product_type', $this->type))
            ->when($this->vendor !== '', fn ($q) => $q->where('vendor', $this->vendor))
            ->when($this->stock === 'in', fn ($q) => $q->whereHas('variants', fn ($v) => $v->where('stock', '>', 0)))
            ->when($this->stock === 'low', fn ($q) => $q->whereHas('variants', fn ($v) => $v->where('track_inventory', true)->whereBetween('stock', [1, 5])))
            ->when($this->stock === 'out', fn ($q) => $q->whereDoesntHave('variants', fn ($v) => $v->where(fn ($w) => $w->where('stock', '>', 0)->orWhere('track_inventory', false))))
            ->when($validSort === 'position', fn ($q) => $q->byPosition())
            ->when($validSort === 'newest', fn ($q) => $q->latest('id'))
            ->when($validSort === 'oldest', fn ($q) => $q->oldest('id'))
            ->when($validSort === 'title', fn ($q) => $q->orderBy('title'))
            ->when($validSort === 'title_desc', fn ($q) => $q->orderByDesc('title'))
            ->when($validSort === 'stock', fn ($q) => $q->orderBy('total_stock'))
            ->when($validSort === 'stock_desc', fn ($q) => $q->orderByDesc('total_stock'));
    }

    /** Position typed straight in the list (empty = not ranked). */
    public function setPosition(int $productId, string $value): void
    {
        $this->authorize('products');
        $value = trim($value);
        $validator = validator(['position' => $value], ['position' => ['nullable', 'integer', 'min:1', 'max:999999']]);
        if ($validator->fails()) {
            $this->dispatch('toast', message: 'Position invalide : un nombre entre 1 et 999999.', tone: 'critical');

            return;
        }

        $product = Product::query()->findOrFail($productId);
        $from = $product->position;
        $product->update(['position' => $value === '' ? null : (int) $value]);
        if ($product->wasChanged('position')) {
            ActivityLog::record('product.position_changed', $product, ['position' => [$from, $product->position]]);
            $this->dispatch('toast', message: 'Position enregistrée');
        }
    }

    public function togglePage(bool $checked): void
    {
        $ids = $this->query()->paginate($this->perPage())->pluck('id')->map(fn ($id) => (string) $id)->all();

        $this->selected = $checked
            ? array_values(array_unique([...$this->selected, ...$ids]))
            : array_values(array_diff($this->selected, $ids));
    }

    /** @return list<int> */
    private function selectedIds(): array
    {
        $this->validate(['selected' => ['array', 'max:100'], 'selected.*' => ['integer']]);

        return array_map('intval', $this->selected);
    }

    public function setStatus(string $status): void
    {
        $this->authorize('products');
        $status = ProductStatus::from($status);
        $ids = $this->selectedIds();

        Product::whereIn('id', $ids)->update([
            'status' => $status,
            'published_at' => $status === ProductStatus::Active ? now() : null,
        ]);
        ActivityLog::record('product.bulk_status', null, ['ids' => $ids, 'status' => $status->value]);

        $this->selected = [];
        $this->dispatch('toast', message: count($ids).' produit(s) mis à jour');
    }

    /** Opens the spreadsheet editor with the selected products. */
    public function bulkEdit(): void
    {
        $this->authorize('products');
        $ids = $this->selectedIds();

        $this->redirectRoute('admin.products.bulk-edit', ['ids' => implode(',', $ids)], navigate: true);
    }

    public function deleteSelected(): void
    {
        $this->authorize('products');
        $ids = $this->selectedIds();

        Product::whereIn('id', $ids)->delete();
        ActivityLog::record('product.bulk_deleted', null, ['ids' => $ids]);

        $this->selected = [];
        $this->dispatch('close-modal', name: 'bulk-delete');
        $this->dispatch('toast', message: count($ids).' produit(s) supprimé(s)');
    }

    public function addTags(): void
    {
        $this->authorize('products');
        $ids = $this->selectedIds();
        $this->validate(['bulkTags' => ['required', 'string', 'max:255']]);
        $tags = collect(explode(',', $this->bulkTags))->map(fn ($t) => Str::limit(trim($t), 40, ''))->filter()->values();

        Product::whereIn('id', $ids)->get(['id', 'tags'])->each(function (Product $product) use ($tags) {
            $product->update(['tags' => collect($product->tags ?? [])->merge($tags)->unique()->values()->take(50)->all()]);
        });

        $this->reset('bulkTags', 'selected');
        $this->dispatch('close-modal', name: 'bulk-tags');
        $this->dispatch('toast', message: 'Tags ajoutés');
    }

    public function addToCollection(): void
    {
        $this->authorize('products');
        $ids = $this->selectedIds();
        $this->validate(['bulkCollection' => ['required', 'integer', Rule::exists('collections', 'id')]]);

        $collection = Collection::findOrFail((int) $this->bulkCollection);
        $position = (int) $collection->products()->max('collection_product.position');
        $attach = [];
        foreach ($ids as $id) {
            $attach[$id] = ['position' => ++$position];
        }
        $collection->products()->syncWithoutDetaching($attach);

        $this->reset('bulkCollection', 'selected');
        $this->dispatch('close-modal', name: 'bulk-collection');
        $this->dispatch('toast', message: 'Ajouté à « '.$collection->title.' »');
    }

    /** $source: standard (our columns) or woocommerce (CSV of a WordPress shop). */
    public function import(string $source = 'standard'): void
    {
        $this->authorize('products');
        $this->validate(['importFile' => ImportFile::rules()]);

        $path = ImportFile::store($this->importFile);
        $source === 'woocommerce' ? ImportWooProducts::start(auth()->id(), $path) : ImportProducts::start(auth()->id(), $path);
        ActivityLog::record('product.import_started', null, ['file' => $path, 'source' => $source === 'woocommerce' ? 'woocommerce' : 'standard']);

        $this->reset('importFile');
        $this->dispatch('close-modal', name: 'import');
        $this->dispatch('background-task-started');
        $this->dispatch('toast', message: 'Import lancé : suivez la progression en haut de la page');
    }

    public function export(string $format = 'xlsx', string $source = 'standard'): void
    {
        $this->authorize('products');

        $source === 'woocommerce'
            ? ExportWooProducts::start(auth()->id(), [], 'csv')
            : ExportProducts::start(auth()->id(), [], $format);
        $this->dispatch('close-modal', name: 'export');

        $this->dispatch('background-task-started');
        $this->dispatch('toast', message: 'Export lancé : suivez la progression en haut de la page');
    }

    /** Refresh the list when an import finishes (event sent by the progress panel). */
    #[On('background-task-finished')]
    public function refreshAfterTask(): void {}

    public function render(): View
    {
        $products = $this->query()->paginate($this->perPage());

        return view('livewire.admin.products.index', [
            'products' => $products,
            'collections' => Collection::orderBy('title')->pluck('title', 'id')->all(),
            'types' => Product::whereNotNull('product_type')->distinct()->orderBy('product_type')->pluck('product_type', 'product_type')->all(),
            'vendors' => Product::whereNotNull('vendor')->distinct()->orderBy('vendor')->pluck('vendor', 'vendor')->all(),
            'pageIds' => $products->pluck('id')->map(fn ($id) => (string) $id)->all(),
            'hasAny' => Product::exists(),
        ]);
    }
}
