<?php

namespace App\Actions\Orders;

use App\Actions\AdjustStock;
use App\Enums\FinancialStatus;
use App\Models\ActivityLog;
use App\Models\Order;
use App\Models\Refund;
use App\Notifications\OrderRefunded;
use App\Support\EmailTemplates;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Refund items and / or an amount. The amount is checked server-side against what is still refundable.
 */
class RefundOrder
{
    public function __construct(private AdjustStock $stock) {}

    /** Suggested amount for the chosen items (cents): item price × qty, never more than refundable. */
    public static function suggestedAmount(Order $order, array $quantities): int
    {
        $amount = 0;
        foreach ($order->items as $item) {
            $qty = min(max(0, (int) ($quantities[$item->id] ?? 0)), $item->refundableQuantity());
            $amount += $item->price * $qty;
        }

        // Spread the order discount proportionally.
        if ($order->discount_total > 0 && $order->subtotal > 0) {
            $amount -= intdiv($amount * $order->discount_total, $order->subtotal);
        }

        return min($amount, $order->refundableCents());
    }

    /**
     * @param  array<int, int>  $quantities  order_item_id => quantity
     */
    public function handle(Order $order, array $quantities, int $amount, bool $restock, ?string $reason = null, bool $notify = true): Refund
    {
        $refund = DB::transaction(function () use ($order, $quantities, $amount, $restock, $reason) {
            $order = Order::query()->lockForUpdate()->with('items')->findOrFail($order->id);

            if ($order->financial_status === FinancialStatus::Pending) {
                throw ValidationException::withMessages(['refundAmount' => 'Seule une commande payée peut être remboursée.']);
            }

            if ($amount < 0 || $amount > $order->refundableCents()) {
                throw ValidationException::withMessages(['refundAmount' => 'Le montant dépasse le montant remboursable ('.Money::format($order->refundableCents()).').']);
            }

            $lines = [];
            foreach ($order->items->sortBy('variant_id') as $item) {
                $qty = (int) ($quantities[$item->id] ?? 0);
                if ($qty <= 0) {
                    continue;
                }
                if ($qty > $item->refundableQuantity()) {
                    throw ValidationException::withMessages(['refundQuantities.'.$item->id => 'Quantité trop élevée.']);
                }

                $item->increment('refunded_quantity', $qty);
                $lines[] = ['order_item_id' => $item->id, 'quantity' => $qty];

                if ($restock && $item->variant_id && ! $order->isCancelled()) {
                    $this->stock->by($item->variant_id, $qty, 'refund', $order->id);
                }
            }

            if ($amount === 0 && $lines === []) {
                throw ValidationException::withMessages(['refundAmount' => 'Sélectionnez des articles ou saisissez un montant.']);
            }

            $refund = $order->refunds()->create([
                'amount' => $amount,
                'restock' => $restock,
                'items' => $lines,
                'reason' => $reason ?: null,
                'user_id' => auth()->id(),
            ]);

            $refunded = $order->refunded_total + $amount;
            $order->update([
                'refunded_total' => $refunded,
                'financial_status' => $refunded >= $order->total ? FinancialStatus::Refunded : FinancialStatus::PartiallyRefunded,
            ]);

            $order->addEvent('refunded', 'Remboursement de '.Money::format($amount).($reason ? ' ('.$reason.')' : '').'.');
            ActivityLog::record('order.refunded', $order, ['amount' => $amount, 'items' => $lines, 'restock' => $restock]);
            $order->customer?->refreshStats();

            return $refund->setRelation('order', $order);
        }, 3);

        if ($notify && $amount > 0 && EmailTemplates::enabled('refund')) {
            Notification::route('mail', $refund->order->email)->notify(new OrderRefunded($refund->order, $amount));
            $refund->order->addEvent('email_sent', 'E-mail de remboursement envoyé à '.$refund->order->email.'.');
        }

        return $refund;
    }
}
