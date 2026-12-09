<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\Order;
use App\Models\ProductVariant;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Sales figures for Accueil and Analyse. Sales = total − refunded, cancelled orders excluded.
 * All money returned as integer cents.
 */
class SalesStats
{
    public const PERIODS = ['today' => "Aujourd'hui", '7' => '7 derniers jours', '30' => '30 derniers jours', '90' => '90 derniers jours'];

    public CarbonInterface $from;

    public CarbonInterface $to;

    public CarbonInterface $prevFrom;

    public CarbonInterface $prevTo;

    public string $bucket; // hour | day

    /** Custom range: pass $from / $to (validated by DateRange::parse). */
    public function __construct(public string $period = '30', ?CarbonInterface $from = null, ?CarbonInterface $to = null)
    {
        if ($from && $to) {
            $this->period = 'custom';
            $this->from = $from->startOfDay();
            $this->to = $to->isToday() ? now() : $to->endOfDay();
            $days = (int) $this->from->diffInDays($to->startOfDay()) + 1;
            $this->prevFrom = $this->from->subDays($days);
            $this->prevTo = $this->from->subSecond();
            $this->bucket = $days === 1 ? 'hour' : 'day';

            return;
        }

        if (! array_key_exists($period, self::PERIODS)) {
            $this->period = '30';
        }

        $this->to = now();
        if ($this->period === 'today') {
            $this->from = today();
            $this->prevFrom = today()->subDay();
            $this->prevTo = now()->subDay();
            $this->bucket = 'hour';
        } else {
            $days = (int) $this->period;
            $this->from = today()->subDays($days - 1);
            $this->prevFrom = $this->from->copy()->subDays($days);
            $this->prevTo = $this->from->copy()->subSecond();
            $this->bucket = 'day';
        }
    }

    /** @return array{sales:int, orders:int, average:int, customers:int} */
    public function summary(?CarbonInterface $from = null, ?CarbonInterface $to = null): array
    {
        $from ??= $this->from;
        $to ??= $this->to;

        $row = Order::query()->counted()->whereBetween('placed_at', [$from, $to])
            ->selectRaw('COUNT(*) as c, COALESCE(SUM(total - refunded_total), 0) as s')->first();

        $orders = (int) $row->c;
        $sales = Money::toCents((string) $row->s);

        return [
            'sales' => $sales,
            'orders' => $orders,
            'average' => $orders > 0 ? intdiv($sales, $orders) : 0,
            'customers' => Customer::query()->whereBetween('created_at', [$from, $to])->count(),
        ];
    }

    /** Current + previous period with % change (null when the previous value is 0). */
    public function comparison(): array
    {
        $current = $this->summary();
        $previous = $this->summary($this->prevFrom, $this->prevTo);

        $out = [];
        foreach ($current as $key => $value) {
            $out[$key] = [
                'value' => $value,
                'change' => $previous[$key] > 0 ? (int) round(($value - $previous[$key]) * 100 / $previous[$key]) : null,
            ];
        }

        return $out;
    }

    /**
     * One row per hour / day (gaps filled with 0), with the matching bucket of the previous period.
     *
     * @return list<array{label:string, full:string, sales:int, orders:int, prev_full:string, prev_sales:int, prev_orders:int}>
     */
    public function series(): array
    {
        $current = $this->buckets($this->from, $this->bucket === 'hour' ? $this->from->setTime(23, 0) : $this->to->startOfDay(), $this->to);
        $length = count($current);
        $prevEnd = $this->bucket === 'hour'
            ? $this->prevFrom->copy()->setTime(23, 0)
            : $this->prevFrom->copy()->addDays($length - 1);
        $previous = $this->buckets($this->prevFrom, $prevEnd, $this->prevTo);

        foreach ($current as $i => $point) {
            $current[$i]['prev_full'] = $previous[$i]['full'] ?? '';
            $current[$i]['prev_sales'] = $previous[$i]['sales'] ?? 0;
            $current[$i]['prev_orders'] = $previous[$i]['orders'] ?? 0;
        }

        return $current;
    }

    /** @return list<array{label:string, full:string, sales:int, orders:int}> */
    private function buckets(CarbonInterface $from, CarbonInterface $end, CarbonInterface $until): array
    {
        $format = $this->bucket === 'hour' ? '%Y-%m-%d %H:00' : '%Y-%m-%d';

        $rows = Order::query()->counted()->whereBetween('placed_at', [$from, $until])
            ->selectRaw("DATE_FORMAT(placed_at, '{$format}') as k, COUNT(*) as c, COALESCE(SUM(total - refunded_total), 0) as s")
            ->groupBy('k')->get()->keyBy('k');

        $points = [];
        $cursor = $from->copy();
        while ($cursor->lte($end)) {
            $key = $this->bucket === 'hour' ? $cursor->format('Y-m-d H:00') : $cursor->format('Y-m-d');
            $row = $rows->get($key);
            $points[] = [
                'label' => $this->bucket === 'hour' ? $cursor->format('H\h') : $cursor->translatedFormat('j M'),
                'full' => $this->bucket === 'hour' ? $cursor->translatedFormat('j M').', '.$cursor->format('H:00') : $cursor->translatedFormat('l j F'),
                'sales' => $row ? Money::toCents((string) $row->s) : 0,
                'orders' => $row ? (int) $row->c : 0,
            ];
            $cursor = $this->bucket === 'hour' ? $cursor->addHour() : $cursor->addDay();
        }

        return $points;
    }

    /** @return list<object{title:string, product_id:?int, quantity:int, sales:int}> */
    public function topProducts(int $limit = 5): array
    {
        return DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereNull('orders.cancelled_at')
            ->whereBetween('orders.placed_at', [$this->from, $this->to])
            ->groupBy('order_items.product_id', 'order_items.title')
            ->selectRaw('order_items.product_id, order_items.title, SUM(order_items.quantity - order_items.refunded_quantity) as quantity, SUM(order_items.total) as sales')
            ->orderByDesc('quantity')
            ->limit($limit)
            ->get()
            ->map(fn ($r) => (object) ['title' => $r->title, 'product_id' => $r->product_id, 'quantity' => (int) $r->quantity, 'sales' => Money::toCents((string) $r->sales)])
            ->all();
    }

    /** @return list<object{title:string, quantity:int, sales:int}> */
    public function byCollection(int $limit = 10): array
    {
        return DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('collection_product', 'collection_product.product_id', '=', 'order_items.product_id')
            ->join('collections', 'collections.id', '=', 'collection_product.collection_id')
            ->whereNull('orders.cancelled_at')
            ->whereBetween('orders.placed_at', [$this->from, $this->to])
            ->groupBy('collections.id', 'collections.title')
            ->selectRaw('collections.title, SUM(order_items.quantity - order_items.refunded_quantity) as quantity, SUM(order_items.total) as sales')
            ->orderByDesc('sales')
            ->limit($limit)
            ->get()
            ->map(fn ($r) => (object) ['title' => $r->title, 'quantity' => (int) $r->quantity, 'sales' => Money::toCents((string) $r->sales)])
            ->all();
    }

    /** @return list<object{code:string, orders:int, discount:int, sales:int}> */
    public function byDiscount(int $limit = 10): array
    {
        return Order::query()->toBase()
            ->whereNull('cancelled_at')->whereNotNull('discount_code')
            ->whereBetween('placed_at', [$this->from, $this->to])
            ->groupBy('discount_code')
            ->selectRaw('discount_code as code, COUNT(*) as orders, SUM(discount_total) as discount, SUM(total - refunded_total) as sales')
            ->orderByDesc('orders')
            ->limit($limit)
            ->get()
            ->map(fn ($r) => (object) ['code' => $r->code, 'orders' => (int) $r->orders, 'discount' => Money::toCents((string) $r->discount), 'sales' => Money::toCents((string) $r->sales)])
            ->all();
    }

    /** Tracked variants at or below the threshold, lowest first. */
    public static function lowStock(int $threshold = 5, int $limit = 10)
    {
        return ProductVariant::query()
            ->with('product:id,title')
            ->whereHas('product', fn ($q) => $q->where('status', '!=', 'archived'))
            ->where('track_inventory', true)
            ->where('stock', '<=', $threshold)
            ->orderBy('stock')->orderBy('id')
            ->limit($limit)
            ->get(['id', 'product_id', 'option1', 'option2', 'option3', 'sku', 'stock']);
    }

    public static function outOfStockCount(): int
    {
        return ProductVariant::query()
            ->whereHas('product', fn ($q) => $q->where('status', 'active'))
            ->where('track_inventory', true)->where('continue_selling', false)->where('stock', '<=', 0)
            ->count();
    }
}
