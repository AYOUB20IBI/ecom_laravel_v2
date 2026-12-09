<?php

namespace App\Actions\Orders;

use App\Actions\AdjustStock;
use App\Enums\ConfirmationStatus;
use App\Enums\FinancialStatus;
use App\Models\ActivityLog;
use App\Models\Discount;
use App\Models\DraftOrder;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Turns a draft into a real order, like the checkout (CLAUDE.md, règles 1 & 2):
 * variants locked in id order, stock checked, totals computed in cents on the server,
 * order + snapshot items + event, stock decremented with movements, discount counted.
 */
class CompleteDraftOrder
{
    public function __construct(private AdjustStock $stock) {}

    public function handle(DraftOrder $draft, bool $markPaid = false): Order
    {
        return DB::transaction(function () use ($draft, $markPaid) {
            $draft = DraftOrder::query()->lockForUpdate()->findOrFail($draft->id);

            if (! $draft->isOpen()) {
                throw ValidationException::withMessages(['draft' => 'Ce brouillon a déjà été converti en commande.']);
            }
            if (empty($draft->items)) {
                throw ValidationException::withMessages(['items' => 'Ajoutez au moins un produit.']);
            }
            if (! $draft->email) {
                throw ValidationException::withMessages(['email' => 'Une adresse e-mail est requise pour créer la commande.']);
            }
            if (empty($draft->shipping_address['address1']) || empty($draft->shipping_address['city'])) {
                throw ValidationException::withMessages(['address' => 'Une adresse de livraison est requise pour créer la commande.']);
            }

            $variants = ProductVariant::query()
                ->whereIn('id', collect($draft->items)->pluck('variant_id'))
                ->orderBy('id')->lockForUpdate()->get()
                ->load(['product' => fn ($q) => $q->withTrashed()])
                ->keyBy('id');

            $lines = $draft->lines($variants);

            foreach ($lines as $line) {
                $variant = $line['variant'];
                if (! $variant || $variant->product?->trashed()) {
                    throw ValidationException::withMessages(['items' => 'Un produit du brouillon n\'existe plus. Retirez-le avant de continuer.']);
                }
                if (! $variant->isAvailable($line['quantity'])) {
                    throw ValidationException::withMessages(['items' => 'Stock insuffisant pour « '.$variant->product->title.' » ('.max(0, $variant->stock).' disponible(s)).']);
                }
            }

            $discount = null;
            if ($draft->discount_code) {
                $discount = Discount::query()->where('code', $draft->discount_code)->lockForUpdate()->first();
                $subtotal = $lines->sum(fn ($l) => $l['variant']->price * $l['quantity']);
                $priced = $lines->map(fn ($l) => ['product_id' => $l['variant']->product_id, 'price' => $l['variant']->price, 'quantity' => $l['quantity']])->all();
                $reason = $discount && ! $discount->isAutomatic() ? $discount->rejectionFor($subtotal, $draft->email, $priced) : 'Ce code promo n\'est pas valide.';
                if (! $reason && $discount->usage_limit && $discount->used_count >= $discount->usage_limit) {
                    $reason = 'Ce code promo a atteint sa limite d\'utilisation.';
                }
                if ($reason) {
                    throw ValidationException::withMessages(['discountCode' => $reason]);
                }
            }

            $totals = $draft->totals($lines, $discount);

            $order = Order::create([
                'customer_id' => $draft->customer_id,
                'email' => $draft->email,
                'phone' => $draft->phone,
                'financial_status' => FinancialStatus::Pending,
                'confirmation_status' => ConfirmationStatus::Confirmed, // taken by the team
                'subtotal' => $totals['subtotal'],
                'discount_code' => $totals['discount_code'],
                'discount_total' => $totals['discount_total'],
                'shipping_title' => $totals['shipping_title'],
                'shipping_total' => $totals['shipping_total'],
                'tax_total' => $totals['tax_total'],
                'total' => $totals['total'],
                'shipping_address' => $draft->shipping_address,
                'customer_note' => $draft->note,
            ]);

            foreach ($lines as $line) {
                $variant = $line['variant'];
                $order->items()->create([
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
                    $this->stock->by($variant, -$line['quantity'], 'order', $order->id);
                }
            }

            $order->addEvent('placed', 'Commande créée à partir du brouillon '.$draft->name().'.');

            if ($discount) {
                $discount->increment('used_count');
            } elseif ($totals['discount_id'] ?? null) {
                Discount::query()->whereKey($totals['discount_id'])->lockForUpdate()->first()?->increment('used_count'); // automatic discount
            }

            if ($markPaid) {
                $order->update(['financial_status' => FinancialStatus::Paid]);
                $order->addEvent('paid', 'Paiement de '.Money::format($order->total).' marqué comme reçu.');
            }

            $draft->update(['status' => 'completed', 'order_id' => $order->id, 'completed_at' => now()]);
            $order->customer?->refreshStats();
            ActivityLog::record('draft_order.completed', $order, ['draft' => $draft->id, 'total' => $order->total, 'paid' => $markPaid]);

            return $order;
        }, 3);
    }
}
