<?php

namespace App\Models;

use App\Casts\Cents;
use App\Models\Concerns\HasMetafields;
use App\Support\CollectionRules;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $price cents
 * @property int|null $compare_at_price cents
 * @property int|null $cost cents
 */
class ProductVariant extends Model
{
    use HasFactory, HasMetafields;

    protected $fillable = [
        'product_id', 'option1', 'option2', 'option3', 'sku', 'barcode', 'price', 'compare_at_price', 'cost',
        'track_inventory', 'continue_selling', 'weight_grams', 'image_id', 'position',
    ];

    protected function casts(): array
    {
        return [
            'price' => Cents::class,
            'compare_at_price' => Cents::class,
            'cost' => Cents::class,
            'track_inventory' => 'boolean',
            'continue_selling' => 'boolean',
            'stock' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        // Price / stock feed automatic collections.
        static::saved(fn (ProductVariant $variant) => CollectionRules::queue($variant->product_id));
        static::deleted(fn (ProductVariant $variant) => CollectionRules::queue($variant->product_id));
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function image(): BelongsTo
    {
        return $this->belongsTo(ProductImage::class, 'image_id');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class, 'variant_id')->latest('id');
    }

    /** "M / Noir" — null for a product without options. */
    public function title(): ?string
    {
        $parts = array_filter([$this->option1, $this->option2, $this->option3], fn ($v) => $v !== null && $v !== '');

        return $parts ? implode(' / ', $parts) : null;
    }

    public function isAvailable(int $quantity = 1): bool
    {
        return ! $this->track_inventory || $this->continue_selling || $this->stock >= $quantity;
    }
}
