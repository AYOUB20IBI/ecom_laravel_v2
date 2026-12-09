<?php

namespace App\Models;

use App\Casts\Cents;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Snapshot of a variant at order time. price / total are cents. */
class OrderItem extends Model
{
    use HasFactory;

    protected $fillable = ['order_id', 'variant_id', 'product_id', 'title', 'variant_title', 'sku', 'price', 'quantity', 'refunded_quantity', 'total'];

    protected function casts(): array
    {
        return [
            'price' => Cents::class,
            'total' => Cents::class,
            'quantity' => 'integer',
            'refunded_quantity' => 'integer',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function refundableQuantity(): int
    {
        return max(0, $this->quantity - $this->refunded_quantity);
    }
}
