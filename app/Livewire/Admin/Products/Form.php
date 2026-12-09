<?php

namespace App\Livewire\Admin\Products;

use App\Actions\AdjustStock;
use App\Enums\ProductStatus;
use App\Livewire\Concerns\WithLayoutTemplate;
use App\Livewire\Concerns\WithSeoImage;
use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\Collection;
use App\Models\Metafield;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Support\Html;
use App\Support\ImageUploader;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

#[Title('Produit')]
class Form extends Component
{
    use WithFileUploads, WithLayoutTemplate, WithSeoImage;

    public const MAX_OPTIONS = 3;

    public const MAX_VARIANTS = 100;

    #[Locked]
    public ?int $productId = null;

    public string $title = '';

    public string $description = '';

    public string $status = 'draft';

    public string $vendor = '';

    public string $position = '';

    public string $productType = '';

    /** @var list<string> */
    public array $tags = [];

    /** @var list<string> */
    public array $collectionIds = [];

    /** Optional WordPress-style categories. */
    public array $categoryIds = [];

    public string $newCategory = '';

    public string $newCategoryParent = '';

    public string $slug = '';

    public string $seoTitle = '';

    public string $seoDescription = '';

    /** @var list<array{name: string, values: list<string>}> */
    public array $options = [];

    /** @var list<array<string, mixed>> */
    public array $variants = [];

    /** Media, managed only through actions. @var list<array{key: string, id: int|null, path: string, alt: string}> */
    #[Locked]
    public array $images = [];

    /** @var list<int> */
    #[Locked]
    public array $removedImageIds = [];

    /** @var array<int, TemporaryUploadedFile> */
    public array $uploads = [];

    /** « Ajouter depuis un lien »: image hosted elsewhere, shown from its URL (not downloaded). */
    public string $imageUrl = '';

    /** @var list<string> */
    public array $selectedVariants = [];

    public string $bulkPrice = '';

    public string $bulkSalePrice = '';

    /** Index of the variant open in the variant editor (Shopify-style). */
    public ?int $editingVariant = null;

    public string $bulkStock = '';

    public function mount(?Product $product = null): void
    {
        $this->authorize('products');

        if (! $product?->exists) {
            $this->variants = [$this->blankVariant()];

            return;
        }

        $product->load(['options', 'images', 'variants', 'collections:id', 'categories:id']);

        $this->productId = $product->id;
        $this->title = $product->title;
        $this->description = (string) $product->description;
        $this->status = $product->status->value;
        $this->vendor = (string) $product->vendor;
        $this->position = (string) $product->position;
        $this->productType = (string) $product->product_type;
        $this->tags = array_values(array_map('strval', $product->tags ?? []));
        $this->collectionIds = $product->collections->pluck('id')->map(fn ($id) => (string) $id)->all();
        $this->categoryIds = $product->categories->pluck('id')->map(fn ($id) => (string) $id)->all();
        $this->slug = $product->slug;
        $this->seoTitle = (string) $product->seo_title;
        $this->seoDescription = (string) $product->seo_description;
        $this->seoImageMount($product);
        $this->layoutTemplateMount($product);
        $this->options = $product->options->map(fn ($o) => ['name' => $o->name, 'values' => array_values($o->values)])->all();

        $imageKeys = [];
        $this->images = $product->images->map(function (ProductImage $image) use (&$imageKeys) {
            $key = (string) Str::uuid();
            $imageKeys[$image->id] = $key;

            return ['key' => $key, 'id' => $image->id, 'path' => $image->path, 'url' => $image->external_url, 'alt' => (string) $image->alt];
        })->all();

        $this->variants = $product->variants->map(fn (ProductVariant $v) => [
            'id' => $v->id,
            'option1' => $v->option1, 'option2' => $v->option2, 'option3' => $v->option3,
            ...self::priceFields($v->price, $v->compare_at_price),
            'cost' => $v->cost === null ? '' : Money::toDecimal($v->cost),
            'sku' => (string) $v->sku,
            'barcode' => (string) $v->barcode,
            'stock' => (string) $v->stock,
            'track_inventory' => $v->track_inventory,
            'continue_selling' => $v->continue_selling,
            'weight_grams' => $v->weight_grams === null ? '' : (string) $v->weight_grams,
            'image_key' => $v->image_id ? ($imageKeys[$v->image_id] ?? '') : '',
        ])->all() ?: [$this->blankVariant()];
    }

    private function blankVariant(array $values = []): array
    {
        $template = $this->variants[0] ?? [];

        return [
            'id' => null,
            'option1' => $values[0] ?? null, 'option2' => $values[1] ?? null, 'option3' => $values[2] ?? null,
            'regular_price' => $template['regular_price'] ?? '0.00',
            'sale_price' => $template['sale_price'] ?? '',
            'cost' => $template['cost'] ?? '',
            'sku' => '',
            'barcode' => '',
            'stock' => '0',
            'track_inventory' => $template['track_inventory'] ?? true,
            'continue_selling' => $template['continue_selling'] ?? false,
            'weight_grams' => $template['weight_grams'] ?? '',
            'image_key' => '',
        ];
    }

    /**
     * WooCommerce-style fields: "prix normal" + optional "prix promo".
     * Stored as price (what the client pays) + compare_at_price (struck-through).
     */
    private static function priceFields(int $price, ?int $compare): array
    {
        return $compare !== null && $compare > $price
            ? ['regular_price' => Money::toDecimal($compare), 'sale_price' => Money::toDecimal($price)]
            : ['regular_price' => Money::toDecimal($price), 'sale_price' => ''];
    }

    /* ------------------------------------------------------- Variant editor */

    public function editVariant(int $index): void
    {
        if (! isset($this->variants[$index])) {
            return;
        }

        $this->editingVariant = $index;
        $this->dispatch('open-modal', name: 'edit-variant');
    }

    public function setVariantImage(int $index, string $key): void
    {
        if (! isset($this->variants[$index])) {
            return;
        }

        $exists = $key === '' || collect($this->images)->contains('key', $key);
        $this->variants[$index]['image_key'] = $exists ? $key : '';
    }

    /* ---------------------------------------------------------------- Options */

    public function addOption(): void
    {
        if (count($this->options) < self::MAX_OPTIONS) {
            $names = ['Taille', 'Couleur', 'Matière'];
            $this->options[] = ['name' => $names[count($this->options)] ?? 'Option', 'values' => []];
        }
    }

    public function removeOption(int $index): void
    {
        unset($this->options[$index]);
        $this->options = array_values($this->options);
        $this->syncVariants();
    }

    public function addOptionValue(int $index, string $value): void
    {
        $value = Str::limit(trim($value), 60, '');

        if ($value === '' || ! isset($this->options[$index])) {
            return;
        }

        foreach (preg_split('/\s*,\s*/', $value) as $part) {
            if ($part !== '' && ! in_array($part, $this->options[$index]['values'], true) && count($this->options[$index]['values']) < 30) {
                $this->options[$index]['values'][] = $part;
            }
        }

        $this->syncVariants();
    }

    public function removeOptionValue(int $index, int $valueIndex): void
    {
        unset($this->options[$index]['values'][$valueIndex]);
        $this->options[$index]['values'] = array_values($this->options[$index]['values'] ?? []);
        $this->syncVariants();
    }

    /** Rebuild the variant rows from the option values, keeping data of existing combinations. */
    private function syncVariants(): void
    {
        $options = array_values(array_filter($this->options, fn ($o) => count($o['values']) > 0));

        if ($options === []) {
            $first = $this->variants[0] ?? $this->blankVariant();
            $this->variants = [array_merge($first, ['option1' => null, 'option2' => null, 'option3' => null])];
            $this->selectedVariants = [];

            return;
        }

        $combinations = [[]];
        foreach ($options as $option) {
            $next = [];
            foreach ($combinations as $combination) {
                foreach ($option['values'] as $value) {
                    $next[] = [...$combination, $value];
                }
            }
            $combinations = $next;
        }

        $existing = [];
        foreach ($this->variants as $row) {
            $existing[implode('|', array_filter([$row['option1'], $row['option2'], $row['option3']], fn ($v) => $v !== null))] = $row;
        }

        $this->variants = collect($combinations)->take(self::MAX_VARIANTS)->map(function (array $values) use ($existing) {
            $row = $existing[implode('|', $values)] ?? $this->blankVariant($values);

            return array_merge($row, ['option1' => $values[0] ?? null, 'option2' => $values[1] ?? null, 'option3' => $values[2] ?? null]);
        })->all();
        $this->selectedVariants = [];
    }

    public function applyBulk(): void
    {
        $this->validate([
            'bulkPrice' => Money::rule(nullable: true),
            'bulkSalePrice' => Money::rule(nullable: true),
            'bulkStock' => ['nullable', 'integer', 'min:-99999', 'max:999999'],
        ]);

        foreach ($this->selectedVariants as $index) {
            if (! isset($this->variants[(int) $index])) {
                continue;
            }
            if ($this->bulkPrice !== '') {
                $this->variants[(int) $index]['regular_price'] = $this->bulkPrice;
            }
            if ($this->bulkSalePrice !== '') {
                $this->variants[(int) $index]['sale_price'] = $this->bulkSalePrice;
            }
            if ($this->bulkStock !== '') {
                $this->variants[(int) $index]['stock'] = $this->bulkStock;
            }
        }

        $this->reset('bulkPrice', 'bulkSalePrice', 'bulkStock');
        $this->dispatch('close-modal', name: 'bulk-variants');
    }

    /* ----------------------------------------------------------------- Media */

    public function updatedUploads(): void
    {
        $this->authorize('products');
        $this->validate([
            'uploads' => ['array', 'max:10'],
            'uploads.*' => ImageUploader::rules(10240),
        ]);

        foreach ($this->uploads as $file) {
            if (count($this->images) >= 50) {
                break;
            }
            $stored = ImageUploader::store($file, 'products');
            $this->images[] = ['key' => (string) Str::uuid(), 'id' => null, 'path' => $stored['path'], 'url' => null, 'alt' => ''];
        }

        $this->uploads = [];
    }

    public function addImageUrl(): void
    {
        $this->authorize('products');
        $this->validate(['imageUrl' => ['required', 'string', 'max:'.ProductImage::MAX_URL]], [], ['imageUrl' => 'lien']);

        $url = ProductImage::externalUrl($this->imageUrl);
        if (! $url) {
            $this->addError('imageUrl', 'Lien invalide : utilisez l\'adresse https:// d\'une image en ligne.');

            return;
        }
        if (count($this->images) >= 50) {
            $this->addError('imageUrl', '50 images maximum.');

            return;
        }

        $this->images[] = ['key' => (string) Str::uuid(), 'id' => null, 'path' => null, 'url' => $url, 'alt' => ''];
        $this->reset('imageUrl');
        $this->dispatch('close-modal', name: 'image-url');
    }

    public function removeImage(string $key): void
    {
        foreach ($this->images as $i => $image) {
            if ($image['key'] === $key) {
                if ($image['id']) {
                    $this->removedImageIds[] = $image['id'];
                } elseif (! empty($image['path'])) {
                    Storage::disk('public')->delete($image['path']);
                }
                unset($this->images[$i]);
            }
        }
        $this->images = array_values($this->images);

        foreach ($this->variants as $i => $row) {
            if (($row['image_key'] ?? '') === $key) {
                $this->variants[$i]['image_key'] = '';
            }
        }
    }

    public function sortImage(string $key, int $position): void
    {
        $index = collect($this->images)->search(fn ($image) => $image['key'] === $key);

        if ($index === false) {
            return;
        }

        $item = $this->images[$index];
        array_splice($this->images, $index, 1);
        array_splice($this->images, max(0, min($position, count($this->images))), 0, [$item]);
    }

    public function setImageAlt(string $key, string $alt): void
    {
        foreach ($this->images as $i => $image) {
            if ($image['key'] === $key) {
                $this->images[$i]['alt'] = Str::limit(trim($alt), 255, '');
            }
        }
    }

    /* ------------------------------------------------------------------ Save */

    protected function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:190'],
            'description' => ['nullable', 'string', 'max:100000'],
            'status' => ['required', Rule::enum(ProductStatus::class)],
            'vendor' => ['nullable', 'string', 'max:120'],
            'position' => ['nullable', 'integer', 'min:1', 'max:999999'],
            'productType' => ['nullable', 'string', 'max:120'],
            'tags' => ['array', 'max:50'],
            'tags.*' => ['string', 'max:40'],
            'categoryIds' => ['array', 'max:100'],
            'categoryIds.*' => ['integer', 'exists:categories,id'],
            'collectionIds' => ['array', 'max:100'],
            'collectionIds.*' => ['integer', 'exists:collections,id'],
            'slug' => ['nullable', 'string', 'max:190', 'alpha_dash:ascii', Rule::unique('products', 'slug')->ignore($this->productId)],
            'seoTitle' => ['nullable', 'string', 'max:70'],
            'seoDescription' => ['nullable', 'string', 'max:320'],
            ...$this->layoutTemplateRules(),
            ...$this->seoImageRules(),
            'options' => ['array', 'max:'.self::MAX_OPTIONS],
            'options.*.name' => ['required', 'string', 'max:60', 'distinct'],
            'options.*.values' => ['array', 'min:1', 'max:30'],
            'options.*.values.*' => ['string', 'max:60'],
            'variants' => ['required', 'array', 'min:1', 'max:'.self::MAX_VARIANTS],
            'variants.*.regular_price' => Money::rule(),
            'variants.*.sale_price' => Money::rule(nullable: true),
            'variants.*.cost' => Money::rule(nullable: true),
            'variants.*.sku' => ['nullable', 'string', 'max:80', 'distinct'],
            'variants.*.barcode' => ['nullable', 'string', 'regex:/^(\d{8}|\d{12,14})$/'],
            'variants.*.stock' => ['required', 'integer', 'min:-99999', 'max:999999'],
            'variants.*.track_inventory' => ['boolean'],
            'variants.*.continue_selling' => ['boolean'],
            'variants.*.weight_grams' => ['nullable', 'integer', 'min:0', 'max:1000000'],
        ];
    }

    protected function messages(): array
    {
        return [
            'options.*.values.min' => 'Ajoutez au moins une valeur.',
            'options.*.name.distinct' => 'Chaque option doit avoir un nom différent.',
            'variants.*.sku.distinct' => 'Chaque SKU doit être unique.',
            'variants.*.regular_price.regex' => 'Prix invalide.',
            'variants.*.regular_price.required' => 'Le prix normal est obligatoire.',
            'variants.*.sale_price.regex' => 'Prix promo invalide.',
            'variants.*.barcode.regex' => 'EAN invalide : 8, 12, 13 ou 14 chiffres.',
        ];
    }

    public function save(AdjustStock $adjustStock): void
    {
        $this->authorize('products');
        $this->validate();
        $this->validateVariantRules();
        $this->validateSkus();

        $isNew = $this->productId === null;

        $product = DB::transaction(function () use ($adjustStock) {
            $product = $this->productId ? Product::findOrFail($this->productId) : new Product;
            $status = ProductStatus::from($this->status);

            $product->fill([
                'title' => trim($this->title),
                'slug' => $this->slug !== '' ? Str::slug($this->slug) : Product::uniqueSlug($this->title, $product->id),
                'description' => Html::clean($this->description),
                'status' => $status,
                'vendor' => $this->vendor !== '' ? trim($this->vendor) : null,
                'position' => trim($this->position) !== '' ? (int) $this->position : null,
                'product_type' => $this->productType !== '' ? trim($this->productType) : null,
                'tags' => collect($this->tags)->map(fn ($t) => Str::limit(trim((string) $t), 40, ''))->filter()->unique()->values()->take(50)->all(),
                'seo_title' => $this->seoTitle ?: null,
                'seo_description' => $this->seoDescription ?: null,
                ...$this->layoutTemplateAttributes(),
                ...$this->seoImageAttributes($product->seo_image_path),
                'published_at' => $status === ProductStatus::Active ? ($product->published_at ?? now()) : null,
            ]);
            $product->save();

            // Options
            $product->options()->delete();
            foreach (array_values($this->options) as $i => $option) {
                $product->options()->create(['name' => trim($option['name']), 'values' => array_values($option['values']), 'position' => $i + 1]);
            }

            // Images
            if ($this->removedImageIds) {
                $removed = $product->images()->whereIn('id', $this->removedImageIds)->get();
                $removed->each(fn (ProductImage $image) => $image->path && Storage::disk('public')->delete($image->path));
                $product->images()->whereIn('id', $removed->modelKeys())->delete();
            }

            $imageIds = [];
            foreach (array_values($this->images) as $position => $image) {
                $model = $image['id']
                    ? $product->images()->findOrFail($image['id'])
                    : new ProductImage(['product_id' => $product->id, ...($image['url'] ?? null
                        ? ['external_url' => ProductImage::externalUrl($image['url']) ?? abort(422)]
                        : ['path' => $image['path']])]);
                $model->fill(['alt' => $image['alt'] ?: null, 'position' => $position])->save();
                $imageIds[$image['key']] = $model->id;
            }

            // Variants
            $kept = [];
            foreach (array_values($this->variants) as $position => $row) {
                $variant = $row['id'] ? $product->variants()->find($row['id']) : null;
                $variant ??= new ProductVariant(['product_id' => $product->id]);

                $before = $variant->exists ? ['price' => $variant->price, 'compare_at_price' => $variant->compare_at_price] : null;

                $variant->fill([
                    'option1' => $row['option1'], 'option2' => $row['option2'], 'option3' => $row['option3'],
                    'sku' => ($row['sku'] ?? '') !== '' ? trim($row['sku']) : null,
                    'barcode' => ($row['barcode'] ?? '') !== '' ? trim($row['barcode']) : null,
                    ...$this->priceColumns($row),
                    'cost' => ($row['cost'] ?? '') !== '' ? Money::toCents($row['cost']) : null,
                    'track_inventory' => (bool) $row['track_inventory'],
                    'continue_selling' => (bool) $row['continue_selling'],
                    'weight_grams' => ($row['weight_grams'] ?? '') !== '' ? (int) $row['weight_grams'] : null,
                    'image_id' => $imageIds[$row['image_key'] ?? ''] ?? null,
                    'position' => $position + 1,
                ]);
                $variant->save();
                $kept[] = $variant->id;

                if ($before && ($before['price'] !== $variant->price || $before['compare_at_price'] !== $variant->compare_at_price)) {
                    ActivityLog::record('variant.price_changed', $variant, [
                        'before' => $before,
                        'after' => ['price' => $variant->price, 'compare_at_price' => $variant->compare_at_price],
                    ]);
                }

                $quantity = (int) $row['stock'];
                if ($quantity !== $variant->stock) {
                    $adjustStock->set($variant, $quantity);
                }
            }
            $removedVariantIds = $product->variants()->whereNotIn('id', $kept)->pluck('id');
            if ($removedVariantIds->isNotEmpty()) {
                Metafield::where('owner_type', 'variant')->whereIn('owner_id', $removedVariantIds)->delete();
                $product->variants()->whereIn('id', $removedVariantIds)->delete();
            }

            // Collections (keep existing positions, append new ones)
            $current = $product->collections()->pluck('collections.id')->all();
            $product->categories()->sync(array_map('intval', $this->categoryIds));

            $wanted = array_map('intval', $this->collectionIds);
            $product->collections()->detach(array_diff($current, $wanted));
            foreach (array_diff($wanted, $current) as $collectionId) {
                $max = (int) DB::table('collection_product')->where('collection_id', $collectionId)->max('position');
                $product->collections()->attach($collectionId, ['position' => $max + 1]);
            }

            return $product;
        }, 3);

        ActivityLog::record($isNew ? 'product.created' : 'product.updated', $product);

        if ($isNew) {
            session()->flash('toast', 'Produit créé');
            $this->redirectRoute('admin.products.edit', $product, navigate: true);

            return;
        }

        $this->reset('removedImageIds', 'selectedVariants', 'editingVariant');
        $this->mount($product->fresh());
        $this->dispatch('toast', message: 'Produit enregistré');
    }

    /** price = sale ?? regular; compare_at_price = regular only while on sale. */
    private function priceColumns(array $row): array
    {
        $regular = Money::toCents($row['regular_price']);
        $sale = ($row['sale_price'] ?? '') !== '' ? Money::toCents($row['sale_price']) : null;

        return $sale === null
            ? ['price' => $regular, 'compare_at_price' => null]
            : ['price' => $sale, 'compare_at_price' => $regular];
    }

    /** Sale price below regular price, EAN check digit. */
    private function validateVariantRules(): void
    {
        $errors = [];
        foreach ($this->variants as $i => $row) {
            if (($row['sale_price'] ?? '') !== '' && Money::toCents($row['sale_price']) >= Money::toCents($row['regular_price'])) {
                $errors["variants.{$i}.sale_price"] = 'Le prix promo doit être inférieur au prix normal.';
            }
            if (($row['barcode'] ?? '') !== '' && ! self::validGtin(trim($row['barcode']))) {
                $errors["variants.{$i}.barcode"] = 'EAN invalide : chiffre de contrôle incorrect.';
            }
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }

    /** GTIN-8 / UPC-A / EAN-13 / GTIN-14 check digit (mod 10). */
    public static function validGtin(string $code): bool
    {
        if (! preg_match('/^(\d{8}|\d{12,14})$/', $code)) {
            return false;
        }

        $digits = array_map('intval', str_split($code));
        $check = array_pop($digits);
        $sum = 0;
        foreach (array_reverse($digits) as $i => $digit) {
            $sum += $digit * ($i % 2 === 0 ? 3 : 1);
        }

        return (10 - $sum % 10) % 10 === $check;
    }

    private function validateSkus(): void
    {
        $skus = collect($this->variants)->pluck('sku')->filter()->map(fn ($s) => trim($s));
        $ids = collect($this->variants)->pluck('id')->filter();

        $taken = ProductVariant::whereIn('sku', $skus)->whereNotIn('id', $ids)->pluck('sku');

        if ($taken->isNotEmpty()) {
            $index = collect($this->variants)->search(fn ($v) => trim((string) $v['sku']) === $taken->first());
            throw ValidationException::withMessages(["variants.{$index}.sku" => 'Ce SKU est déjà utilisé.']);
        }
    }

    public function delete(): void
    {
        $this->authorize('products');
        $product = Product::findOrFail($this->productId);

        ActivityLog::record('product.deleted', $product, ['title' => $product->title]);
        $product->delete();

        session()->flash('toast', 'Produit supprimé');
        $this->redirectRoute('admin.products.index', navigate: true);
    }

    /** "+ Ajouter une nouvelle catégorie" (inline, b7al WordPress). */
    public function addCategory(): void
    {
        $this->authorize('products');

        $data = $this->validate([
            'newCategory' => ['required', 'string', 'max:120'],
            'newCategoryParent' => ['nullable', 'integer', 'exists:categories,id'],
        ], [], ['newCategory' => 'nom de la catégorie', 'newCategoryParent' => 'catégorie parente']);

        $name = trim($data['newCategory']);
        $parentId = $data['newCategoryParent'] !== null && $data['newCategoryParent'] !== '' ? (int) $data['newCategoryParent'] : null;

        $category = Category::query()->where('parent_id', $parentId)->where('name', $name)->first()
            ?? Category::create([
                'name' => $name,
                'slug' => Category::uniqueSlug($name),
                'parent_id' => $parentId,
                'position' => (int) Category::where('parent_id', $parentId)->max('position') + 1,
            ]);

        if ($category->wasRecentlyCreated) {
            ActivityLog::record('category.created', $category);
        }

        if (! in_array((string) $category->id, $this->categoryIds, true)) {
            $this->categoryIds[] = (string) $category->id;
        }

        $this->reset('newCategory', 'newCategoryParent');
        $this->resetValidation(['newCategory', 'newCategoryParent']);
    }

    protected function layoutKind(): string
    {
        return 'product';
    }

    protected function authorizeSeoImage(): void
    {
        $this->authorize('products');
    }

    public function render(): View
    {
        $tags = Product::query()->toBase()->whereNotNull('tags')->limit(2000)->pluck('tags')
            ->flatMap(fn ($json) => (array) json_decode((string) $json, true))
            ->merge($this->tags)->map(fn ($t) => (string) $t)->filter()->unique()->sort(SORT_NATURAL | SORT_FLAG_CASE)->take(500);

        return view('livewire.admin.products.form', [
            'allCollections' => Collection::orderBy('title')->pluck('title', 'id')->all(),
            'allCategories' => Category::tree(),
            'productTypes' => Product::query()->whereNotNull('product_type')->distinct()->orderBy('product_type')->limit(500)->pluck('product_type', 'product_type')->all(),
            'vendors' => Product::query()->whereNotNull('vendor')->distinct()->orderBy('vendor')->limit(500)->pluck('vendor', 'vendor')->all(),
            'allTags' => $tags->combine($tags)->all(),
            'currency' => Setting::get('store.currency', 'MAD'),
        ]);
    }
}
