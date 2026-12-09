<?php

namespace App\Actions\Orders;

use App\Actions\AdjustStock;
use App\Actions\CalculateTotals;
use App\Enums\ConfirmationStatus;
use App\Enums\FinancialStatus;
use App\Enums\FulfillmentStatus;
use App\Models\ActivityLog;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\ProductVariant;
use App\Support\AdminNotifier;
use App\Support\EmailTemplates;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Retours et échanges (b7al Shopify). A return is opened on a fulfilled order, marked received
 * (optionally restocked, reason « return »), then closed. Closing an exchange creates a new order
 * with the replacement items at the current price, minus the value of the returned items
 * (server-side, in cents — CLAUDE.md, règles 1 & 2). Money back is done with « Rembourser ».
 */
class ManageReturn
{
    public function __construct(private AdjustStock $stock, private CalculateTotals $totals) {}

    public static function canOpen(Order $order): bool
    {
        return ! $order->isCancelled() && $order->fulfillment_status === FulfillmentStatus::Fulfilled;
    }

    /**
     * What can still be returned, per order item: quantity − refunded − already in a return.
     *
     * @return array<int, int>
     */
    public static function returnableQuantities(Order $order, ?int $exceptReturnId = null): array
    {
        $order->loadMissing('items');
        $taken = [];
        OrderReturn::query()->where('order_id', $order->id)->where('status', '!=', 'cancelled')
            ->when($exceptReturnId, fn ($q) => $q->whereKeyNot($exceptReturnId))
            ->pluck('items')
            ->each(function ($items) use (&$taken) {
                foreach ((array) (is_string($items) ? json_decode($items, true) : $items) as $line) {
                    $taken[(int) $line['order_item_id']] = ($taken[(int) $line['order_item_id']] ?? 0) + (int) $line['quantity'];
                }
            });

        return $order->items->mapWithKeys(fn ($item) => [
            $item->id => max(0, $item->quantity - $item->refunded_quantity - ($taken[$item->id] ?? 0)),
        ])->all();
    }

    /** Variables of the return e-mails. */
    public static function emailVariables(Order $order, OrderReturn $return): array
    {
        $items = $order->items->keyBy('id');

        return EmailTemplates::orderVariables($order, [
            'retour' => $return->name(),
            'articles_retour' => collect($return->items)->map(function ($line) use ($items) {
                $item = $items[(int) $line['order_item_id']] ?? null;

                return $line['quantity'].' × '.($item?->title ?? 'Article').($item?->variant_title ? ' ('.$item->variant_title.')' : '');
            })->implode(', '),
        ]);
    }

    /** Value of the returned items (cents), with the order discount spread proportionally. */
    public static function value(Order $order, array $items): int
    {
        $order->loadMissing('items');
        $prices = $order->items->pluck('price', 'id');
        $amount = 0;
        foreach ($items as $line) {
            $amount += (int) ($prices[(int) $line['order_item_id']] ?? 0) * (int) $line['quantity'];
        }
        if ($order->discount_total > 0 && $order->subtotal > 0) {
            $amount -= intdiv($amount * $order->discount_total, $order->subtotal);
        }

        return max(0, $amount);
    }

    /**
     * @param  array<int, int>  $quantities  order_item id => quantity to return
     * @param  array<int, int>  $replacements  order_item id => replacement variant id (exchange)
     */
    public function open(Order $order, array $quantities, string $type, ?string $reason, ?string $note, array $replacements = []): OrderReturn
    {
        $return = DB::transaction(function () use ($order, $quantities, $type, $reason, $note, $replacements) {
            $order = Order::query()->lockForUpdate()->with('items')->findOrFail($order->id);
            if (! self::canOpen($order)) {
                throw ValidationException::withMessages(['return' => 'Seule une commande traitée et non annulée peut faire l\'objet d\'un retour.']);
            }
            if (! array_key_exists($type, OrderReturn::TYPES)) {
                throw ValidationException::withMessages(['returnType' => 'Type de retour invalide.']);
            }

            $returnable = self::returnableQuantities($order);
            $items = [];
            $exchange = [];
            foreach ($order->items as $item) {
                $qty = max(0, (int) ($quantities[$item->id] ?? 0));
                if ($qty === 0) {
                    continue;
                }
                if ($qty > ($returnable[$item->id] ?? 0)) {
                    throw ValidationException::withMessages(['returnQuantities.'.$item->id => 'Quantité trop élevée pour « '.$item->title.' ».']);
                }
                $items[] = ['order_item_id' => $item->id, 'quantity' => $qty];

                if ($type === 'exchange') {
                    $variantId = (int) ($replacements[$item->id] ?? 0);
                    $variant = $variantId ? ProductVariant::query()->with('product')->find($variantId) : null;
                    if (! $variant || ! $variant->product || $variant->product->trashed()) {
                        throw ValidationException::withMessages(['returnReplacements.'.$item->id => 'Choisissez un article de remplacement pour « '.$item->title.' ».']);
                    }
                    $exchange[] = ['variant_id' => $variant->id, 'quantity' => $qty];
                }
            }
            if ($items === []) {
                throw ValidationException::withMessages(['returnQuantities' => 'Sélectionnez au moins un article à retourner.']);
            }

            $return = OrderReturn::create([
                'order_id' => $order->id,
                'sequence' => (int) OrderReturn::query()->where('order_id', $order->id)->max('sequence') + 1,
                'type' => $type,
                'items' => $items,
                'exchange_items' => $exchange ?: null,
                'reason' => $reason ?: null,
                'note' => $note ?: null,
                'user_id' => auth()->id(),
            ])->setRelation('order', $order);

            $count = array_sum(array_column($items, 'quantity'));
            $order->addEvent('return', ($type === 'exchange' ? 'Échange ' : 'Retour ').$return->name().' ouvert : '.$count.' article(s)'.($reason ? ' ('.$reason.')' : '').'.');
            ActivityLog::record('return.created', $return, ['type' => $type, 'items' => $items, 'exchange_items' => $exchange]);
            AdminNotifier::send('orders', [
                'kind' => 'return',
                'title' => ($type === 'exchange' ? 'Nouvel échange ' : 'Nouveau retour ').$return->name(),
                'body' => $order->customerName().' · '.$count.' article(s)',
                'url' => route('admin.orders.show', $order, false),
            ]);
            $vars = self::emailVariables($order, $return);
            EmailTemplates::sendToCustomer('return_created', $order->email, $vars);
            AdminNotifier::mail('staff_new_return', $vars, route('admin.orders.show', $order, false));

            return $return;
        }, 3);

        return $return;
    }

    /** Items are back in the shop; put them back in stock if asked. */
    public function receive(OrderReturn $return, bool $restock): OrderReturn
    {
        return DB::transaction(function () use ($return, $restock) {
            $return = OrderReturn::query()->lockForUpdate()->with('order.items')->findOrFail($return->id);
            if ($return->status !== 'requested') {
                throw ValidationException::withMessages(['return' => 'Ce retour a déjà été reçu ou clôturé.']);
            }

            $order = $return->order;
            if ($restock) {
                $variants = $order->items->pluck('variant_id', 'id');
                $lines = collect($return->items)->sortBy(fn ($l) => $variants[(int) $l['order_item_id']] ?? 0);
                foreach ($lines as $line) {
                    $variantId = $variants[(int) $line['order_item_id']] ?? null;
                    if ($variantId && ProductVariant::query()->whereKey($variantId)->where('track_inventory', true)->exists()) {
                        $this->stock->by($variantId, (int) $line['quantity'], 'return', $order->id);
                    }
                }
            }

            $return->update(['status' => 'received', 'restocked' => $restock, 'received_at' => now()]);
            $order->addEvent('return', 'Retour '.$return->name().' reçu'.($restock ? ', articles remis en stock' : '').'.');
            ActivityLog::record('return.received', $return, ['restock' => $restock]);
            EmailTemplates::sendToCustomer('return_received', $order->email, self::emailVariables($order, $return));

            return $return;
        }, 3);
    }

    /** Closes the return; an exchange creates the replacement order. */
    public function close(OrderReturn $return): OrderReturn
    {
        return DB::transaction(function () use ($return) {
            $return = OrderReturn::query()->lockForUpdate()->with('order.items')->findOrFail($return->id);
            if ($return->status !== 'received') {
                throw ValidationException::withMessages(['return' => 'Marquez d\'abord le retour comme reçu.']);
            }

            $order = $return->order;
            $message = 'Retour '.$return->name().' clôturé.';
            $exchangeOrder = null;

            if ($return->isExchange() && $return->exchange_items) {
                $exchangeOrder = $this->createExchangeOrder($return, $order);
                $message = 'Échange '.$return->name().' clôturé : nouvelle commande '.$exchangeOrder->name().' ('.Money::format($exchangeOrder->total).' à payer).';
                $leftover = self::value($order, $return->items) - $exchangeOrder->discount_total;
                if ($leftover > 0) {
                    $message .= ' Différence à rendre au client : '.Money::format($leftover).' (utilisez « Rembourser »).';
                }
            }

            $return->update(['status' => 'closed', 'closed_at' => now(), 'exchange_order_id' => $exchangeOrder?->id]);
            $order->addEvent('return', $message);
            ActivityLog::record('return.closed', $return, array_filter(['exchange_order' => $exchangeOrder?->number]));

            return $return;
        }, 3);
    }

    public function cancel(OrderReturn $return): OrderReturn
    {
        return DB::transaction(function () use ($return) {
            $return = OrderReturn::query()->lockForUpdate()->with('order')->findOrFail($return->id);
            if ($return->status !== 'requested') {
                throw ValidationException::withMessages(['return' => 'Seul un retour non reçu peut être annulé.']);
            }
            $return->update(['status' => 'cancelled']);
            $return->order->addEvent('return', 'Retour '.$return->name().' annulé.');
            ActivityLog::record('return.cancelled', $return);

            return $return;
        }, 3);
    }

    private function createExchangeOrder(OrderReturn $return, Order $order): Order
    {
        $variants = ProductVariant::query()->whereIn('id', collect($return->exchange_items)->pluck('variant_id'))
            ->orderBy('id')->lockForUpdate()->get()
            ->load(['product' => fn ($q) => $q->withTrashed()])->keyBy('id');

        $lines = [];
        foreach ($return->exchange_items as $line) {
            $variant = $variants->get((int) $line['variant_id']);
            if (! $variant || ! $variant->product || $variant->product->trashed()) {
                throw ValidationException::withMessages(['return' => 'Un article de remplacement n\'existe plus.']);
            }
            if (! $variant->isAvailable((int) $line['quantity'])) {
                throw ValidationException::withMessages(['return' => 'Stock insuffisant pour « '.$variant->product->title.' » ('.max(0, $variant->stock).' disponible(s)).']);
            }
            $lines[] = ['variant' => $variant, 'quantity' => (int) $line['quantity']];
        }

        $subtotal = array_sum(array_map(fn ($l) => $l['variant']->price * $l['quantity'], $lines));
        $credit = min(self::value($order, $return->items), $subtotal);
        [$tax, $total] = $this->totals->taxAndTotal($subtotal - $credit);

        $exchange = Order::create([
            'customer_id' => $order->customer_id,
            'email' => $order->email,
            'phone' => $order->phone,
            'financial_status' => $total === 0 ? FinancialStatus::Paid : FinancialStatus::Pending,
            'confirmation_status' => ConfirmationStatus::Confirmed,
            'subtotal' => $subtotal,
            'discount_code' => null,
            'discount_total' => $credit,
            'shipping_title' => 'Échange',
            'shipping_total' => 0,
            'tax_total' => $tax,
            'total' => $total,
            'shipping_address' => $order->shipping_address,
            'billing_address' => $order->billing_address,
            'tags' => ['échange'],
        ]);

        foreach ($lines as $line) {
            $variant = $line['variant'];
            $exchange->items()->create([
                'variant_id' => $variant->id,
                'product_id' => $variant->product_id,
                'title' => $variant->product->title,
                'variant_title' => $variant->title(),
                'sku' => $variant->sku,
                'price' => $variant->price,
                'quantity' => $line['quantity'],
                'total' => $variant->price * $line['quantity'],
            ]);
            if ($variant->track_inventory) {
                $this->stock->by($variant, -$line['quantity'], 'order', $exchange->id);
            }
        }

        $exchange->addEvent('placed', 'Commande d\'échange créée depuis '.$return->name().' (commande '.$order->name().'). Crédit des articles retournés : '.Money::format($credit).'.');
        $order->customer?->refreshStats();

        return $exchange;
    }
}
