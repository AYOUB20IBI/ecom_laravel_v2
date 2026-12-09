<?php

namespace App\Actions\Orders;

use App\Actions\AdjustStock;
use App\Actions\CalculateTotals;
use App\Enums\DiscountType;
use App\Enums\FinancialStatus;
use App\Enums\FulfillmentStatus;
use App\Models\ActivityLog;
use App\Models\Discount;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductVariant;
use App\Support\EmailTemplates;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * « Modifier la commande » (b7al Shopify): quantities, removed and added items, shipping address.
 * Everything is recomputed on the server in cents (CLAUDE.md, règle 1); stock moves by the
 * difference only, variants locked in id order (règle 2). Existing items keep their price;
 * added items take the current price. The change is written in the timeline and the activity log.
 */
class EditOrder
{
    public const MAX_LINES = 200;

    public function __construct(private AdjustStock $stock, private CalculateTotals $totals) {}

    /** Only open, unfulfilled orders without refunds can be edited. */
    public static function editable(Order $order): bool
    {
        return ! $order->isCancelled()
            && $order->fulfillment_status === FulfillmentStatus::Unfulfilled
            && in_array($order->financial_status, [FinancialStatus::Pending, FinancialStatus::Paid], true)
            && $order->refunded_total === 0;
    }

    /**
     * New totals and lines, without saving (preview of the edit screen).
     *
     * @param  array<int, int>  $quantities  order_item id => new quantity (0 = removed)
     * @param  array<int, int>  $added  variant id => quantity
     * @param  array<string, string>|null  $address  new shipping address (null = unchanged)
     * @return array{lines: list<array>, subtotal: int, discount_total: int, shipping_title: string, shipping_total: int, tax_total: int, total: int, errors: list<string>}
     */
    public function preview(Order $order, array $quantities, array $added, ?array $address, bool $recalculateShipping, ?Collection $variants = null): array
    {
        $order->loadMissing('items');
        $variants ??= ProductVariant::query()->with(['product.featuredImage', 'image'])
            ->whereIn('id', array_merge(array_keys($added), $order->items->pluck('variant_id')->filter()->all()))
            ->get()->keyBy('id');

        $errors = [];
        $lines = [];
        foreach ($order->items as $item) {
            $quantity = array_key_exists($item->id, $quantities) ? max(0, (int) $quantities[$item->id]) : $item->quantity;
            $quantity += (int) ($item->variant_id ? ($added[$item->variant_id] ?? 0) : 0); // same variant added again
            $lines[] = ['item' => $item, 'variant' => $item->variant_id ? $variants->get($item->variant_id) : null, 'price' => $item->price, 'old' => $item->quantity, 'quantity' => $quantity];
        }
        $existingVariants = $order->items->pluck('variant_id')->filter()->all();
        foreach ($added as $variantId => $quantity) {
            if (in_array($variantId, $existingVariants, true)) {
                continue;
            }
            $variant = $variants->get($variantId);
            if (! $variant || ! $variant->product || $variant->product->trashed()) {
                $errors[] = 'Un produit ajouté n\'existe plus.';

                continue;
            }
            $lines[] = ['item' => null, 'variant' => $variant, 'price' => $variant->price, 'old' => 0, 'quantity' => max(1, (int) $quantity)];
        }

        foreach ($lines as $line) {
            $more = $line['quantity'] - $line['old'];
            if ($more > 0 && $line['variant'] && $line['variant']->track_inventory && ! $line['variant']->continue_selling && $line['variant']->stock < $more) {
                $name = $line['item']?->title ?? $line['variant']->product->title;
                $errors[] = 'Stock insuffisant pour « '.$name.' » ('.max(0, $line['variant']->stock).' disponible(s) en plus).';
            }
            if ($line['quantity'] > 9999) {
                $errors[] = 'Quantité trop grande.';
            }
        }
        if (! collect($lines)->contains(fn ($l) => $l['quantity'] > 0)) {
            $errors[] = 'La commande doit garder au moins un article. Pour tout retirer, annulez la commande.';
        }
        if (count($lines) > self::MAX_LINES) {
            $errors[] = 'Une commande peut contenir au plus '.self::MAX_LINES.' articles.';
        }

        $subtotal = 0;
        $weight = 0;
        foreach ($lines as $line) {
            $subtotal += $line['price'] * $line['quantity'];
            $weight += (int) ($line['variant']?->weight_grams ?? 0) * $line['quantity'];
        }

        // Discount: the same code applied to the new subtotal (no new use counted).
        $discount = $order->discount_code ? Discount::query()->where('code', $order->discount_code)->first() : null;
        $priced = array_map(fn ($l) => ['product_id' => $l['item']?->product_id ?? $l['variant']?->product_id, 'price' => $l['price'], 'quantity' => $l['quantity']], $lines);
        $discount ??= $order->discount_code ? Discount::query()->where('method', 'automatic')->where('title', $order->discount_code)->first() : null;
        $discountTotal = $discount ? $discount->amountForLines($priced) : min($order->discount_total, $subtotal);
        $afterDiscount = $subtotal - $discountTotal;

        $shippingTitle = (string) $order->shipping_title;
        $shippingTotal = $order->shipping_total;
        if ($recalculateShipping) {
            $to = $address ?? ($order->shipping_address ?? []);
            $rate = $this->totals->shippingRate($to['country'] ?? 'MA', $to['city'] ?? null, $afterDiscount, $weight);
            if ($rate) {
                $shippingTitle = $rate->name;
                $shippingTotal = $discount?->type === DiscountType::FreeShipping ? 0 : $rate->price;
            } else {
                $errors[] = 'Aucun tarif de livraison pour cette adresse : gardez les frais actuels.';
            }
        }

        [$tax, $total] = $this->totals->taxAndTotal($afterDiscount + $shippingTotal);

        return [
            'lines' => $lines,
            'subtotal' => $subtotal,
            'discount_total' => $discountTotal,
            'shipping_title' => $shippingTitle,
            'shipping_total' => $shippingTotal,
            'tax_total' => $tax,
            'total' => $total,
            'errors' => array_values(array_unique($errors)),
        ];
    }

    /**
     * @param  array<int, int>  $quantities
     * @param  array<int, int>  $added
     * @param  array<string, string>|null  $address
     */
    public function handle(Order $order, array $quantities, array $added, ?array $address, bool $recalculateShipping, string $reason = ''): Order
    {
        return DB::transaction(function () use ($order, $quantities, $added, $address, $recalculateShipping, $reason) {
            $order = Order::query()->lockForUpdate()->with('items')->findOrFail($order->id);
            if (! self::editable($order)) {
                throw ValidationException::withMessages(['order' => 'Cette commande ne peut plus être modifiée.']);
            }

            $ids = array_merge(array_keys($added), $order->items->pluck('variant_id')->filter()->all());
            $variants = ProductVariant::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()
                ->load(['product' => fn ($q) => $q->withTrashed()])->keyBy('id');

            $plan = $this->preview($order, $quantities, $added, $address, $recalculateShipping, $variants);
            if ($plan['errors']) {
                throw ValidationException::withMessages(['edit' => $plan['errors'][0]]);
            }

            $before = ['total' => $order->total, 'subtotal' => $order->subtotal, 'shipping_total' => $order->shipping_total];
            $changes = [];

            foreach ($plan['lines'] as $line) {
                $item = $line['item'];
                $variant = $line['variant'];
                $delta = $line['quantity'] - $line['old'];

                if ($item) {
                    $label = $item->title.($item->variant_title ? ' ('.$item->variant_title.')' : '');
                    if ($line['quantity'] === 0) {
                        $item->delete();
                        $changes[] = 'retiré : '.$label.' ×'.$line['old'];
                    } elseif ($delta !== 0) {
                        $item->update(['quantity' => $line['quantity'], 'total' => $item->price * $line['quantity']]);
                        $changes[] = $label.' : '.$line['old'].' → '.$line['quantity'];
                    }
                } else {
                    OrderItem::create([
                        'order_id' => $order->id,
                        'variant_id' => $variant->id,
                        'product_id' => $variant->product_id,
                        'title' => $variant->product->title,
                        'variant_title' => $variant->title(),
                        'sku' => $variant->sku,
                        'price' => $variant->price,
                        'quantity' => $line['quantity'],
                        'total' => $variant->price * $line['quantity'],
                    ]);
                    $changes[] = 'ajouté : '.$variant->product->title.($variant->title() ? ' ('.$variant->title().')' : '').' ×'.$line['quantity'];
                }

                if ($delta !== 0 && $variant && $variant->track_inventory) {
                    $this->stock->by($variant, -$delta, 'order_edit', $order->id);
                }
            }

            $data = [
                'subtotal' => $plan['subtotal'],
                'discount_total' => $plan['discount_total'],
                'shipping_title' => $plan['shipping_title'],
                'shipping_total' => $plan['shipping_total'],
                'tax_total' => $plan['tax_total'],
                'total' => $plan['total'],
            ];
            if ($address !== null && $address != ($order->shipping_address ?? [])) {
                $data['shipping_address'] = $address;
                $changes[] = 'adresse de livraison modifiée';
            }
            if ($plan['shipping_total'] !== $order->shipping_total || $plan['shipping_title'] !== (string) $order->shipping_title) {
                $changes[] = 'livraison : '.$plan['shipping_title'].' '.Money::format($plan['shipping_total']);
            }

            if (! $changes) {
                throw ValidationException::withMessages(['edit' => 'Aucune modification à enregistrer.']);
            }

            // Paid order that now costs more: the balance is due again.
            $balance = $plan['total'] - $order->total;
            if ($order->financial_status === FinancialStatus::Paid && $balance > 0) {
                $data['financial_status'] = FinancialStatus::Pending;
            }
            $order->update($data);

            $message = 'Commande modifiée : '.implode(', ', $changes).'. Total '.Money::format($before['total']).' → '.Money::format($plan['total']).'.';
            if (isset($data['financial_status'])) {
                $message .= ' Solde à encaisser : '.Money::format($balance).'.';
            } elseif ($order->financial_status === FinancialStatus::Paid && $balance < 0) {
                $message .= ' Montant à rendre au client : '.Money::format(-$balance).' (utilisez « Rembourser »).';
            }
            if (trim($reason) !== '') {
                $message .= ' Motif : '.trim($reason);
            }
            $order->addEvent('edited', $message);
            ActivityLog::record('order.edited', $order, ['before' => $before, 'after' => ['total' => $plan['total'], 'subtotal' => $plan['subtotal'], 'shipping_total' => $plan['shipping_total']], 'changes' => $changes]);
            $order->customer?->refreshStats();

            $order = $order->fresh('items');
            EmailTemplates::sendToCustomer('order_edited', $order->email, EmailTemplates::orderVariables($order));

            return $order;
        }, 3);
    }
}
