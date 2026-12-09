<?php

namespace App\Livewire\Admin;

use App\Models\Collection;
use App\Models\Customer;
use App\Models\Discount;
use App\Models\Order;
use App\Models\Page;
use App\Models\Product;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Search of the whole admin (Ctrl K): orders, products, customers, collections, discounts, pages,
 * admin screens and quick actions. Only what the user's permissions allow. Rate limited.
 */
class GlobalSearch extends Component
{
    private const PER_GROUP = 5;

    #[Locked]
    public bool $dark = true;

    public string $q = '';

    /** Admin screens and actions: [label, route, permission, icon, keywords]. */
    private const SCREENS = [
        ['Commandes', 'admin.orders.index', 'orders', 'inbox', 'ventes'],
        ['Commandes brouillons', 'admin.draft-orders.index', 'orders', 'inbox', 'devis'],
        ['Retours et échanges', 'admin.returns.index', 'orders', 'arrow-uturn-left', 'retour echange'],
        ['Cartes cadeaux', 'admin.gift-cards.index', 'discounts', 'gift', 'carte cadeau avoir'],
        ['Produits', 'admin.products.index', 'products', 'tag', 'catalogue'],
        ['Collections', 'admin.collections.index', 'products', 'tag', 'catégories'],
        ['Stock', 'admin.inventory.index', 'products', 'archive-box', 'inventaire quantités'],
        ['Avis', 'admin.reviews.index', 'products', 'star', 'commentaires notes'],
        ['Tâches planifiées', 'admin.scheduled-imports.index', 'products', 'arrow-path', 'cron sftp ftp google drive synchronisation fournisseur automatique'],
        ['Clients', 'admin.customers.index', 'customers', 'user', ''],
        ['Remises', 'admin.discounts.index', 'discounts', 'receipt-percent', 'réductions codes promo'],
        ['Analyses', 'admin.analytics.index', 'analytics', 'chart-bar', 'rapports statistiques'],
        ['Articles de blog', 'admin.blog.index', 'content', 'photo', 'blog'],
        ['Pages', 'admin.pages.index', 'content', 'document-text', ''],
        ['Audit SEO', 'admin.seo-audit', 'content', 'magnifying-glass', 'référencement google score'],
        ['Menus', 'admin.menus.index', 'content', 'bars-3', 'navigation'],
        ['Fichiers', 'admin.files.index', 'content', 'photo', 'images médias'],
        ['Boutique en ligne', 'admin.theme.index', 'content', 'building-storefront', 'thème design'],
        ['Paramètres généraux', 'admin.settings.general', 'settings', 'cog-6-tooth', 'boutique devise logo'],
        ['Utilisateurs et autorisations', 'admin.settings.users.index', 'settings', 'users', 'équipe staff permissions'],
        ['Expédition et livraison', 'admin.settings.shipping', 'settings', 'truck', 'zones tarifs'],
        ['Taxes', 'admin.settings.taxes', 'settings', 'receipt-percent', 'tva'],
        ['Notifications', 'admin.settings.notifications', 'settings', 'bell', 'emails'],
        ['Journal d\'activité', 'admin.settings.activity', 'settings', 'clock', 'historique logs'],
        ['Créer un produit', 'admin.products.create', 'products', 'plus', 'nouveau ajouter'],
        ['Créer une commande', 'admin.draft-orders.create', 'orders', 'plus', 'nouvelle brouillon'],
        ['Créer une remise', 'admin.discounts.create', 'discounts', 'plus', 'nouvelle code promo'],
        ['Créer une collection', 'admin.collections.create', 'products', 'plus', 'nouvelle'],
    ];

    /** @return list<array{label: string, items: list<array{title: string, meta: string, url: string, icon: string}>}> */
    private function results(): array
    {
        $q = Str::limit(trim($this->q), 100, '');
        if (mb_strlen($q) < 1) {
            return [];
        }
        $user = auth()->user();
        if (! RateLimiter::attempt('admin-search:'.$user->id, 120, fn () => true)) {
            return [['label' => 'Trop de recherches', 'items' => []]];
        }

        $term = '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%';
        $groups = [];

        $screens = collect(self::SCREENS)
            ->filter(fn ($s) => $user->can($s[2]) && \Route::has($s[1]))
            ->filter(fn ($s) => Str::contains(Str::ascii(mb_strtolower($s[0].' '.$s[4])), Str::ascii(mb_strtolower($q))))
            ->take(self::PER_GROUP)
            ->map(fn ($s) => ['title' => $s[0], 'meta' => str_starts_with($s[0], 'Créer') ? 'Action' : 'Page de l\'administration', 'url' => route($s[1]), 'icon' => $s[3]])
            ->values()->all();

        if ($user->can('orders')) {
            $number = ltrim($q, '#');
            $orders = Order::query()
                ->where(function ($w) use ($number, $term) {
                    if (ctype_digit($number)) {
                        $w->orWhere('number', (int) $number);
                    }
                    $w->orWhere('email', 'like', $term)->orWhere('phone', 'like', $term)
                        ->orWhereHas('customer', fn ($c) => $c->whereRaw("CONCAT(first_name, ' ', last_name) like ?", [$term]));
                })
                ->latest('placed_at')->limit(self::PER_GROUP)->get();
            $groups[] = ['label' => 'Commandes', 'items' => $orders->map(fn (Order $o) => [
                'title' => $o->name().' · '.trim(($o->shipping_address['first_name'] ?? '').' '.($o->shipping_address['last_name'] ?? '')),
                'meta' => $o->placed_at?->translatedFormat('j M Y').' · '.Money::format($o->total).' · '.$o->financial_status->label(),
                'url' => route('admin.orders.show', $o),
                'icon' => 'inbox',
            ])->all()];
        }

        if ($user->can('products')) {
            $products = Product::query()->withCount('variants')
                ->where(fn ($w) => $w->where('title', 'like', $term)
                    ->orWhereHas('variants', fn ($v) => $v->where('sku', 'like', $term)->orWhere('barcode', 'like', $term)))
                ->orderBy('title')->limit(self::PER_GROUP)->get();
            $groups[] = ['label' => 'Produits', 'items' => $products->map(fn (Product $p) => [
                'title' => $p->title,
                'meta' => $p->status->label().' · '.$p->variants_count.' variante(s)',
                'url' => route('admin.products.edit', $p),
                'icon' => 'tag',
            ])->all()];

            $collections = Collection::query()->where('title', 'like', $term)->orderBy('title')->limit(3)->get();
            $groups[] = ['label' => 'Collections', 'items' => $collections->map(fn (Collection $c) => [
                'title' => $c->title, 'meta' => 'Collection', 'url' => route('admin.collections.edit', $c), 'icon' => 'rectangle-stack',
            ])->all()];
        }

        if ($user->can('customers')) {
            $customers = Customer::query()
                ->where(fn ($w) => $w->whereRaw("CONCAT(first_name, ' ', last_name) like ?", [$term])
                    ->orWhere('email', 'like', $term)->orWhere('phone', 'like', $term))
                ->orderByDesc('orders_count')->limit(self::PER_GROUP)->get();
            $groups[] = ['label' => 'Clients', 'items' => $customers->map(fn (Customer $c) => [
                'title' => $c->name(), 'meta' => $c->email.' · '.$c->orders_count.' commande(s)', 'url' => route('admin.customers.show', $c), 'icon' => 'user',
            ])->all()];
        }

        if ($user->can('discounts')) {
            $discounts = Discount::query()->where(fn ($q) => $q->where('code', 'like', $term)->orWhere('title', 'like', $term))->orderBy('id')->limit(3)->get();
            $groups[] = ['label' => 'Remises', 'items' => $discounts->map(fn (Discount $d) => [
                'title' => $d->name(), 'meta' => $d->statusLabel(), 'url' => route('admin.discounts.edit', $d), 'icon' => 'receipt-percent',
            ])->all()];
        }

        if ($user->can('content')) {
            $pages = Page::query()->where('title', 'like', $term)->orderBy('title')->limit(3)->get();
            $groups[] = ['label' => 'Pages', 'items' => $pages->map(fn (Page $p) => [
                'title' => $p->title, 'meta' => 'Page', 'url' => route('admin.pages.edit', $p), 'icon' => 'document-text',
            ])->all()];
        }

        $groups[] = ['label' => 'Navigation', 'items' => $screens];

        return array_values(array_filter($groups, fn ($g) => $g['items'] || $g['label'] === 'Trop de recherches'));
    }

    public function render(): View
    {
        return view('livewire.admin.global-search', ['groups' => $this->results()]);
    }
}
