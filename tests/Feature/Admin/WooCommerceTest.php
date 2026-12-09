<?php

use App\Jobs\ImportWooProducts;
use App\Livewire\Admin\Products\Index as ProductsIndex;
use App\Models\BackgroundTask;
use App\Models\Category;
use App\Models\Product;
use App\Support\RemoteImage;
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

/** A WooCommerce CSV like WordPress exports it (French headers). */
function wooCsv(array $rows): string
{
    $headers = array_map(fn ($labels) => $labels[1] ?? $labels[0], WooCommerce::COLUMNS);
    $lines = [implode(',', array_map(fn ($h) => '"'.str_replace('"', '""', $h).'"', $headers))];
    foreach ($rows as $row) {
        $lines[] = implode(',', array_map(fn ($key) => '"'.str_replace('"', '""', (string) ($row[$key] ?? '')).'"', array_keys(WooCommerce::COLUMNS)));
    }

    return "\xEF\xBB\xBF".implode("\n", $lines);
}

test('a WooCommerce file creates simple and variable products with variations, categories and images', function () {
    $png = UploadedFile::fake()->image('robe.png', 40, 40)->getContent();
    Http::fake([
        'https://93.184.216.34/wp-content/uploads/robe.png' => Http::response($png, 200, ['Content-Type' => 'image/png']),
        'https://93.184.216.34/wp-content/uploads/robe-bleue.png' => Http::response($png, 200, ['Content-Type' => 'image/png']),
        '*' => Http::response('', 404),
    ]);
    $user = staff(['products']);

    $csv = wooCsv([
        ['id' => '12', 'type' => 'variable', 'sku' => 'ROBE', 'name' => 'Robe d\'été', 'published' => '1', 'short_description' => 'Légère', 'description' => '<p>Coton <script>x</script>bio</p>',
            'categories' => 'Vêtements > Femmes, Soldes', 'tags' => 'été, coton', 'brands' => 'Atelier Fès', 'weight' => '0,35',
            'images' => 'https://93.184.216.34/wp-content/uploads/robe.png, http://127.0.0.1/secret.png',
            'attribute1_name' => 'Taille', 'attribute1_values' => 'S, M', 'attribute2_name' => 'Couleur', 'attribute2_values' => 'Rouge, Bleu'],
        ['type' => 'variation', 'sku' => 'ROBE-S-R', 'name' => 'Robe - S, Rouge', 'parent' => 'id:12', 'regular_price' => '300', 'sale_price' => '249,50', 'stock' => '4',
            'attribute1_name' => 'Taille', 'attribute1_values' => 'S', 'attribute2_name' => 'Couleur', 'attribute2_values' => 'Rouge'],
        ['type' => 'variation', 'sku' => 'ROBE-M-B', 'name' => 'Robe - M, Bleu', 'parent' => 'ROBE', 'regular_price' => '300', 'stock' => '', 'backorders' => '1',
            'images' => 'https://93.184.216.34/wp-content/uploads/robe-bleue.png',
            // attributes in another order on this row
            'attribute1_name' => 'Couleur', 'attribute1_values' => 'Bleu', 'attribute2_name' => 'Taille', 'attribute2_values' => 'M'],
        ['id' => '20', 'type' => 'simple', 'sku' => 'SAC-1', 'name' => 'Sac en cuir', 'published' => '0', 'regular_price' => '450.00', 'stock' => '7', 'categories' => 'Accessoires'],
        ['id' => '30', 'type' => 'grouped', 'name' => 'Lot'],
    ]);

    Livewire::actingAs($user)->test(ProductsIndex::class)
        ->set('importFile', UploadedFile::fake()->createWithContent('wc-product-export.csv', $csv))
        ->call('import', 'woocommerce')
        ->assertHasNoErrors();

    $task = BackgroundTask::where('type', 'products-woo.import')->sole();
    expect($task->result)->toMatchArray(['created' => 2, 'updated' => 0, 'errors' => 1, 'skipped' => ['Lot']]);

    $robe = Product::where('title', 'Robe d\'été')->sole();
    expect($robe->status->value)->toBe('active')
        ->and($robe->description)->toBe('<p>Coton bio</p>')
        ->and($robe->vendor)->toBe('Atelier Fès')
        ->and($robe->tags)->toBe(['été', 'coton'])
        ->and($robe->options()->pluck('name')->all())->toBe(['Taille', 'Couleur'])
        ->and($robe->categories()->pluck('name')->sort()->values()->all())->toBe(['Femmes', 'Soldes'])
        ->and(Category::where('name', 'Femmes')->first()->parent->name)->toBe('Vêtements')
        ->and($robe->images()->count())->toBe(2); // the 127.0.0.1 picture is refused

    $s = $robe->variants()->where('sku', 'ROBE-S-R')->sole();
    expect([$s->option1, $s->option2])->toBe(['S', 'Rouge'])
        ->and($s->price)->toBe(24950)
        ->and($s->compare_at_price)->toBe(30000)
        ->and($s->stock)->toBe(4)
        ->and($s->weight_grams)->toBe(350);

    $m = $robe->variants()->where('sku', 'ROBE-M-B')->sole();
    expect([$m->option1, $m->option2])->toBe(['M', 'Bleu'])
        ->and($m->price)->toBe(30000)
        ->and($m->compare_at_price)->toBeNull()
        ->and($m->track_inventory)->toBeFalse()
        ->and($m->continue_selling)->toBeTrue()
        ->and($m->image_id)->toBe($robe->images()->where('position', 1)->value('id'));

    $sac = Product::where('title', 'Sac en cuir')->sole();
    expect($sac->status->value)->toBe('draft')
        ->and($sac->variants()->sole()->stock)->toBe(7)
        ->and($sac->product_type)->toBe('Accessoires');

    Http::assertNotSent(fn ($request) => str_contains($request->url(), '127.0.0.1'));

    // Same file again: updated, no duplicate product nor picture.
    Storage::disk('local')->put('imports/again.csv', $csv);
    $again = ImportWooProducts::start($user->id, 'imports/again.csv')->fresh();
    expect($again->result)->toMatchArray(['created' => 0, 'updated' => 2])
        ->and(Product::count())->toBe(2)
        ->and($robe->images()->count())->toBe(2);
});

test('our WooCommerce export can be imported back', function () {
    $user = staff(['products']);
    $simple = Product::factory()->withVariant(15000)->create(['title' => 'Foulard']);
    $simple->variants()->first()->forceFill(['sku' => 'FOU-1', 'compare_at_price' => 20000, 'stock' => 3])->save();

    $robe = Product::factory()->create(['title' => 'Djellaba', 'slug' => 'djellaba']);
    $robe->options()->create(['name' => 'Taille', 'values' => ['S', 'M'], 'position' => 1]);
    $robe->variants()->create(['sku' => 'DJ-S', 'option1' => 'S', 'price' => 50000, 'position' => 1]);
    $robe->variants()->create(['sku' => 'DJ-M', 'option1' => 'M', 'price' => 52000, 'position' => 2]);
    $category = Category::create(['name' => 'Homme', 'slug' => 'homme']);
    $robe->categories()->attach($category);

    Livewire::actingAs($user)->test(ProductsIndex::class)->call('export', 'xlsx', 'woocommerce');
    $export = BackgroundTask::where('type', 'products-woo.export')->sole();
    expect($export->file_path)->toEndWith('.csv');

    $rows = iterator_to_array(SheetReader::rows(Storage::disk('local')->path($export->file_path), 20), false);
    $byType = collect($rows)->groupBy('type');
    expect($byType['simple'][0])->toMatchArray(['sku' => 'FOU-1', 'regular price' => '200.00', 'sale price' => '150.00', 'stock' => '3'])
        ->and($byType['variable'][0])->toMatchArray(['sku' => 'djellaba', 'attribute 1 name' => 'Taille', 'attribute 1 value(s)' => 'S, M', 'categories' => 'Homme'])
        ->and($byType['variation'])->toHaveCount(2)
        ->and($byType['variation'][0])->toMatchArray(['parent' => 'djellaba', 'attribute 1 value(s)' => 'S', 'regular price' => '500.00']);

    // Into an empty catalogue.
    Product::query()->forceDelete();
    Storage::disk('local')->put('imports/woo.csv', Storage::disk('local')->get($export->file_path));
    $import = ImportWooProducts::start($user->id, 'imports/woo.csv')->fresh();

    expect($import->result)->toMatchArray(['created' => 2, 'errors' => 0])
        ->and(Product::where('title', 'Djellaba')->sole()->variants()->orderBy('position')->pluck('sku')->all())->toBe(['DJ-S', 'DJ-M'])
        ->and(Product::where('title', 'Foulard')->sole()->variants()->sole()->compare_at_price)->toBe(20000);
});

test('remote images refuse local and private addresses', function () {
    Http::fake();

    expect(RemoteImage::store('http://127.0.0.1/a.png', 'products'))->toBeNull()
        ->and(RemoteImage::store('http://192.168.1.10/a.png', 'products'))->toBeNull()
        ->and(RemoteImage::store('file:///etc/passwd', 'products'))->toBeNull()
        ->and(RemoteImage::store('http://user:pass@93.184.216.34/a.png', 'products'))->toBeNull();

    Http::assertNothingSent();
});

test('a remote file that is not an image is not stored', function () {
    Http::fake(['*' => Http::response('<?php echo 1;', 200, ['Content-Type' => 'image/png'])]);

    expect(RemoteImage::store('https://93.184.216.34/a.png', 'products'))->toBeNull();
    expect(Storage::disk('public')->allFiles())->toBe([]);
});
