<?php

namespace App\Livewire\Admin\Collections;

use App\Enums\CollectionSort;
use App\Livewire\Concerns\WithLayoutTemplate;
use App\Livewire\Concerns\WithSeoImage;
use App\Models\ActivityLog;
use App\Models\Collection;
use App\Models\Product;
use App\Support\CollectionRules;
use App\Support\Html;
use App\Support\ImageUploader;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Title('Collection')]
class Form extends Component
{
    use WithFileUploads, WithLayoutTemplate, WithSeoImage;

    #[Locked]
    public ?int $collectionId = null;

    public string $title = '';

    public string $description = '';

    public string $sortOrder = 'manual';

    public bool $isPublished = true;

    public string $slug = '';

    public string $seoTitle = '';

    public string $seoDescription = '';

    #[Locked]
    public ?string $imagePath = null;

    public $image = null;

    /** Ordered product ids. @var list<int> */
    #[Locked]
    public array $productIds = [];

    public string $productSearch = '';

    /** manual | automatic */
    public string $type = 'manual';

    public bool $matchAll = true;

    /** @var list<array{field:string, operator:string, value:string}> money values typed as decimals (« 199,90 ») */
    public array $conditions = [];

    public function mount(?Collection $collection = null): void
    {
        $this->authorize('products');

        if ($collection?->exists) {
            $this->collectionId = $collection->id;
            $this->title = $collection->title;
            $this->description = (string) $collection->description;
            $this->sortOrder = $collection->sort_order->value;
            $this->isPublished = $collection->is_published;
            $this->slug = $collection->slug;
            $this->seoTitle = (string) $collection->seo_title;
            $this->seoDescription = (string) $collection->seo_description;
            $this->seoImageMount($collection);
            $this->layoutTemplateMount($collection);
            $this->imagePath = $collection->image_path;
            $this->productIds = $collection->products()->pluck('products.id')->all();
            $this->type = $collection->type;
            $this->matchAll = $collection->rules_match_all;
            $this->conditions = collect($collection->rules ?? [])->map(fn ($r) => [
                'field' => $r['field'],
                'operator' => $r['operator'],
                'value' => CollectionRules::kind($r['field']) === 'money' ? Money::toDecimal((int) $r['value']) : (string) $r['value'],
            ])->all();
        }

        if ($this->conditions === []) {
            $this->conditions = [['field' => 'tag', 'operator' => 'equals', 'value' => '']];
        }
    }

    public function addCondition(): void
    {
        if (count($this->conditions) < CollectionRules::MAX_RULES) {
            $this->conditions[] = ['field' => 'tag', 'operator' => 'equals', 'value' => ''];
        }
    }

    public function removeCondition(int $index): void
    {
        unset($this->conditions[$index]);
        $this->conditions = array_values($this->conditions);
    }

    /** Keep the operator valid when the field changes. */
    public function updatedConditions(mixed $value, ?string $key = null): void
    {
        if ($key === null) {
            return;
        }
        [$index, $prop] = array_pad(explode('.', $key), 2, null);
        if ($prop === 'field' && isset($this->conditions[$index])) {
            $field = $this->conditions[$index]['field'];
            if (! array_key_exists($this->conditions[$index]['operator'], CollectionRules::operatorsFor($field))) {
                $this->conditions[$index]['operator'] = array_key_first(CollectionRules::operatorsFor($field));
            }
        }
    }

    /** Validated rules, money in cents. */
    private function builtRules(): array
    {
        return collect($this->conditions)->map(function ($c) {
            $kind = CollectionRules::kind($c['field']);
            $value = trim((string) $c['value']);

            return [
                'field' => $c['field'],
                'operator' => $c['operator'],
                'value' => match ($kind) {
                    'money' => Money::toCents($value),
                    'number' => (int) $value,
                    default => $value,
                },
            ];
        })->values()->all();
    }

    public function addProduct(int $productId): void
    {
        $this->authorize('products');

        if (! in_array($productId, $this->productIds, true) && count($this->productIds) < 1000 && Product::whereKey($productId)->exists()) {
            $this->productIds[] = $productId;
        }
        $this->productSearch = '';
    }

    public function removeProduct(int $productId): void
    {
        $this->productIds = array_values(array_diff($this->productIds, [$productId]));
    }

    public function sortProduct(int $productId, int $position): void
    {
        $index = array_search($productId, $this->productIds, true);
        if ($index === false) {
            return;
        }
        array_splice($this->productIds, $index, 1);
        array_splice($this->productIds, max(0, min($position, count($this->productIds))), 0, [$productId]);
    }

    public function save(): void
    {
        $this->authorize('products');

        $this->validate([
            'title' => ['required', 'string', 'max:190'],
            'description' => ['nullable', 'string', 'max:50000'],
            'sortOrder' => ['required', Rule::enum(CollectionSort::class)],
            'isPublished' => ['boolean'],
            'slug' => ['nullable', 'string', 'max:190', 'alpha_dash:ascii', Rule::unique('collections', 'slug')->ignore($this->collectionId)],
            'seoTitle' => ['nullable', 'string', 'max:70'],
            'seoDescription' => ['nullable', 'string', 'max:320'],
            ...$this->layoutTemplateRules(),
            ...$this->seoImageRules(),
            'image' => ['nullable', ...ImageUploader::rules(5120)],
            'type' => ['required', Rule::in(['manual', 'automatic'])],
            'matchAll' => ['boolean'],
        ]);

        if ($this->type === 'automatic') {
            $this->validate([
                'conditions' => ['required', 'array', 'min:1', 'max:'.CollectionRules::MAX_RULES],
                'conditions.*.field' => ['required', Rule::in(array_keys(CollectionRules::FIELDS))],
                'conditions.*.operator' => ['required', Rule::in(array_keys(CollectionRules::OPERATORS))],
                'conditions.*.value' => ['required', 'string', 'max:120'],
            ], [], ['conditions.*.value' => 'valeur']);

            foreach ($this->conditions as $i => $c) {
                if (! array_key_exists($c['operator'], CollectionRules::operatorsFor($c['field']))) {
                    $this->addError("conditions.$i.operator", 'Cette condition n\'est pas disponible pour ce champ.');
                }
                $kind = CollectionRules::kind($c['field']);
                if ($kind === 'money' && ! preg_match('/^\d{1,8}([.,]\d{1,2})?$/', trim($c['value']))) {
                    $this->addError("conditions.$i.value", 'Saisissez un montant valide.');
                }
                if ($kind === 'number' && ! preg_match('/^-?\d{1,7}$/', trim($c['value']))) {
                    $this->addError("conditions.$i.value", 'Saisissez un nombre entier.');
                }
            }
            if ($this->getErrorBag()->isNotEmpty()) {
                return;
            }
        }

        $isNew = $this->collectionId === null;

        $collection = DB::transaction(function () {
            $collection = $this->collectionId ? Collection::findOrFail($this->collectionId) : new Collection;

            if ($this->image) {
                if ($collection->image_path) {
                    Storage::disk('public')->delete($collection->image_path);
                }
                $this->imagePath = ImageUploader::store($this->image, 'collections', 1600)['path'];
                $this->image = null;
            }

            $collection->fill([
                'title' => trim($this->title),
                'slug' => $this->slug !== '' ? Str::slug($this->slug) : Collection::uniqueSlug($this->title, $collection->id),
                'description' => Html::clean($this->description),
                'sort_order' => $this->sortOrder,
                'is_published' => $this->isPublished,
                'seo_title' => $this->seoTitle ?: null,
                'seo_description' => $this->seoDescription ?: null,
                ...$this->layoutTemplateAttributes(),
                ...$this->seoImageAttributes($collection->seo_image_path),
                'image_path' => $this->imagePath,
                'type' => $this->type,
                'rules' => $this->type === 'automatic' ? $this->builtRules() : null,
                'rules_match_all' => $this->matchAll,
            ])->save();

            if ($collection->isAutomatic()) {
                CollectionRules::sync($collection);
            } else {
                $sync = [];
                foreach ($this->productIds as $position => $id) {
                    $sync[$id] = ['position' => $position + 1];
                }
                $collection->products()->sync($sync);
            }

            return $collection;
        });

        ActivityLog::record($isNew ? 'collection.created' : 'collection.updated', $collection, $collection->isAutomatic() ? ['rules' => $collection->rules] : null);
        $this->productIds = $collection->products()->pluck('products.id')->all();

        if ($isNew) {
            session()->flash('toast', 'Collection créée');
            $this->redirectRoute('admin.collections.edit', $collection, navigate: true);

            return;
        }

        $this->slug = $collection->slug;
        $this->dispatch('toast', message: 'Collection enregistrée');
    }

    public function removeImage(): void
    {
        $this->authorize('products');
        $this->image = null;
        $this->imagePath = null;
    }

    public function delete(): void
    {
        $this->authorize('products');
        $collection = Collection::findOrFail($this->collectionId);

        ActivityLog::record('collection.deleted', $collection, ['title' => $collection->title]);
        if ($collection->image_path) {
            Storage::disk('public')->delete($collection->image_path);
        }
        $collection->delete();

        session()->flash('toast', 'Collection supprimée');
        $this->redirectRoute('admin.collections.index', navigate: true);
    }

    protected function layoutKind(): string
    {
        return 'collection';
    }

    protected function authorizeSeoImage(): void
    {
        $this->authorize('products');
    }

    public function render(): View
    {
        $term = trim($this->productSearch);
        $products = Product::with('featuredImage')->whereIn('id', $this->productIds)->get()->keyBy('id');

        // Live preview of an automatic collection (only well-formed conditions).
        $preview = null;
        if ($this->type === 'automatic') {
            $valid = collect($this->conditions)->filter(fn ($c) => isset(CollectionRules::FIELDS[$c['field'] ?? ''])
                && array_key_exists($c['operator'] ?? '', CollectionRules::operatorsFor($c['field']))
                && trim((string) ($c['value'] ?? '')) !== ''
                && (CollectionRules::kind($c['field']) !== 'money' || preg_match('/^\d{1,8}([.,]\d{1,2})?$/', trim($c['value'])))
                && (CollectionRules::kind($c['field']) !== 'number' || preg_match('/^-?\d{1,7}$/', trim($c['value']))));
            $saved = $this->conditions;
            $this->conditions = $valid->values()->all();
            $rules = $this->builtRules();
            $this->conditions = $saved;

            $query = CollectionRules::apply(Product::query(), $rules, $this->matchAll);
            $preview = ['count' => (clone $query)->count(), 'products' => $query->with('featuredImage')->latest('products.id')->limit(50)->get()];
        }

        return view('livewire.admin.collections.form', [
            'preview' => $preview,
            'products' => collect($this->productIds)->map(fn ($id) => $products[$id] ?? null)->filter(),
            'results' => $term === '' ? collect() : Product::query()
                ->where('title', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], Str::limit($term, 100, '')).'%')
                ->whereNotIn('id', $this->productIds)
                ->limit(8)->get(['id', 'title']),
        ]);
    }
}
