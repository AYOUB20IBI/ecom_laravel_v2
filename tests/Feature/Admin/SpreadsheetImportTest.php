<?php

use App\Enums\FinancialStatus;
use App\Enums\FulfillmentStatus;
use App\Jobs\ExportCustomers;
use App\Jobs\ExportOrders;
use App\Jobs\ImportCustomers;
use App\Jobs\ImportOrders;
use App\Livewire\Admin\Customers\Index as CustomersIndex;
use App\Livewire\Admin\Orders\Index as OrdersIndex;
use App\Models\BackgroundTask;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Support\Spreadsheet\SheetReader;
use App\Support\Spreadsheet\Text;
use App\Support\Spreadsheet\XlsxWriter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(fn () => Storage::fake('local'));

/** An order with two items, as checkout would create it. */
function orderWithItems(array $attributes = []): Order
{
    $customer = Customer::create(['email' => 'karim@exemple.ma', 'first_name' => 'Karim', 'last_name' => 'Tazi']);
    $variant = Product::factory()->withVariant(64000)->create()->variants()->first();
    $variant->update(['sku' => 'CAF-M']);

    $order = Order::create([
        'customer_id' => $customer->id, 'email' => 'karim@exemple.ma', 'phone' => '0667665997',
        'subtotal' => 108000, 'shipping_title' => 'Livraison standard', 'shipping_total' => 0, 'tax_total' => 18000, 'total' => 108000,
        'shipping_address' => ['first_name' => 'Karim', 'last_name' => 'Tazi', 'phone' => '0667665997', 'address1' => '12 rue Atlas', 'address2' => '', 'city' => 'Fès', 'zip' => '30000', 'country' => 'MA'],
        'placed_at' => '2026-12-07 14:30:00',
        ...$attributes,
    ]);
    $order->items()->create(['variant_id' => $variant->id, 'product_id' => $variant->product_id, 'title' => 'Caftan', 'variant_title' => 'M', 'sku' => 'CAF-M', 'price' => 64000, 'quantity' => 1, 'total' => 64000]);
    $order->items()->create(['title' => 'Babouches', 'sku' => 'BAB-40', 'price' => 22000, 'quantity' => 2, 'total' => 44000]);

    return $order;
}

test('csv export has a BOM, keeps leading zeros and readable dates for Excel', function () {
    $user = staff(['orders']);
    orderWithItems();

    $task = ExportOrders::start($user->id, [], 'csv')->fresh();
    $csv = Storage::disk('local')->get($task->file_path);

    expect($task->file_path)->toEndWith('.csv')
        ->and($csv)->toStartWith("\xEF\xBB\xBF")
        ->and($csv)->toContain('"=""0667665997"""')
        ->and($csv)->toContain('2026-12-07 14:30')
        ->and($csv)->toContain('Fès')
        ->and(substr_count(trim($csv), "\n"))->toBe(2); // header + one row per item
});

test('excel export: a « Commandes » sheet with typed cells and an « Articles » sheet', function () {
    $user = staff(['orders']);
    $order = orderWithItems();

    $task = ExportOrders::start($user->id)->fresh();
    $zip = new ZipArchive;
    $zip->open(Storage::disk('local')->path($task->file_path));
    $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');

    expect($sheet)->toContain('<t xml:space="preserve">0667665997</t>') // phone stays text
        ->toContain('s="2"><v>') // date cell
        ->toContain('<v>1080.00</v>') // money as a number
        ->toContain('<autoFilter');

    $path = Storage::disk('local')->path($task->file_path);
    expect(SheetReader::sheetNames($path))->toBe(['Commandes', 'Articles']);

    $orders = iterator_to_array(SheetReader::rows($path, 10), false); // first sheet
    expect($orders)->toHaveCount(1)
        ->and($orders[0]['commande'])->toBe($order->fresh()->name())
        ->and($orders[0]['téléphone'])->toBe('0667665997')
        ->and($orders[0]['total'])->toBe('1080.00')
        ->and($orders[0]['articles'])->toBe('3')
        ->and($orders[0])->not->toHaveKey('sku');

    $items = iterator_to_array(SheetReader::rows($path, 10, 'articles'), false);
    expect($items)->toHaveCount(2)
        ->and($items[0])->toMatchArray(['commande' => $order->name(), 'client' => 'Karim Tazi', 'article' => 'Caftan', 'variante' => 'M', 'sku' => 'CAF-M', 'quantité' => '1', 'prix' => '640.00'])
        ->and($items[1])->toMatchArray(['commande' => $order->name(), 'sku' => 'BAB-40', 'quantité' => '2', 'total ligne' => '440.00']);

    expect(iterator_to_array(SheetReader::rows($path, 10, 'Inconnue'), false))->toBe([]);
});

test('a two-sheet Excel file (export or template) creates orders with their items', function () {
    $user = staff(['orders']);
    $template = $this->actingAs($user)->get(route('admin.orders.import-template'));
    Storage::disk('local')->put('imports/modele.xlsx', file_get_contents($template->getFile()->getPathname()));

    $task = ImportOrders::start($user->id, 'imports/modele.xlsx')->fresh();

    expect($task->result)->toMatchArray(['created' => 1, 'errors' => 0]);
    $order = Order::with('items')->sole();
    expect($order->items->pluck('sku')->all())->toBe(['CAF-M-B', 'BAB-40'])
        ->and($order->items->pluck('quantity')->all())->toBe([1, 2])
        ->and($order->total)->toBe(108000)
        ->and($order->phone)->toBe('0612345678')
        ->and($order->shipping_address['city'])->toBe('Fès');
});

test('re-importing the store own orders updates payment, fulfillment and tracking only', function () {
    $user = staff(['orders']);
    $order = orderWithItems();

    $export = ExportOrders::start($user->id)->fresh();
    $path = Storage::disk('local')->path($export->file_path);

    // Change statuses in the « Commandes » sheet: paid + fulfilled + tracking; « Articles » kept.
    $rows = iterator_to_array(SheetReader::rows($path, 10), false);
    $items = iterator_to_array(SheetReader::rows($path, 10, 'Articles'), false);
    $sheet = new XlsxWriter($path, 'Commandes');
    $sheet->header([...array_values(ImportOrders::orderColumns()), ImportOrders::ITEMS_COUNT]);
    foreach ($rows as $row) {
        $row['paiement'] = 'Payée';
        $row['traitement'] = 'Traitée';
        $row['n° de suivi'] = 'AMANA123';
        $row['total'] = '1.00'; // amounts of an existing order are never changed
        $sheet->row(array_values($row));
    }
    $sheet->addSheet('Articles');
    $sheet->header(ImportOrders::ITEMS_HEADER);
    foreach ($items as $row) {
        $sheet->row(array_values($row));
    }
    $sheet->close();

    Livewire::actingAs($user)->test(OrdersIndex::class)
        ->set('importFile', UploadedFile::fake()->createWithContent('commandes.xlsx', file_get_contents($path)))
        ->call('import')
        ->assertHasNoErrors();

    $task = BackgroundTask::where('type', 'orders.import')->sole();
    expect($task->result)->toMatchArray(['created' => 0, 'updated' => 1, 'errors' => 0]);

    $order->refresh();
    expect($order->financial_status)->toBe(FinancialStatus::Paid)
        ->and($order->fulfillment_status)->toBe(FulfillmentStatus::Fulfilled)
        ->and($order->tracking_number)->toBe('AMANA123')
        ->and($order->total)->toBe(108000)
        ->and(Order::count())->toBe(1);
});

test('orders from another store are created once, with items, customer and no stock change', function () {
    $user = staff(['orders']);
    $variant = Product::factory()->withVariant(64000)->create()->variants()->first();
    $variant->forceFill(['sku' => 'CAF-M', 'stock' => 5])->save();

    $header = implode(';', ImportOrders::COLUMNS);
    $order = ['number' => '#5001', 'date' => '07/12/2026 14:30', 'email' => 'imane@exemple.ma', 'phone' => '624094176', 'first_name' => 'Imane', 'last_name' => 'Berrada', 'address1' => '3 rue Ibn Sina', 'city' => 'Tanger', 'zip' => '90000', 'country' => 'MA', 'financial_status' => 'Payée', 'fulfillment_status' => 'Non traitée', 'discount_total' => '0,00', 'shipping_title' => 'Livraison', 'shipping_total' => '30,00', 'total' => '1 530,00', 'cancelled' => 'non'];
    $line = fn (array $values) => implode(';', array_map(fn ($key) => $values[$key] ?? '', array_keys(ImportOrders::COLUMNS)));
    // Excel « CSV (séparateur : point-virgule) », saved in Windows-1252, phone without its leading 0;
    // amounts on the first row only, rows sorted so the order's first row comes second.
    $content = mb_convert_encoding(implode("\r\n", [
        $header,
        $line(['number' => '#5001', 'email' => 'imane@exemple.ma', 'item_title' => 'Ceinture', 'item_price' => '220,00', 'item_quantity' => '1']),
        $line($order + ['item_title' => 'Caftan brodé', 'item_variant' => 'M', 'item_sku' => 'CAF-M', 'item_price' => '640,00', 'item_quantity' => '2']),
    ]), 'Windows-1252', 'UTF-8');
    Storage::disk('local')->put('imports/a.csv', $content);

    ImportOrders::start($user->id, 'imports/a.csv');
    Storage::disk('local')->put('imports/b.csv', $content);
    $second = ImportOrders::start($user->id, 'imports/b.csv');

    expect($second->fresh()->result)->toMatchArray(['created' => 0, 'updated' => 1]);

    $order = Order::sole();
    expect($order->tags)->toBe(['Import #5001'])
        ->and($order->number)->not->toBe(5001)
        ->and($order->placed_at->format('Y-m-d H:i'))->toBe('2026-12-07 14:30')
        ->and($order->subtotal)->toBe(150000)
        ->and($order->shipping_total)->toBe(3000)
        ->and($order->total)->toBe(153000)
        ->and($order->phone)->toBe('0624094176')
        ->and($order->shipping_address['city'])->toBe('Tanger')
        ->and($order->items()->count())->toBe(2)
        ->and($order->items()->where('sku', 'CAF-M')->value('variant_id'))->toBe($variant->id)
        ->and($order->items()->where('title', 'Caftan brodé')->exists())->toBeTrue()
        ->and($variant->fresh()->stock)->toBe(5);

    $customer = Customer::where('email', 'imane@exemple.ma')->sole();
    expect($customer->orders_count)->toBe(1)
        ->and($customer->total_spent)->toBe(153000)
        ->and($customer->password)->toBeNull()
        ->and($customer->defaultAddress->city)->toBe('Tanger');
});

test('an order row with a bad e-mail or amount is skipped', function () {
    $user = staff(['orders']);
    $header = implode(',', ImportOrders::COLUMNS);
    $row = fn ($n, $email, $price) => implode(',', array_map(fn ($key) => ['number' => "#$n", 'email' => $email, 'item_title' => 'Article', 'item_price' => $price, 'item_quantity' => '1'][$key] ?? '', array_keys(ImportOrders::COLUMNS)));
    Storage::disk('local')->put('imports/c.csv', implode("\n", [$header, $row(1, 'pas-un-email', '10'), $row(2, 'ok@exemple.ma', 'dix'), $row(3, 'ok@exemple.ma', '10')]));

    $task = ImportOrders::start($user->id, 'imports/c.csv')->fresh();

    expect($task->result)->toMatchArray(['created' => 1, 'errors' => 2, 'skipped' => ['1', '2']])
        ->and(Order::count())->toBe(1);
});

test('customers export and import round-trip through Excel', function () {
    $user = staff(['customers']);
    $lina = Customer::create(['email' => 'lina@exemple.ma', 'first_name' => 'Lina', 'last_name' => 'S', 'phone' => '0692896288', 'tags' => ['VIP'], 'accepts_marketing' => true]);
    $lina->addresses()->create(['first_name' => 'Lina', 'last_name' => 'S', 'phone' => '0692896288', 'address1' => '5 av. Hassan II', 'city' => 'Casablanca', 'country' => 'MA', 'is_default' => true]);

    $export = ExportCustomers::start($user->id)->fresh();
    $bytes = Storage::disk('local')->get($export->file_path);
    Customer::query()->delete();

    Livewire::actingAs($user)->test(CustomersIndex::class)
        ->set('importFile', UploadedFile::fake()->createWithContent('clients.xlsx', $bytes))
        ->call('import')
        ->assertHasNoErrors();

    $imported = Customer::where('email', 'lina@exemple.ma')->sole();
    expect($imported->first_name)->toBe('Lina')
        ->and($imported->phone)->toBe('0692896288')
        ->and($imported->tags)->toBe(['VIP'])
        ->and($imported->accepts_marketing)->toBeTrue()
        ->and($imported->password)->toBeNull()
        ->and($imported->defaultAddress->city)->toBe('Casablanca');
});

test('customer import updates by e-mail and keeps values of empty cells', function () {
    $user = staff(['customers']);
    Customer::create(['email' => 'adam@exemple.ma', 'first_name' => 'Adam', 'last_name' => 'Bouzid', 'note' => 'Fidèle']);
    Storage::disk('local')->put('imports/d.csv', implode("\n", [
        implode(',', ImportCustomers::COLUMNS),
        'Adam,,ADAM@exemple.ma,680274382,,,,,,non,,,,,,',
        'Nouveau,Client,nouveau@exemple.ma,,,,,,,,,,,,,',
        'X,Y,pas-un-email,,,,,,,,,,,,,',
    ]));

    $task = ImportCustomers::start($user->id, 'imports/d.csv')->fresh();

    expect($task->result)->toMatchArray(['created' => 1, 'updated' => 1, 'errors' => 1]);
    $adam = Customer::where('email', 'adam@exemple.ma')->sole();
    expect($adam->last_name)->toBe('Bouzid')
        ->and($adam->note)->toBe('Fidèle')
        ->and($adam->phone)->toBe('0680274382');
});

test('imports need their permission and a real CSV or Excel file', function () {
    Livewire::actingAs(staff(['products']))->test(OrdersIndex::class)->assertForbidden();

    $user = staff(['customers']);
    Livewire::actingAs($user)->test(CustomersIndex::class)
        ->set('importFile', UploadedFile::fake()->createWithContent('clients.xlsx', 'pas un fichier excel'))
        ->call('import')
        ->assertHasErrors('importFile');

    expect(BackgroundTask::count())->toBe(0);
});

test('import templates are Excel files, behind each permission', function () {
    $this->actingAs(staff(['orders']))->get(route('admin.orders.import-template'))->assertOk()->assertDownload('modele-commandes.xlsx');
    $this->actingAs(staff(['orders']))->get(route('admin.customers.import-template'))->assertForbidden();
    $this->actingAs(staff(['products']))->get(route('admin.products.import-template'))->assertOk();
});

test('text cells are written as text', function () {
    expect((string) new Text('0612'))->toBe('0612')->and(Text::of(null))->toBe('');
});
