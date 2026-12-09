<?php

use App\Jobs\ExportCollections;
use App\Jobs\ExportCustomers;
use App\Jobs\ExportOrders;
use App\Jobs\ExportProducts;
use App\Jobs\ImportCustomers;
use App\Jobs\ImportOrders;
use App\Jobs\ImportProducts;
use App\Models\Collection;
use App\Models\Customer;
use App\Models\Metafield;
use App\Models\MetafieldDefinition;
use App\Models\Order;
use App\Models\Product;
use App\Support\Spreadsheet\SheetReader;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => Storage::fake('local'));

function mfDefinition(string $owner, string $key, string $name, string $type): MetafieldDefinition
{
    return MetafieldDefinition::create(['owner_type' => $owner, 'name' => $name, 'namespace' => 'custom', 'key' => $key, 'type' => $type, 'position' => 1]);
}

function mfSet(MetafieldDefinition $d, int $ownerId, string $value): void
{
    Metafield::create(['definition_id' => $d->id, 'owner_type' => $d->owner_type, 'owner_id' => $ownerId, 'value' => $value]);
}

/** Rows of an exported file, keyed by header (lowercase, like the importer reads them). */
function exportedRows(string $job, int $userId, string $format = 'xlsx', ?string $sheet = null): array
{
    $task = $job::start($userId, [], $format)->fresh();

    return iterator_to_array(SheetReader::rows(Storage::disk('local')->path($task->file_path), 1000, $sheet), false);
}

function importFile(string $job, int $userId, string $contents, string $ext = 'csv'): void
{
    $path = 'imports/'.uniqid().'.'.$ext;
    Storage::disk('local')->put($path, $contents);
    $job::start($userId, $path);
}

test('product and variant champs méta are exported in Shopify-style columns and re-imported', function () {
    $user = owner();
    $matiere = mfDefinition('product', 'matiere', 'Matière', 'single_line_text');
    $garantie = mfDefinition('product', 'garantie', 'Garantie (mois)', 'integer');
    $couleur = mfDefinition('variant', 'couleur', 'Couleur', 'color');

    $product = Product::factory()->withVariant(15000)->create(['title' => 'Caftan', 'slug' => 'caftan']);
    $variant = $product->variants()->first();
    $variant->forceFill(['sku' => 'CAF-1'])->save();
    mfSet($matiere, $product->id, 'Soie');
    mfSet($garantie, $product->id, '12');
    mfSet($couleur, $variant->id, '#C0392B');

    $rows = exportedRows(ExportProducts::class, $user->id);
    expect($rows[0])->toHaveKey('matière (product.metafields.custom.matiere)')
        ->and($rows[0]['matière (product.metafields.custom.matiere)'])->toBe('Soie')
        ->and((string) $rows[0]['garantie (mois) (product.metafields.custom.garantie)'])->toBe('12')
        ->and($rows[0]['couleur (variant.metafields.custom.couleur)'])->toBe('#C0392B');

    // Re-import a file: new values, an invalid one (skipped), an empty one (removed).
    $csv = "handle,title,sku,price,Matière (product.metafields.custom.matiere),Garantie (mois) (product.metafields.custom.garantie),Couleur (variant.metafields.custom.couleur)\n"
        ."caftan,Caftan,CAF-1,150.00,Lin,abc,\n";
    importFile(ImportProducts::class, $user->id, $csv);

    expect($product->metafield('custom.matiere'))->toBe('Lin')
        ->and($product->metafield('custom.garantie'))->toBe('12') // « abc » is not an integer: kept
        ->and($variant->metafield('custom.couleur'))->toBeNull(); // empty cell: removed

    // The import template lists the columns too.
    $this->actingAs($user)->get(route('admin.products.import-template'))->assertOk();
});

test('a new product is created with its champs méta, unknown handles are ignored', function () {
    $user = owner();
    mfDefinition('product', 'matiere', 'Matière', 'single_line_text');
    $vegan = mfDefinition('product', 'vegan', 'Vegan', 'boolean');

    $csv = "handle,title,price,product.metafields.custom.matiere,Vegan (product.metafields.custom.vegan),Inconnu (product.metafields.custom.inconnu)\n"
        ."savon,Savon noir,30,Argile,oui,x\n";
    importFile(ImportProducts::class, $user->id, $csv);

    $savon = Product::where('slug', 'savon')->sole();
    expect($savon->metafield('custom.matiere'))->toBe('Argile')
        ->and($savon->metafield('custom.vegan'))->toBe('true')
        ->and(Metafield::count())->toBe(2);
});

test('customer, order and collection champs méta go through export and import', function () {
    $user = owner();
    $taille = mfDefinition('customer', 'taille', 'Taille', 'single_line_text');
    $source = mfDefinition('order', 'source', 'Source', 'single_line_text');
    $saison = mfDefinition('collection', 'saison', 'Saison', 'single_line_text');

    $customer = Customer::create(['email' => 'lina@exemple.ma', 'first_name' => 'Lina', 'last_name' => 'S']);
    mfSet($taille, $customer->id, 'M');
    $order = Order::create(['email' => 'lina@exemple.ma', 'subtotal' => 1000, 'shipping_title' => 'Standard', 'shipping_total' => 0, 'tax_total' => 0, 'total' => 1000,
        'shipping_address' => ['first_name' => 'Lina', 'last_name' => 'S', 'address1' => '1 rue', 'city' => 'Rabat', 'country' => 'MA']]);
    $order->items()->create(['title' => 'Thé', 'price' => 1000, 'quantity' => 1, 'total' => 1000]);
    mfSet($source, $order->id, 'Instagram');
    $collection = Collection::create(['title' => 'Été', 'slug' => 'ete']);
    mfSet($saison, $collection->id, 'Été 2026');

    expect(exportedRows(ExportCustomers::class, $user->id)[0]['taille (customer.metafields.custom.taille)'])->toBe('M')
        ->and(exportedRows(ExportOrders::class, $user->id, 'xlsx', 'Commandes')[0]['source (order.metafields.custom.source)'])->toBe('Instagram')
        ->and(exportedRows(ExportOrders::class, $user->id, 'csv')[0]['source (order.metafields.custom.source)'])->toBe('Instagram')
        ->and(exportedRows(ExportCollections::class, $user->id)[0]['saison (collection.metafields.custom.saison)'])->toBe('Été 2026');

    importFile(ImportCustomers::class, $user->id, "E-mail,Prénom,Taille (customer.metafields.custom.taille)\nlina@exemple.ma,Lina,L\n");
    expect($customer->metafield('custom.taille'))->toBe('L');

    importFile(ImportOrders::class, $user->id, "Commande,E-mail,Source (order.metafields.custom.source)\n{$order->name()},lina@exemple.ma,WhatsApp\n");
    expect($order->metafield('custom.source'))->toBe('WhatsApp');
});
