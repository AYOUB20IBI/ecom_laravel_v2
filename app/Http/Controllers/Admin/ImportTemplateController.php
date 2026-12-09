<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\ImportBlogPosts;
use App\Jobs\ImportCollections;
use App\Jobs\ImportCustomers;
use App\Jobs\ImportOrders;
use App\Jobs\ImportPages;
use App\Jobs\ImportProducts;
use App\Support\Spreadsheet\MetafieldColumns;
use App\Support\Spreadsheet\Text;
use App\Support\Spreadsheet\XlsxWriter;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Example files for the imports, as Excel (.xlsx). Each route sits in its permission group. */
class ImportTemplateController extends Controller
{
    public function products(): BinaryFileResponse
    {
        return $this->sheet('modele-produits', 'Produits', $this->withMetafields(ImportProducts::COLUMNS, 'product', 'variant'), [
            ['t-shirt-basique', 'T-shirt basique', '<p>Coton bio</p>', 'active', 'Ma marque', 'T-shirt', 'été, coton', 'Taille', 'S', '', '', '', '', new Text('TSB-S'), '', '149.00', '199.00', '60.00', 10, 200, '', 'https://exemple.com/images/t-shirt.jpg', 1, 'T-shirt basique en coton bio', 'T-shirt en coton bio, coupe droite, livré partout au Maroc.'],
            ['t-shirt-basique', '', '', '', '', '', '', 'Taille', 'M', '', '', '', '', new Text('TSB-M'), '', '149.00', '199.00', '60.00', 8, 210, '', '', '', '', ''],
        ]);
    }

    public function collections(): BinaryFileResponse
    {
        return $this->sheet('modele-collections', 'Collections', $this->withMetafields(ImportCollections::COLUMNS, 'collection'), [
            ['ete', 'Été', '<p>Notre sélection d\'été</p>', 'manual', 'manual', 'true', 'Collection d\'été', 'Vêtements légers pour l\'été.', 'all', '', 't-shirt-basique, short-lin'],
            ['petits-prix', 'Petits prix', '', 'automatic', 'price_asc', 'true', '', '', 'all', 'price|less_than|100.00; tag|equals|soldes', ''],
        ]);
    }

    public function pages(): BinaryFileResponse
    {
        return $this->sheet('modele-pages', 'Pages', ImportPages::COLUMNS, [
            ['livraison', 'Livraison', '<p>Livraison en 48 h partout au Maroc.</p>', 'true', 'Livraison partout au Maroc', 'Délais, prix et suivi de la livraison de vos commandes.'],
        ]);
    }

    public function blogPosts(): BinaryFileResponse
    {
        return $this->sheet('modele-articles', 'Articles', ImportBlogPosts::COLUMNS, [
            ['choisir-son-caftan', 'Bien choisir son caftan', 'Nos conseils pour trouver la bonne coupe.', '<p>Le caftan…</p>', 'published', now()->format('Y-m-d H:i'), 'conseils, caftan', 'Comment choisir son caftan', 'Coupe, tissu, broderies : nos conseils pour choisir un caftan.'],
        ]);
    }

    public function orders(): BinaryFileResponse
    {
        $order = [
            'number' => '#1001', 'date' => now()->subDay()->setTime(14, 30), 'first_name' => 'Karim', 'last_name' => 'Tazi',
            'email' => 'client@exemple.ma', 'phone' => new Text('0612345678'), 'financial_status' => 'Payée', 'fulfillment_status' => 'Traitée',
            'subtotal' => '1080.00', 'discount_code' => '', 'discount_total' => '0.00', 'shipping_title' => 'Livraison standard',
            'shipping_total' => '0.00', 'tax_total' => '180.00', 'total' => '1080.00', 'refunded_total' => '0.00', 'cancelled' => 'non',
            'tracking_number' => '', 'tracking_url' => '', 'address1' => '12 rue Atlas', 'address2' => '', 'city' => 'Fès',
            'zip' => new Text('30000'), 'country' => 'MA', 'customer_note' => '',
        ];
        $items = [
            ['item_title' => 'Caftan brodé', 'item_variant' => 'M / Bleu', 'item_sku' => new Text('CAF-M-B'), 'item_quantity' => 1, 'item_price' => '640.00'],
            ['item_title' => 'Babouches', 'item_variant' => '40', 'item_sku' => new Text('BAB-40'), 'item_quantity' => 2, 'item_price' => '220.00'],
        ];
        // Two sheets, like the export: the order, then its items joined by « Commande ».
        $orderRow = [...array_map(fn ($key) => $order[$key], array_keys(ImportOrders::orderColumns())), 3];
        $itemRows = array_map(fn ($item) => [
            $order['number'], $order['date'], 'Karim Tazi', $item['item_title'], $item['item_variant'], $item['item_sku'],
            $item['item_quantity'], $item['item_price'], number_format($item['item_quantity'] * (float) $item['item_price'], 2, '.', ''),
        ], $items);

        return $this->sheets('modele-commandes', [
            ImportOrders::ORDERS_SHEET => [$this->withMetafields([...array_values(ImportOrders::orderColumns()), ImportOrders::ITEMS_COUNT], 'order'), [$orderRow]],
            ImportOrders::ITEMS_SHEET => [ImportOrders::ITEMS_HEADER, $itemRows],
        ]);
    }

    public function customers(): BinaryFileResponse
    {
        return $this->sheet('modele-clients', 'Clients', $this->withMetafields(array_values(ImportCustomers::COLUMNS), 'customer'), [
            ['Lina', 'Squalli', 'lina@exemple.ma', new Text('0692896288'), '5 avenue Hassan II', 'Appt 3', 'Casablanca', new Text('20000'), 'MA', 'oui', 'VIP', '', '', '', '', ''],
        ]);
    }

    /** Adds a column per champ méta definition: « Matière (product.metafields.custom.matiere) ». */
    private function withMetafields(array $header, string ...$owners): array
    {
        $columns = new MetafieldColumns;
        foreach ($owners as $owner) {
            $header = [...$header, ...$columns->headers($owner)];
        }

        return $header;
    }

    private function sheet(string $file, string $sheetName, array $header, array $rows): BinaryFileResponse
    {
        return $this->sheets($file, [$sheetName => [$header, $rows]]);
    }

    /** @param  array<string, array{0: list<string>, 1: list<list<mixed>>}>  $sheets  name => [header, rows] */
    private function sheets(string $file, array $sheets): BinaryFileResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'tpl');
        $writer = null;
        foreach ($sheets as $name => [$header, $rows]) {
            $writer ? $writer->addSheet($name) : $writer = new XlsxWriter($path, $name);
            $writer->header(array_values($header));
            foreach ($rows as $row) {
                $writer->row($row);
            }
        }
        $writer->close();

        return response()->download($path, $file.'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }
}
