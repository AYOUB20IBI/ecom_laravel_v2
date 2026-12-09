<?php

namespace App\Actions;

use App\Models\ActivityLog;
use App\Models\InventoryMovement;
use App\Models\ProductVariant;
use App\Support\AdminNotifier;
use Illuminate\Support\Facades\DB;

/**
 * The only place that changes `product_variants.stock`.
 * Locks the row, writes an inventory movement (and an activity log for manual changes).
 */
class AdjustStock
{
    public function by(ProductVariant|int $variant, int $change, string $reason = 'manual', ?int $orderId = null): ProductVariant
    {
        $id = $variant instanceof ProductVariant ? $variant->id : $variant;

        return DB::transaction(function () use ($id, $change, $reason, $orderId) {
            $variant = ProductVariant::query()->lockForUpdate()->findOrFail($id);

            if ($change === 0) {
                return $variant;
            }

            $before = $variant->stock;
            $variant->stock += $change;
            $variant->save();

            $threshold = AdminNotifier::lowStockThreshold();
            if ($variant->track_inventory && ! in_array($reason, ['import', 'sync'], true) && $before > $threshold && $variant->stock <= $threshold) {
                AdminNotifier::lowStock($variant);
            }

            InventoryMovement::create([
                'variant_id' => $variant->id,
                'change' => $change,
                'stock_after' => $variant->stock,
                'reason' => $reason,
                'order_id' => $orderId,
                'user_id' => auth()->id(),
            ]);

            if ($reason === 'manual') {
                ActivityLog::record('inventory.adjusted', $variant, ['change' => $change, 'stock' => $variant->stock]);
            }

            return $variant;
        }, 3);
    }

    /** Set an absolute quantity (stock screen / product form). */
    public function set(ProductVariant|int $variant, int $quantity, string $reason = 'manual'): ProductVariant
    {
        $id = $variant instanceof ProductVariant ? $variant->id : $variant;

        return DB::transaction(function () use ($id, $quantity, $reason) {
            $current = ProductVariant::query()->lockForUpdate()->findOrFail($id);

            return $this->by($current, $quantity - $current->stock, $reason);
        }, 3);
    }
}
