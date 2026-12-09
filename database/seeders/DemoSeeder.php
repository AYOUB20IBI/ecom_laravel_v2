<?php

namespace Database\Seeders;

use App\Actions\AdjustStock;
use App\Actions\CalculateTotals;
use App\Actions\Orders\CancelOrder;
use App\Enums\FinancialStatus;
use App\Enums\FulfillmentStatus;
use App\Enums\ProductStatus;
use App\Models\BlogPost;
use App\Models\Collection;
use App\Models\Customer;
use App\Models\Discount;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Demo data to try the back office (php artisan db:seed --class=DemoSeeder).
 * Not called by DatabaseSeeder: never run it on a production store.
 */
class DemoSeeder extends Seeder
{
    private const PRODUCTS = [
        ['Caftan brodé Fès', 'Caftan', 'Atelier Fès', 89000, ['S', 'M', 'L']],
        ['Djellaba en lin', 'Djellaba', 'Maison Rabat', 54000, ['M', 'L', 'XL']],
        ['Babouches en cuir', 'Chaussures', 'Cuir de Marrakech', 22000, ['38', '40', '42']],
        ['Sac en cuir tressé', 'Accessoire', 'Cuir de Marrakech', 39000, []],
        ['Foulard en soie', 'Accessoire', 'Maison Rabat', 15000, []],
        ['Gandoura brodée', 'Gandoura', 'Atelier Fès', 32000, ['M', 'L']],
    ];

    private const NAMES = [
        ['Yasmine', 'Benali'], ['Omar', 'El Idrissi'], ['Salma', 'Amrani'], ['Karim', 'Tazi'], ['Imane', 'Berrada'],
        ['Mehdi', 'Alaoui'], ['Nadia', 'Chraibi'], ['Hamza', 'Fassi'], ['Khadija', 'Bennani'], ['Youssef', 'Lahlou'],
        ['Sara', 'Ouazzani'], ['Anas', 'Kettani'], ['Meryem', 'Sqalli'], ['Reda', 'Benjelloun'], ['Houda', 'Naciri'],
        ['Ayoub', 'Zniber'], ['Lina', 'Squalli'], ['Ilyas', 'Mernissi'], ['Ghita', 'Cherkaoui'], ['Adam', 'Bouzid'],
    ];

    private const CITIES = ['Casablanca', 'Rabat', 'Marrakech', 'Fès', 'Tanger', 'Agadir', 'Meknès', 'Oujda'];

    public function run(AdjustStock $stock, CalculateTotals $totals): void
    {
        mt_srand(2026);
        $this->call(ShippingSeeder::class);

        $variants = $this->catalog($stock);
        $customers = $this->customers();
        $discounts = $this->discounts();

        for ($n = 0; $n < 70; $n++) {
            $this->order($n, $customers[mt_rand(0, count($customers) - 1)], $variants, $discounts, $stock, $totals);
        }

        foreach ($customers as $customer) {
            $customer->refreshStats();
        }

        $this->blog();
    }

    /** @return list<ProductVariant> */
    private function catalog(AdjustStock $stock): array
    {
        $collection = Collection::firstOrCreate(['slug' => 'tenues-traditionnelles'], [
            'title' => 'Tenues traditionnelles', 'sort_order' => 'manual', 'is_published' => true,
        ]);

        $variants = [];
        foreach (self::PRODUCTS as $i => [$title, $type, $vendor, $price, $sizes]) {
            $product = Product::firstOrCreate(['slug' => Str::slug($title)], [
                'title' => $title, 'description' => '<p>'.$title.', fabriqué à la main au Maroc.</p>',
                'status' => ProductStatus::Active, 'vendor' => $vendor, 'product_type' => $type, 'published_at' => now(),
            ]);

            if ($product->wasRecentlyCreated) {
                if ($sizes) {
                    $product->options()->create(['name' => 'Taille', 'values' => $sizes, 'position' => 1]);
                }
                foreach ($sizes ?: [null] as $pos => $size) {
                    $variant = $product->variants()->create([
                        'option1' => $size, 'sku' => strtoupper(Str::substr(Str::slug($title, ''), 0, 6)).($size ? '-'.$size : ''),
                        'price' => $price, 'compare_at_price' => $i % 2 ? null : (int) ($price * 1.25), 'cost' => intdiv($price, 2),
                        'track_inventory' => true, 'weight_grams' => 600, 'position' => $pos + 1,
                    ]);
                    $stock->set($variant, $i === 4 ? 3 : 40, 'import');
                }
                if ($type !== 'Accessoire') {
                    $collection->products()->syncWithoutDetaching([$product->id => ['position' => $i + 1]]);
                }
            }

            array_push($variants, ...$product->variants()->with('product:id,title')->get()->all());
        }

        return $variants;
    }

    /** @return list<Customer> */
    private function customers(): array
    {
        $out = [];
        foreach (self::NAMES as $i => [$first, $last]) {
            $email = Str::lower(Str::ascii($first.'.'.str_replace(' ', '', $last))).'@exemple.ma';
            $customer = Customer::firstOrCreate(['email' => $email], [
                'first_name' => $first, 'last_name' => $last, 'phone' => '06'.str_pad((string) mt_rand(10000000, 99999999), 8, '0'),
                'accepts_marketing' => $i % 3 !== 0,
            ]);
            if ($customer->wasRecentlyCreated) {
                $customer->forceFill(['created_at' => now()->subDays(mt_rand(0, 60))])->saveQuietly();
                $customer->addresses()->create([
                    'first_name' => $first, 'last_name' => $last, 'phone' => $customer->phone,
                    'address1' => mt_rand(1, 200).' rue '.['Ibn Batouta', 'Hassan II', 'Mohammed V', 'Al Massira'][mt_rand(0, 3)],
                    'city' => self::CITIES[$i % count(self::CITIES)], 'zip' => (string) mt_rand(10000, 90000), 'country' => 'MA', 'is_default' => true,
                ]);
            }
            $out[] = $customer->load('defaultAddress');
        }

        return $out;
    }

    /** @return list<Discount> */
    private function discounts(): array
    {
        return [
            Discount::firstOrCreate(['code' => 'BIENVENUE10'], ['type' => 'percentage', 'value' => 1000, 'is_active' => true, 'starts_at' => now()->subMonths(2)]),
            Discount::firstOrCreate(['code' => 'LIVRAISON'], ['type' => 'free_shipping', 'value' => 0, 'minimum_subtotal' => 30000, 'is_active' => true, 'starts_at' => now()->subMonths(2)]),
            Discount::firstOrCreate(['code' => 'RAMADAN50'], ['type' => 'fixed', 'value' => 5000, 'is_active' => true, 'starts_at' => now()->subMonths(3), 'ends_at' => now()->subMonth()]),
            Discount::firstOrCreate(['code' => 'ETE2027'], ['type' => 'percentage', 'value' => 1500, 'is_active' => true, 'starts_at' => now()->addMonths(5)]),
        ];
    }

    private function order(int $n, Customer $customer, array $variants, array $discounts, AdjustStock $stock, CalculateTotals $totals): void
    {
        $placedAt = Carbon::now()->subDays((int) floor(pow(mt_rand(0, 1000) / 1000, 1.6) * 45))->setTime(mt_rand(8, 23), mt_rand(0, 59));
        if ($placedAt->isFuture()) {
            $placedAt = now()->subMinutes(mt_rand(5, 300));
        }

        $lines = [];
        foreach ((array) array_rand($variants, mt_rand(1, 3)) as $key) {
            $lines[$variants[$key]->id] = ['variant' => $variants[$key], 'quantity' => mt_rand(1, 2)];
        }

        $discount = mt_rand(1, 10) <= 2 ? $discounts[mt_rand(0, 1)] : null;
        $address = $customer->defaultAddress;
        $calc = $totals->handle(
            array_map(fn ($l) => ['price' => $l['variant']->price, 'quantity' => $l['quantity'], 'weight_grams' => $l['variant']->weight_grams], array_values($lines)),
            $discount && $discount->rejectionFor(array_sum(array_map(fn ($l) => $l['variant']->price * $l['quantity'], $lines))) === null ? $discount : null,
            ['country' => 'MA', 'city' => $address->city],
        );

        $age = $placedAt->diffInDays(now());
        $paid = $age > 2 ? mt_rand(1, 10) <= 9 : mt_rand(0, 1) === 1;
        $fulfilled = $paid && $age > 1 && mt_rand(1, 10) <= 8;

        $order = Order::create([
            'customer_id' => $customer->id, 'email' => $customer->email, 'phone' => $customer->phone,
            'financial_status' => $paid ? FinancialStatus::Paid : FinancialStatus::Pending,
            'fulfillment_status' => $fulfilled ? FulfillmentStatus::Fulfilled : FulfillmentStatus::Unfulfilled,
            'subtotal' => $calc['subtotal'], 'discount_code' => $calc['discount_code'], 'discount_total' => $calc['discount_total'],
            'shipping_title' => $calc['shipping_title'], 'shipping_total' => $calc['shipping_total'], 'tax_total' => $calc['tax_total'], 'total' => $calc['total'],
            'shipping_address' => $address->toSnapshot(), 'customer_note' => mt_rand(1, 8) === 1 ? 'Merci de livrer après 18h.' : null,
            'tracking_number' => $fulfilled ? 'AMN'.mt_rand(100000000, 999999999).'MA' : null,
            'placed_at' => $placedAt, 'archived_at' => $fulfilled && $age > 20 ? $placedAt->copy()->addDays(5) : null,
        ]);
        $order->forceFill(['created_at' => $placedAt, 'updated_at' => $placedAt])->saveQuietly();

        foreach ($lines as $line) {
            $v = $line['variant'];
            $order->items()->create([
                'variant_id' => $v->id, 'product_id' => $v->product_id, 'title' => $v->product->title, 'variant_title' => $v->title(),
                'sku' => $v->sku, 'price' => $v->price, 'quantity' => $line['quantity'], 'total' => $v->price * $line['quantity'],
            ]);
            $stock->by($v->id, -$line['quantity'], 'order', $order->id);
        }
        if ($calc['discount_code']) {
            Discount::where('code', $calc['discount_code'])->increment('used_count');
        }

        $events = [['placed', 'Commande passée sur la boutique en ligne.', $placedAt]];
        if ($paid) {
            $events[] = ['paid', 'Paiement marqué comme reçu.', $placedAt->copy()->addHours(mt_rand(1, 30))];
        }
        if ($fulfilled) {
            $events[] = ['fulfilled', 'Articles traités. N° de suivi : '.$order->tracking_number.'.', $placedAt->copy()->addDays(1)];
        }
        foreach ($events as [$type, $message, $at]) {
            $order->events()->create(['type' => $type, 'message' => $message])->forceFill(['created_at' => min($at, now())])->saveQuietly();
        }

        if ($n % 23 === 7) {
            app(CancelOrder::class)->handle($order, 'Demande du client', true, notify: false);
        }
    }

    private function blog(): void
    {
        $author = User::where('is_owner', true)->value('id');
        foreach ([
            ['Comment choisir son caftan pour une grande occasion', 'published'],
            ['Entretenir ses babouches en cuir', 'published'],
            ['Nouvelle collection printemps', 'draft'],
        ] as [$title, $status]) {
            BlogPost::firstOrCreate(['slug' => Str::slug($title)], [
                'title' => $title, 'excerpt' => 'Nos conseils pour '.Str::lower($title).'.',
                'body' => '<p>Découvrez nos conseils d\'artisans pour '.Str::lower($title).'.</p>',
                'status' => $status, 'published_at' => $status === 'published' ? now()->subDays(mt_rand(1, 20)) : null, 'author_id' => $author,
            ]);
        }
    }
}
