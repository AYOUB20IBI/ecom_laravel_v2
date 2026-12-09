<?php

namespace App\Jobs;

use App\Enums\FinancialStatus;
use App\Enums\FulfillmentStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Support\Money;
use App\Support\Spreadsheet\SheetReader;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Orders import (queue), same file as the export:
 * - Excel with a sheet « Commandes » (one row per order) and a sheet « Articles » (one row per item,
 *   joined to its order by « Commande »);
 * - or one table (CSV, older exports): one row per item, rows sharing « Commande ».
 *
 * - An order of this store (same number and e-mail) is updated: payment, fulfillment, tracking.
 * - Otherwise it is a past order from another store: created with a new number, the original
 *   one kept in a tag (« Import #1001 ») so a second import updates it instead of duplicating.
 *   Amounts come from the file (history), stock is not touched, the customer is found or created.
 */
class ImportOrders extends CsvImport
{
    /** Items next to the order number (readable in Excel); order amounts are on the order's first row only. */
    public const COLUMNS = [
        'number' => 'Commande',
        'date' => 'Date',
        'item_title' => 'Article',
        'item_variant' => 'Variante',
        'item_sku' => 'SKU',
        'item_quantity' => 'Quantité',
        'item_price' => 'Prix',
        'first_name' => 'Prénom',
        'last_name' => 'Nom',
        'email' => 'E-mail',
        'phone' => 'Téléphone',
        'financial_status' => 'Paiement',
        'fulfillment_status' => 'Traitement',
        'subtotal' => 'Sous-total',
        'discount_code' => 'Code promo',
        'discount_total' => 'Remise',
        'shipping_title' => 'Mode de livraison',
        'shipping_total' => 'Livraison',
        'tax_total' => 'TVA',
        'total' => 'Total',
        'refunded_total' => 'Remboursé',
        'cancelled' => 'Annulée',
        'tracking_number' => 'N° de suivi',
        'tracking_url' => 'Lien de suivi',
        'address1' => 'Adresse',
        'address2' => 'Complément',
        'city' => 'Ville',
        'zip' => 'Code postal',
        'country' => 'Pays',
        'customer_note' => 'Note client',
    ];

    /** Excel export: sheet of orders, sheet of their items. */
    public const ORDERS_SHEET = 'Commandes';

    public const ITEMS_SHEET = 'Articles';

    /** Last column of the « Commandes » sheet (number of items), read for nothing. */
    public const ITEMS_COUNT = 'Articles';

    /** « Articles » sheet. Date, Client and Total ligne are for reading; the import uses the others. */
    public const ITEMS_HEADER = ['Commande', 'Date', 'Client', 'Article', 'Variante', 'SKU', 'Quantité', 'Prix', 'Total ligne'];

    /** Columns written on the first row of an order only (so a sum in Excel is right). */
    public const ORDER_AMOUNTS = ['subtotal', 'discount_total', 'shipping_total', 'tax_total', 'total', 'refunded_total'];

    public const MAX_ITEMS = 200;

    public static function taskType(): string
    {
        return 'orders.import';
    }

    public static function label(): string
    {
        return 'Import des commandes';
    }

    protected function logAction(): string
    {
        return 'order.imported';
    }

    protected function columns(): array
    {
        return self::COLUMNS;
    }

    protected function groupKey(array $row): string
    {
        return preg_replace('/\D/', '', $row['number'] ?? '') ?? '';
    }

    /** Order columns only (the « Commandes » sheet). */
    public static function orderColumns(): array
    {
        return array_filter(self::COLUMNS, fn ($key) => ! str_starts_with($key, 'item_'), ARRAY_FILTER_USE_KEY);
    }

    /** Two sheets: the order row first, then its items (only their item columns). */
    protected function groups(): array
    {
        $sheets = array_map('mb_strtolower', SheetReader::sheetNames($this->file()));
        if (count($sheets) < 2 || ! in_array(mb_strtolower(self::ITEMS_SHEET), $sheets, true)) {
            return parent::groups();
        }

        $orders = in_array(mb_strtolower(self::ORDERS_SHEET), $sheets, true) ? self::ORDERS_SHEET : null;
        $groups = [];
        foreach ($this->records($orders) as $row) {
            if (($key = $this->groupKey($row)) !== '') {
                $groups[$key] ??= [array_filter($row, fn ($k) => ! str_starts_with($k, 'item_'), ARRAY_FILTER_USE_KEY)];
            }
        }
        foreach ($this->records(self::ITEMS_SHEET) as $row) {
            if (($key = $this->groupKey($row)) !== '') {
                $groups[$key][] = ['number' => $row['number'], ...array_filter($row, fn ($k) => str_starts_with($k, 'item_'), ARRAY_FILTER_USE_KEY)];
            }
        }

        return $groups;
    }

    protected function importItem(string $handle, array $rows): bool
    {
        // Order fields: from the first row that has them (amounts are on one row, rows may be sorted).
        $first = $rows[0];
        foreach ($rows as $row) {
            foreach ($row as $key => $value) {
                if (! str_starts_with($key, 'item_') && ($first[$key] ?? '') === '' && $value !== '') {
                    $first[$key] = $value;
                }
            }
        }
        $number = (int) $handle;
        $email = Str::lower(trim($first['email'] ?? ''));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
            throw new InvalidArgumentException('e-mail invalide');
        }

        $existing = Order::where('number', $number)->where('email', $email)->first()
            ?? Order::where('email', $email)->whereJsonContains('tags', 'Import #'.$number)->first();

        if ($existing) {
            $this->update($existing, $first);
            $this->metafields()->import('order', $existing->id, $first);

            return false;
        }

        $order = $this->create($number, $email, $first, $rows);
        $this->metafields()->import('order', $order->id, $first);

        return true;
    }

    /** Statuses and tracking only: amounts and items of an existing order never change here. */
    private function update(Order $order, array $row): void
    {
        $changes = array_filter([
            'financial_status' => self::financial($row['financial_status'] ?? ''),
            'fulfillment_status' => self::fulfillment($row['fulfillment_status'] ?? ''),
            'tracking_number' => Str::limit($row['tracking_number'] ?? '', 100, '') ?: null,
            'tracking_url' => self::url($row['tracking_url'] ?? ''),
        ], fn ($v) => $v !== null);

        $order->fill($changes);
        if ($order->isDirty()) {
            $order->save();
            $order->addEvent('comment', 'Commande mise à jour par import.');
        }
    }

    private function create(int $number, string $email, array $first, array $rows): Order
    {
        $items = [];
        foreach (array_slice($rows, 0, self::MAX_ITEMS) as $row) {
            $title = Str::limit(strip_tags($row['item_title'] ?? ''), 190, '');
            $sku = Str::limit($row['item_sku'] ?? '', 80, '') ?: null;
            if ($title === '' && $sku === null) {
                continue;
            }
            $variant = $sku ? ProductVariant::with('product')->where('sku', $sku)->first() : null;
            $quantity = (int) ($row['item_quantity'] ?? 1);
            if ($quantity < 1 || $quantity > 10000) {
                throw new InvalidArgumentException('quantité invalide');
            }
            $price = self::money($row['item_price'] ?? '');

            $items[] = [
                'variant_id' => $variant?->id,
                'product_id' => $variant?->product_id,
                'title' => $title ?: ($variant?->product?->title ?? $sku),
                'variant_title' => Str::limit($row['item_variant'] ?? '', 120, '') ?: null,
                'sku' => $sku,
                'price' => $price,
                'quantity' => $quantity,
                'total' => $price * $quantity,
            ];
        }
        if (! $items) {
            throw new InvalidArgumentException('aucun article');
        }

        $customer = $this->customer($email, $first);
        $subtotal = array_sum(array_column($items, 'total'));
        $discount = self::money($first['discount_total'] ?? '');
        $shipping = self::money($first['shipping_total'] ?? '');
        $total = ($first['total'] ?? '') !== '' ? self::money($first['total']) : max(0, $subtotal - $discount + $shipping);
        $placedAt = ($date = SheetReader::date($first['date'] ?? '')) ? Carbon::parse($date) : now();
        $cancelled = in_array(Str::lower($first['cancelled'] ?? ''), ['oui', 'yes', 'true', '1'], true);

        $order = Order::create([
            'customer_id' => $customer->id,
            'email' => $email,
            'phone' => self::phone($first['phone'] ?? ''),
            'financial_status' => self::financial($first['financial_status'] ?? '') ?? FinancialStatus::Pending,
            'fulfillment_status' => self::fulfillment($first['fulfillment_status'] ?? '') ?? FulfillmentStatus::Unfulfilled,
            'confirmation_status' => null, // history from another store: nothing to confirm
            'subtotal' => $subtotal,
            'discount_code' => Str::limit($first['discount_code'] ?? '', 40, '') ?: null,
            'discount_total' => $discount,
            'shipping_title' => Str::limit($first['shipping_title'] ?? '', 120, '') ?: 'Livraison',
            'shipping_total' => $shipping,
            'tax_total' => self::money($first['tax_total'] ?? ''),
            'total' => $total,
            'refunded_total' => min($total, self::money($first['refunded_total'] ?? '')),
            'shipping_address' => [
                'first_name' => Str::limit($first['first_name'] ?? '', 80, ''),
                'last_name' => Str::limit($first['last_name'] ?? '', 80, ''),
                'phone' => self::phone($first['phone'] ?? '') ?? '',
                'address1' => Str::limit($first['address1'] ?? '', 190, ''),
                'address2' => Str::limit($first['address2'] ?? '', 190, ''),
                'city' => Str::limit($first['city'] ?? '', 120, ''),
                'zip' => Str::limit($first['zip'] ?? '', 20, ''),
                'country' => self::country($first['country'] ?? ''),
            ],
            'customer_note' => Str::limit(strip_tags($first['customer_note'] ?? ''), 2000, '') ?: null,
            'tags' => ['Import #'.$number],
            'tracking_number' => Str::limit($first['tracking_number'] ?? '', 100, '') ?: null,
            'tracking_url' => self::url($first['tracking_url'] ?? ''),
            'cancelled_at' => $cancelled ? $placedAt : null,
            'cancel_reason' => $cancelled ? 'Commande importée annulée' : null,
            'placed_at' => $placedAt,
        ]);

        $order->items()->createMany($items);
        $order->addEvent('placed', 'Commande importée (n° d\'origine #'.$number.').');
        $customer->refreshStats();

        return $order;
    }

    private function customer(string $email, array $row): Customer
    {
        $customer = Customer::firstOrCreate(['email' => $email], [
            'first_name' => Str::limit($row['first_name'] ?? '', 80, ''),
            'last_name' => Str::limit($row['last_name'] ?? '', 80, ''),
            'phone' => self::phone($row['phone'] ?? ''),
        ]);

        if (! $customer->addresses()->exists() && ($row['address1'] ?? '') !== '' && ($row['city'] ?? '') !== '') {
            $customer->addresses()->create([
                'first_name' => $customer->first_name,
                'last_name' => $customer->last_name,
                'phone' => self::phone($row['phone'] ?? '') ?? '',
                'address1' => Str::limit($row['address1'], 190, ''),
                'address2' => Str::limit($row['address2'] ?? '', 190, '') ?: null,
                'city' => Str::limit($row['city'], 120, ''),
                'zip' => Str::limit($row['zip'] ?? '', 20, '') ?: null,
                'country' => self::country($row['country'] ?? ''),
                'is_default' => true,
            ]);
        }

        return $customer;
    }

    private static function money(string $value): int
    {
        $value = trim($value);
        if ($value === '') {
            return 0;
        }
        if (preg_match('/^\d+\.\d{3,}$/', $value)) { // Excel float « 1079.9999999 »
            $value = number_format(round((float) $value, 2), 2, '.', '');
        }
        if (! preg_match('/^-?\d{1,3}([\s\x{00A0}\x{202F}]?\d{3})*([.,]\d{1,2})?$|^-?\d+([.,]\d{1,2})?$/u', $value)) {
            throw new InvalidArgumentException('montant invalide « '.$value.' »');
        }
        $cents = Money::toCents($value);
        if ($cents < 0 || $cents > 99_999_999_99) {
            throw new InvalidArgumentException('montant invalide');
        }

        return $cents;
    }

    private static function financial(string $value): ?FinancialStatus
    {
        $value = Str::lower(trim($value));
        foreach (FinancialStatus::cases() as $case) {
            if ($value === $case->value || $value === Str::lower($case->label())) {
                return $case;
            }
        }

        return null;
    }

    private static function fulfillment(string $value): ?FulfillmentStatus
    {
        $value = Str::lower(trim($value));
        foreach (FulfillmentStatus::cases() as $case) {
            if ($value === $case->value || $value === Str::lower($case->label())) {
                return $case;
            }
        }

        return null;
    }

    public static function phone(string $value): ?string
    {
        $value = trim($value);
        // Excel turned « 0612345678 » into 612345678: give the leading zero back.
        if (preg_match('/^[5-7]\d{8}$/', $value)) {
            $value = '0'.$value;
        }

        return preg_match('/^[0-9+().\s-]{6,30}$/', $value) ? $value : null;
    }

    public static function country(string $value): string
    {
        $value = Str::upper(trim($value));

        return preg_match('/^[A-Z]{2}$/', $value) ? $value : 'MA';
    }

    private static function url(string $value): ?string
    {
        $value = trim($value);

        return $value !== '' && mb_strlen($value) <= 255 && preg_match('#^https?://#i', $value) && filter_var($value, FILTER_VALIDATE_URL) ? $value : null;
    }
}
