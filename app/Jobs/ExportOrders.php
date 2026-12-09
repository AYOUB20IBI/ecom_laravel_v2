<?php

namespace App\Jobs;

use App\Models\Order;
use App\Models\OrderItem;
use App\Support\Money;
use App\Support\Spreadsheet\Text;

/**
 * Orders export, same columns as the import.
 * - Excel: sheet « Commandes » (one row per order) + sheet « Articles » (one row per item, with its order number).
 * - CSV (one table): one row per item, order details repeated, amounts on the order's first row.
 */
class ExportOrders extends CsvExport
{
    public static function type(): string
    {
        return 'commandes';
    }

    public static function taskType(): string
    {
        return 'orders.export';
    }

    public static function label(): string
    {
        return 'Export des commandes';
    }

    protected function sheetName(): string
    {
        return ImportOrders::ORDERS_SHEET;
    }

    protected function total(): ?int
    {
        $items = OrderItem::whereIn('order_id', $this->query()->select('id'))->count();

        return $this->isXlsx()
            ? $this->query()->count() + $items
            : $items + $this->query()->doesntHave('items')->count();
    }

    protected function header(): array
    {
        return $this->isXlsx()
            ? [...array_values(ImportOrders::orderColumns()), ImportOrders::ITEMS_COUNT, ...$this->metafields()->headers('order')]
            : [...array_values(ImportOrders::COLUMNS), ...$this->metafields()->headers('order')];
    }

    protected function rows(callable $write): void
    {
        $xlsx = $this->isXlsx();

        $this->query()->with('items')->orderBy('id')->chunk(300, function ($orders) use ($write, $xlsx) {
            $values = $this->metafields()->values('order', $orders->pluck('id'));

            foreach ($orders as $order) {
                $base = $this->orderRow($order);

                if ($xlsx) {
                    $write([...array_map(fn ($key) => $base[$key], array_keys(ImportOrders::orderColumns())), (int) $order->items->sum('quantity'), ...$this->metafields()->cells('order', $values, $order->id)]);

                    continue;
                }

                $items = $order->items->isEmpty() ? [null] : $order->items->all();
                foreach (array_values($items) as $i => $item) {
                    $row = $base + $this->itemRow($item);
                    if ($i > 0) { // amounts once per order: a sum of « Total » in Excel stays right
                        foreach (ImportOrders::ORDER_AMOUNTS as $key) {
                            $row[$key] = '';
                        }
                    }

                    $write([...array_map(fn ($key) => $row[$key], array_keys(ImportOrders::COLUMNS)), ...$this->metafields()->cells('order', $values, $order->id, blank: $i > 0)]);
                }
            }
        });
    }

    protected function extraSheets(): array
    {
        return [ImportOrders::ITEMS_SHEET => [ImportOrders::ITEMS_HEADER, function (callable $write) {
            $this->query()->with('items')->orderBy('id')->chunk(300, function ($orders) use ($write) {
                foreach ($orders as $order) {
                    $a = $order->shipping_address ?? [];
                    $client = trim(($a['first_name'] ?? '').' '.($a['last_name'] ?? ''));
                    foreach ($order->items as $item) {
                        $row = $this->itemRow($item);
                        $write([
                            $order->name(),
                            $order->placed_at,
                            $client,
                            $row['item_title'],
                            $row['item_variant'],
                            $row['item_sku'],
                            $row['item_quantity'],
                            $row['item_price'],
                            Money::toDecimal($item->total),
                        ]);
                    }
                }
            });
        }]];
    }

    /** @return array<string, mixed> order columns, by key */
    private function orderRow(Order $order): array
    {
        $a = $order->shipping_address ?? [];

        return [
            'number' => $order->name(),
            'date' => $order->placed_at,
            'first_name' => $a['first_name'] ?? '',
            'last_name' => $a['last_name'] ?? '',
            'email' => $order->email,
            'phone' => Text::of($order->phone),
            'financial_status' => $order->financial_status->label(),
            'fulfillment_status' => $order->fulfillment_status->label(),
            'subtotal' => Money::toDecimal($order->subtotal),
            'discount_code' => Text::of($order->discount_code),
            'discount_total' => Money::toDecimal($order->discount_total),
            'shipping_title' => (string) $order->shipping_title,
            'shipping_total' => Money::toDecimal($order->shipping_total),
            'tax_total' => Money::toDecimal($order->tax_total),
            'total' => Money::toDecimal($order->total),
            'refunded_total' => Money::toDecimal($order->refunded_total),
            'cancelled' => $order->isCancelled() ? 'oui' : 'non',
            'tracking_number' => Text::of($order->tracking_number),
            'tracking_url' => (string) $order->tracking_url,
            'address1' => $a['address1'] ?? '',
            'address2' => $a['address2'] ?? '',
            'city' => $a['city'] ?? '',
            'zip' => Text::of($a['zip'] ?? ''),
            'country' => $a['country'] ?? '',
            'customer_note' => (string) $order->customer_note,
        ];
    }

    /** @return array<string, mixed> item columns, by key (empty for an order without items) */
    private function itemRow(?OrderItem $item): array
    {
        return [
            'item_title' => $item?->title ?? '',
            'item_variant' => $item?->variant_title ?? '',
            'item_sku' => Text::of($item?->sku),
            'item_quantity' => $item?->quantity ?? '',
            'item_price' => $item ? Money::toDecimal($item->price) : '',
        ];
    }

    private function query()
    {
        $ids = array_map('intval', $this->filters['ids'] ?? []);

        return Order::query()->when($ids, fn ($q) => $q->whereIn('id', $ids));
    }
}
