<?php

namespace App\Support;

use App\Models\Order;
use App\Models\ProductReview;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\AdminAlert;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Alerts for the admin bell (and the team e-mail when enabled): each one goes to the active users
 * who have the permission, except the one who did the action. Sent after the transaction commits.
 * Muted during imports (thousands of rows must not ring the bell).
 */
class AdminNotifier
{
    private static int $muted = 0;

    /** Run without alerts (imports). */
    public static function muted(callable $callback): mixed
    {
        self::$muted++;
        try {
            return $callback();
        } finally {
            self::$muted--;
        }
    }

    public static function newOrder(Order $order): void
    {
        $title = 'Nouvelle commande '.$order->name();
        $body = trim(($order->shipping_address['first_name'] ?? '').' '.($order->shipping_address['last_name'] ?? '')).' · '.Money::format($order->total);
        $url = route('admin.orders.show', $order, false);

        self::send('orders', ['kind' => 'order', 'title' => $title, 'body' => $body, 'url' => $url]);
        self::mail('staff_new_order', EmailTemplates::orderVariables($order), $url);
    }

    public static function lowStock(ProductVariant $variant): void
    {
        $variant->loadMissing('product');
        $name = trim(($variant->product?->title ?? 'Produit').($variant->title() ? ' – '.$variant->title() : ''));
        $title = $variant->stock <= 0 ? 'Rupture de stock' : 'Stock faible';
        $body = $name.' : '.$variant->stock.' en stock';
        $url = route('admin.inventory.index', ['q' => $variant->sku ?: $variant->product?->title], false);

        self::send('products', ['kind' => 'stock', 'title' => $title, 'body' => $body, 'url' => $url]);
        self::mail('staff_low_stock', ['produit' => $name, 'stock' => (string) $variant->stock], $url);
    }

    public static function newReview(ProductReview $review): void
    {
        $review->loadMissing('product');
        $stars = str_repeat('★', (int) $review->rating);
        $url = route('admin.reviews.index', [], false);
        self::send('products', [
            'kind' => 'review',
            'title' => 'Nouvel avis '.$stars,
            'body' => ($review->product?->title ?? 'Produit').' · '.$review->author_name,
            'url' => $url,
        ]);
        self::mail('staff_new_review', ['produit' => (string) ($review->product?->title ?? 'Produit'), 'client' => (string) $review->author_name, 'note' => $stars], $url);
    }

    /** Stock alert threshold (Paramètres › Notifications). */
    public static function lowStockThreshold(): int
    {
        return max(0, (int) (Setting::group('notifications')['low_stock_threshold'] ?? 5));
    }

    /** @param  array{kind: string, title: string, body?: string|null, url?: string|null}  $data */
    public static function send(string $permission, array $data): void
    {
        if (self::$muted) {
            return;
        }
        $actor = auth()->id();

        DB::afterCommit(function () use ($permission, $data, $actor) {
            $users = User::query()->where('is_active', true)->when($actor, fn ($q) => $q->whereKeyNot($actor))->get()
                ->filter(fn (User $user) => $user->hasPermission($permission));
            if ($users->isNotEmpty()) {
                Notification::send($users, new AdminAlert($data));
            }
        });
    }

    /** Team e-mail of the catalogue (its list of recipients), not during imports. */
    public static function mail(string $key, array $vars, ?string $relativeUrl = null): void
    {
        if (! self::$muted) {
            EmailTemplates::sendToStaff($key, $vars, $relativeUrl ? url($relativeUrl) : null);
        }
    }
}
