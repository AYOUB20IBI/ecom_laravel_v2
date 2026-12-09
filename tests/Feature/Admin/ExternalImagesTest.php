<?php

use App\Jobs\ExportProducts;
use App\Jobs\ImportProducts;
use App\Jobs\ImportWooProducts;
use App\Livewire\Admin\Products\Form;
use App\Models\Product;
use App\Models\ProductImage;
use App\Support\Spreadsheet\SheetReader;
use App\Support\WooCommerce;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('public');
});

test('an image can be added to a product from a link, without upload', function () {
    $user = staff(['products']);
    $product = Product::factory()->withVariant()->create();

    Livewire::actingAs($user)->test(Form::class, ['product' => $product])
        ->set('imageUrl', 'https://cdn.exemple.com/robe.jpg')
        ->call('addImageUrl')
        ->assertHasNoErrors()
        ->call('save')
        ->assertHasNoErrors();

    $image = $product->images()->sole();
    expect($image->isExternal())->toBeTrue()
        ->and($image->path)->toBeNull()
        ->and($image->url())->toBe('https://cdn.exemple.com/robe.jpg')
        ->and(Storage::disk('public')->allFiles())->toBe([]);

    $this->get(route('products.show', $product->slug))->assertSee('https://cdn.exemple.com/robe.jpg', false);
});

test('image links must be public https links', function (string $url) {
    $user = staff(['products']);
    $product = Product::factory()->withVariant()->create();

    Livewire::actingAs($user)->test(Form::class, ['product' => $product])
        ->set('imageUrl', $url)
        ->call('addImageUrl')
        ->assertHasErrors('imageUrl');
})->with(['http://exemple.com/a.jpg', 'javascript:alert(1)', 'https://localhost/a.jpg', 'https://192.168.1.2/a.jpg', 'https://user:pass@exemple.com/a.jpg', 'pas un lien']);

test('a tampered image link is not saved', function () {
    $user = staff(['products']);
    $product = Product::factory()->withVariant()->create();

    expect(fn () => Livewire::actingAs($user)->test(Form::class, ['product' => $product])
        ->set('images', [['key' => 'k', 'id' => null, 'path' => null, 'url' => 'javascript:alert(1)', 'alt' => '']]))
        ->toThrow(Exception::class, 'locked');

    expect($product->images()->count())->toBe(0);
});

test('standard import: « images » are uploaded, « images_external » stay links', function () {
    $png = UploadedFile::fake()->image('a.png', 30, 30)->getContent();
    Http::fake(['https://93.184.216.34/*' => Http::response($png, 200)]);
    $user = staff(['products']);

    $row = array_fill_keys(ImportProducts::COLUMNS, '');
    $row = [...$row, 'handle' => 'polo', 'title' => 'Polo', 'status' => 'active', 'price' => '99.00',
        'images' => 'https://93.184.216.34/polo.png', 'images_external' => 'https://cdn.exemple.com/polo-1.jpg, https://cdn.exemple.com/polo-2.jpg, http://cdn.exemple.com/refuse.jpg'];
    $csv = implode(',', ImportProducts::COLUMNS)."\n".implode(',', array_map(fn ($v) => '"'.$v.'"', $row));
    Storage::disk('local')->put('imports/p.csv', $csv);

    ImportProducts::start($user->id, 'imports/p.csv');
    Storage::disk('local')->put('imports/p2.csv', $csv);
    ImportProducts::start($user->id, 'imports/p2.csv'); // again: no duplicates

    $images = Product::where('slug', 'polo')->sole()->images()->orderBy('position')->get();
    expect($images)->toHaveCount(3)
        ->and($images[0]->path)->toStartWith('products/')
        ->and($images[0]->external_url)->toBeNull()
        ->and($images->pluck('external_url')->filter()->values()->all())->toBe(['https://cdn.exemple.com/polo-1.jpg', 'https://cdn.exemple.com/polo-2.jpg']);
    Http::assertSentCount(1);

    // Export writes both columns back.
    $task = ExportProducts::start($user->id)->fresh();
    $exported = iterator_to_array(SheetReader::rows(Storage::disk('local')->path($task->file_path), 5), false)[0];
    expect($exported['images'])->toContain('/storage/products/')
        ->and($exported['images_external'])->toBe('https://cdn.exemple.com/polo-1.jpg, https://cdn.exemple.com/polo-2.jpg');
});

test('WooCommerce import: « Images » are uploaded and « Images externes » kept as links', function () {
    Http::fake(['*' => Http::response(UploadedFile::fake()->image('a.png', 30, 30)->getContent(), 200)]);
    $user = staff(['products']);
    $headers = array_map(fn ($labels) => $labels[1] ?? $labels[0], WooCommerce::COLUMNS);
    $row = ['type' => 'simple', 'sku' => 'SAC', 'name' => 'Sac', 'published' => '1', 'regular_price' => '450',
        'images' => 'https://93.184.216.34/sac.png', 'external_images' => 'https://cdn.exemple.com/sac-2.jpg'];
    $csv = implode(',', array_map(fn ($h) => '"'.$h.'"', $headers))."\n"
        .implode(',', array_map(fn ($key) => '"'.($row[$key] ?? '').'"', array_keys(WooCommerce::COLUMNS)));
    Storage::disk('local')->put('imports/w.csv', $csv);

    ImportWooProducts::start($user->id, 'imports/w.csv');

    $images = Product::where('title', 'Sac')->sole()->images()->orderBy('position')->get();
    expect($images)->toHaveCount(2)
        ->and($images[0]->path)->not->toBeNull()
        ->and($images[1]->external_url)->toBe('https://cdn.exemple.com/sac-2.jpg');
});

test('external images show in the admin lists and product cards', function () {
    $product = Product::factory()->withVariant()->create(['status' => 'active', 'published_at' => now()]);
    ProductImage::create(['product_id' => $product->id, 'external_url' => 'https://cdn.exemple.com/x.jpg', 'position' => 0]);

    $this->actingAs(staff(['products']))->get(route('admin.products.index'))->assertSee('https://cdn.exemple.com/x.jpg', false);
});
