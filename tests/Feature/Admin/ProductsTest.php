<?php

use App\Actions\AdjustStock;
use App\Livewire\Admin\Collections\Form as CollectionForm;
use App\Livewire\Admin\Inventory\Index as InventoryIndex;
use App\Livewire\Admin\Products\Form;
use App\Livewire\Admin\Products\Index;
use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\Collection;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\Money;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

test('product screens need the products permission', function () {
    $user = staff(['orders']);

    $this->actingAs($user)->get(route('admin.products.index'))->assertForbidden();
    $this->actingAs($user)->get(route('admin.collections.index'))->assertForbidden();
    $this->actingAs($user)->get(route('admin.inventory.index'))->assertForbidden();
    Livewire::actingAs($user)->test(Form::class)->assertForbidden();
});

test('products pages render', function () {
    $user = staff(['products']);
    $product = Product::factory()->withVariant()->create();

    $this->actingAs($user)->get(route('admin.products.index'))->assertOk()->assertSee($product->title);
    $this->actingAs($user)->get(route('admin.products.edit', $product))->assertOk();
    $this->actingAs($user)->get(route('admin.products.create'))->assertOk();
    $this->actingAs($user)->get(route('admin.inventory.index'))->assertOk();
});

test('money helper never uses floats', function () {
    expect(Money::toCents('12,5'))->toBe(1250)
        ->and(Money::toCents('0.1'))->toBe(10)
        ->and(Money::toCents('1 199.99'))->toBe(119999)
        ->and(Money::toDecimal(1250))->toBe('12.50')
        ->and(Money::percent(10000, 2000))->toBe(2000);
});

test('a simple product is created with price, stock and sanitized description', function () {
    Livewire::actingAs(staff(['products']))->test(Form::class)
        ->set('title', 'T-shirt Atlas')
        ->set('description', '<p>Coton <strong>bio</strong></p><script>alert(1)</script>')
        ->set('status', 'active')
        ->set('variants.0.regular_price', '199')
        ->set('variants.0.sale_price', '149,90')
        ->set('variants.0.stock', '12')
        ->set('variants.0.sku', 'ATLAS-1')
        ->call('save')
        ->assertHasNoErrors();

    $product = Product::with('variants')->where('title', 'T-shirt Atlas')->firstOrFail();
    $variant = $product->variants->first();

    expect($product->slug)->toBe('t-shirt-atlas')
        ->and($product->description)->toContain('<strong>bio</strong>')->not->toContain('script')
        ->and($variant->price)->toBe(14990)
        ->and($variant->compare_at_price)->toBe(19900)
        ->and($variant->stock)->toBe(12)
        ->and(InventoryMovement::where('variant_id', $variant->id)->value('change'))->toBe(12)
        ->and(ActivityLog::where('action', 'product.created')->exists())->toBeTrue();
});

test('options generate every variant combination', function () {
    $component = Livewire::actingAs(staff(['products']))->test(Form::class)
        ->set('title', 'Sweat')
        ->call('addOption')
        ->call('addOptionValue', 0, 'S, M, L')
        ->call('addOption')
        ->call('addOptionValue', 1, 'Noir')
        ->call('addOptionValue', 1, 'Blanc');

    expect($component->get('variants'))->toHaveCount(6);

    $component->call('removeOptionValue', 0, 2);
    expect($component->get('variants'))->toHaveCount(4);

    $component->set('selectedVariants', ['0', '1'])->set('bulkPrice', '99')->call('applyBulk')
        ->call('save')->assertHasNoErrors();

    $product = Product::where('title', 'Sweat')->firstOrFail();
    expect($product->variants()->count())->toBe(4)
        ->and($product->options()->count())->toBe(2)
        ->and($product->variants()->where('option1', 'S')->where('option2', 'Noir')->value('price'))->toBe(9900);
});

test('invalid prices and duplicate skus are rejected', function () {
    ProductVariant::factory()->create(['sku' => 'TAKEN']);

    Livewire::actingAs(staff(['products']))->test(Form::class)
        ->set('title', 'X')
        ->set('variants.0.regular_price', 'abc')
        ->call('save')
        ->assertHasErrors('variants.0.regular_price');

    Livewire::actingAs(staff(['products']))->test(Form::class)
        ->set('title', 'X')
        ->set('variants.0.sku', 'TAKEN')
        ->call('save')
        ->assertHasErrors('variants.0.sku');
});

test('a price change is written to the activity log', function () {
    $product = Product::factory()->withVariant(10000)->create();

    Livewire::actingAs(staff(['products']))->test(Form::class, ['product' => $product])
        ->set('variants.0.regular_price', '120.00')
        ->call('save')
        ->assertHasNoErrors();

    expect(ActivityLog::where('action', 'variant.price_changed')->first()->changes['after']['price'])->toBe(12000);
});

test('product images are stored as webp with a uuid name', function () {
    Storage::fake('public');

    Livewire::actingAs(staff(['products']))->test(Form::class)
        ->set('title', 'Avec image')
        ->set('uploads', [UploadedFile::fake()->image('photo.jpg', 800, 600)])
        ->call('save')
        ->assertHasNoErrors();

    $path = Product::where('title', 'Avec image')->firstOrFail()->images()->value('path');
    expect($path)->toMatch('#^products/[0-9a-f-]{36}\.webp$#');
    Storage::disk('public')->assertExists($path);
});

test('non image uploads are refused', function () {
    Storage::fake('public');

    Livewire::actingAs(staff(['products']))->test(Form::class)
        ->set('uploads', [UploadedFile::fake()->create('evil.php', 10, 'application/x-php')])
        ->assertHasErrors('uploads.0');
});

test('adjust stock logs every movement', function () {
    $product = Product::factory()->withVariant(stock: 5)->create();
    $variant = $product->variants()->first();

    app(AdjustStock::class)->by($variant, -2, 'order');
    app(AdjustStock::class)->set($variant, 20);

    expect($variant->fresh()->stock)->toBe(20)
        ->and(InventoryMovement::where('variant_id', $variant->id)->pluck('change')->all())->toBe([-2, 17]);
});

test('stock can be edited from the inventory screen', function () {
    $variant = Product::factory()->withVariant(stock: 3)->create()->variants()->first();

    Livewire::actingAs(staff(['products']))->test(InventoryIndex::class)
        ->call('setStock', $variant->id, '9')
        ->assertHasNoErrors();

    expect($variant->fresh()->stock)->toBe(9)
        ->and(ActivityLog::where('action', 'inventory.adjusted')->exists())->toBeTrue();
});

test('bulk actions change status and delete', function () {
    $products = Product::factory()->count(3)->withVariant()->create();
    $ids = $products->pluck('id')->map(fn ($id) => (string) $id)->all();

    Livewire::actingAs(staff(['products']))->test(Index::class)
        ->set('selected', $ids)->call('setStatus', 'archived');
    expect(Product::where('status', 'archived')->count())->toBe(3);

    Livewire::actingAs(staff(['products']))->test(Index::class)
        ->set('selected', [$ids[0]])->call('deleteSelected');
    expect(Product::count())->toBe(2)
        ->and(ActivityLog::where('action', 'product.bulk_deleted')->exists())->toBeTrue();
});

test('product list filters by tab and search', function () {
    Product::factory()->withVariant()->create(['title' => 'Chemise lin']);
    Product::factory()->draft()->withVariant()->create(['title' => 'Djellaba brodée']);

    Livewire::actingAs(staff(['products']))->test(Index::class)
        ->set('tab', 'draft')->assertSee('Djellaba brodée')->assertDontSee('Chemise lin')
        ->set('tab', 'all')->set('search', 'chemise')->assertSee('Chemise lin')->assertDontSee('Djellaba brodée');
});

test('collections keep product order', function () {
    [$a, $b] = Product::factory()->count(2)->withVariant()->create();

    Livewire::actingAs(staff(['products']))->test(CollectionForm::class)
        ->set('title', 'Été')
        ->call('addProduct', $a->id)
        ->call('addProduct', $b->id)
        ->call('sortProduct', $b->id, 0)
        ->call('save')
        ->assertHasNoErrors();

    $collection = Collection::where('slug', 'ete')->firstOrFail();
    expect($collection->products()->pluck('products.id')->all())->toBe([$b->id, $a->id]);
});

test('regular and sale prices map to price and compare_at_price', function () {
    $product = Product::factory()->withVariant(10000)->create();
    $variant = $product->variants()->first();
    $variant->update(['compare_at_price' => 15000]);

    $component = Livewire::actingAs(staff(['products']))->test(Form::class, ['product' => $product->fresh()]);

    // Loaded WooCommerce-style: regular = compare_at_price, sale = price
    expect($component->get('variants.0.regular_price'))->toBe('150.00')
        ->and($component->get('variants.0.sale_price'))->toBe('100.00');

    // Removing the sale price: the regular price becomes the price, nothing struck through
    $component->set('variants.0.sale_price', '')->call('save')->assertHasNoErrors();
    expect($variant->fresh()->price)->toBe(15000)->and($variant->fresh()->compare_at_price)->toBeNull();
});

test('a sale price must be lower than the regular price', function () {
    Livewire::actingAs(staff(['products']))->test(Form::class)
        ->set('title', 'Promo')
        ->set('variants.0.regular_price', '100')
        ->set('variants.0.sale_price', '120')
        ->call('save')
        ->assertHasErrors('variants.0.sale_price');
});

test('ean barcodes are validated with their check digit', function () {
    expect(Form::validGtin('4006381333931'))->toBeTrue()
        ->and(Form::validGtin('4006381333932'))->toBeFalse()
        ->and(Form::validGtin('96385074'))->toBeTrue()
        ->and(Form::validGtin('ABC'))->toBeFalse();

    Livewire::actingAs(staff(['products']))->test(Form::class)
        ->set('title', 'EAN')
        ->set('variants.0.barcode', '4006381333932')
        ->call('save')
        ->assertHasErrors('variants.0.barcode');
});

test('the variant editor sets image, ean, sku, stock and prices per variant', function () {
    Storage::fake('public');

    $component = Livewire::actingAs(staff(['products']))->test(Form::class)
        ->set('title', 'Chemise')
        ->set('uploads', [UploadedFile::fake()->image('a.jpg', 400, 400), UploadedFile::fake()->image('b.jpg', 400, 400)])
        ->call('addOption')
        ->call('addOptionValue', 0, 'S, M');

    $secondImage = $component->get('images')[1]['key'];

    $component->call('editVariant', 1)
        ->assertSet('editingVariant', 1)
        ->assertDispatched('open-modal', name: 'edit-variant')
        ->call('setVariantImage', 1, $secondImage)
        ->call('setVariantImage', 0, 'not-a-real-key')
        ->set('variants.1.regular_price', '300')
        ->set('variants.1.sale_price', '249,99')
        ->set('variants.1.sku', 'CHEM-M')
        ->set('variants.1.barcode', '4006381333931')
        ->set('variants.1.stock', '7')
        ->call('save')
        ->assertHasNoErrors();

    $product = Product::with('variants', 'images')->where('title', 'Chemise')->firstOrFail();
    $m = $product->variants->firstWhere('option1', 'M');
    $s = $product->variants->firstWhere('option1', 'S');

    expect($m->price)->toBe(24999)
        ->and($m->compare_at_price)->toBe(30000)
        ->and($m->sku)->toBe('CHEM-M')
        ->and($m->barcode)->toBe('4006381333931')
        ->and($m->stock)->toBe(7)
        ->and($m->image_id)->toBe($product->images->firstWhere('position', 1)->id)
        ->and($s->image_id)->toBeNull();
});

test('the variant editor ignores unknown variant indexes', function () {
    Livewire::actingAs(staff(['products']))->test(Form::class)
        ->call('editVariant', 42)
        ->assertSet('editingVariant', null)
        ->assertNotDispatched('open-modal');
});

test('tags, product type and categories are saved from the organisation cards', function () {
    $parent = Category::create(['name' => 'Femme', 'slug' => 'femme']);

    $component = Livewire::actingAs(staff(['products']))->test(Form::class)
        ->set('title', 'Caftan')
        ->set('productType', 'Caftan')
        ->set('tags', ['soie', ' brodé ', 'soie', ''])
        ->set('newCategory', 'Caftans')
        ->set('newCategoryParent', (string) $parent->id)
        ->call('addCategory')
        ->assertHasNoErrors();

    $child = Category::where('name', 'Caftans')->firstOrFail();
    expect($child->parent_id)->toBe($parent->id)
        ->and($component->get('categoryIds'))->toBe([(string) $child->id]);

    $component->set('categoryIds', [(string) $child->id, (string) $parent->id])->call('save')->assertHasNoErrors();

    $product = Product::with('categories')->where('title', 'Caftan')->firstOrFail();
    expect($product->tags)->toBe(['soie', 'brodé'])
        ->and($product->product_type)->toBe('Caftan')
        ->and($product->categories->pluck('id')->sort()->values()->all())->toBe(collect([$parent->id, $child->id])->sort()->values()->all())
        ->and(Category::tree())->sequence(
            fn ($c) => $c->depth->toBe(0)->name->toBe('Femme'),
            fn ($c) => $c->depth->toBe(1)->name->toBe('Caftans'),
        );

    // Categories are optional
    Livewire::actingAs(staff(['products']))->test(Form::class, ['product' => $product])
        ->set('categoryIds', [])->call('save')->assertHasNoErrors();
    expect($product->categories()->count())->toBe(0);
});

test('adding a category requires a name and the products permission', function () {
    Livewire::actingAs(staff(['products']))->test(Form::class)
        ->set('newCategory', '')
        ->call('addCategory')
        ->assertHasErrors('newCategory');

    Livewire::actingAs(staff(['products']))->test(Form::class)
        ->set('categoryIds', ['999999'])
        ->set('title', 'X')
        ->call('save')
        ->assertHasErrors('categoryIds.0');
});

test('admin lists show 50 per page by default, and 10 or 100 on demand', function () {
    Product::factory()->count(12)->withVariant()->create();
    $user = staff(['products']);

    Livewire::actingAs($user)->test(Index::class)
        ->assertSee('1–12 sur 12')
        ->call('$set', 'perPage', 10)
        ->assertSet('perPage', 10)
        ->assertSee('1–10 sur 12')
        ->set('perPage', '999')
        ->assertSet('perPage', 50);

    Livewire::withQueryParams(['par_page' => 100])->actingAs($user)->test(Index::class)
        ->assertSet('perPage', 100)->assertSee('1–12 sur 12');
});
