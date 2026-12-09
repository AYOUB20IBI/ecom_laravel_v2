<?php

namespace App\Actions\Orders;

use App\Actions\AdjustStock;
use App\Models\ActivityLog;
use App\Models\Order;
use App\Notifications\OrderCancelled;
use App\Support\EmailTemplates;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

class CancelOrder
{
    public function __construct(private AdjustStock $stock) {}

    public function handle(Order $order, string $reason, bool $restock = true, bool $notify = true): bool
    {
        $done = DB::transaction(function () use ($order, $reason, $restock) {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ($order->isCancelled()) {
                return null;
            }

            if ($restock) {
                // Lock variants in id order (CLAUDE.md, règle 2) via AdjustStock.
                foreach ($order->items()->whereNotNull('variant_id')->orderBy('variant_id')->get() as $item) {
                    $quantity = $item->quantity - $item->refunded_quantity;
                    if ($quantity > 0 && $item->variant()->where('track_inventory', true)->exists()) {
                        $this->stock->by($item->variant_id, $quantity, 'cancel', $order->id);
                    }
                }
            }

            $order->update(['cancelled_at' => now(), 'cancel_reason' => $reason, 'archived_at' => $order->archived_at ?? now()]);
            $order->addEvent('cancelled', 'Commande annulée ('.$reason.').'.($restock ? ' Articles remis en stock.' : ''));
            ActivityLog::record('order.cancelled', $order, ['reason' => $reason, 'restock' => $restock]);

            if ($order->discount_code) {
                DB::table('discounts')->where('code', $order->discount_code)->where('used_count', '>', 0)->decrement('used_count');
            }

            $order->customer?->refreshStats();

            return $order;
        }, 3);

        if (! $done) {
            return false;
        }

        if ($notify && EmailTemplates::enabled('order_cancelled')) {
            Notification::route('mail', $done->email)->notify(new OrderCancelled($done));
            $done->addEvent('email_sent', 'E-mail d\'annulation envoyé à '.$done->email.'.');
        }

        return true;
    }
}
