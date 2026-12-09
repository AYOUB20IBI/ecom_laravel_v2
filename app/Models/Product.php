<?php

namespace App\Models;

use App\Enums\ProductStatus;
use App\Models\Concerns\HasMetafields;
use App\Models\Concerns\RedirectsOldSlug;
use App\Support\CollectionRules;
use App\Support\Money;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory, HasMetafields, RedirectsOldSlug, SoftDeletes;

    public static function storefrontPrefix(): string
    {
        return '/produits/';
    }

    protected $fillable = [
        'title', 'slug', 'description', 'status', 'vendor', 'product_type', 'tags', 'position',
        'seo_title', 'seo_description', 'seo_image_path', 'seo_image_alt', 'published_at', 'template_id',
    ];

    protected function casts(): array
    {
        return [
            'status' => ProductStatus::class,
            'tags' => 'array',
            'position' => 'integer',
            'published_at' => 'datetime',
        ];
    }

    public function options(): HasMany
    {
        return $this->hasMany(ProductOption::class)->orderBy('position');
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class)->orderBy('position');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(ProductReview::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('position');
    }

    public function featuredImage(): HasOne
    {
        return $this->hasOne(ProductImage::class)->ofMany(['position' => 'min', 'id' => 'min']);
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class)->withTimestamps();
    }

    public function collections(): BelongsToMany
    {
        return $this->belongsToMany(Collection::class)->withPivot('position')->withTimestamps();
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('status', ProductStatus::Active);
    }

    /** Ranked products first (position 1, 2, 3…), then the others from the newest. */
    public function scopeByPosition(Builder $query): void
    {
        $query->orderByRaw('products.position is null')->orderBy('products.position')->orderByDesc('products.id');
    }

    /** Everything a product card needs, in a fixed number of queries. */
    public function scopeForCard(Builder $query): void
    {
        $query->select(['products.id', 'products.title', 'products.slug', 'products.vendor', 'products.created_at'])
            ->with(['images' => fn ($q) => $q->select(['id', 'product_id', 'path', 'external_url', 'alt', 'position'])->where('position', '<=', 1)])
            ->withMin('variants as min_price', 'price')
            ->withMax('variants as max_compare_price', 'compare_at_price')
            ->withExists(['variants as available' => fn ($q) => $q->where(fn ($q) => $q
                ->where('track_inventory', false)->orWhere('continue_selling', true)->orWhere('stock', '>', 0))]);
    }

    public function minPriceCents(): int
    {
        return Money::toCents((string) ($this->min_price ?? '0'));
    }

    public function compareAtCents(): ?int
    {
        $compare = $this->max_compare_price;

        return $compare === null ? null : Money::toCents((string) $compare);
    }

    protected static function booted(): void
    {
        static::saved(function (Product $product) {
            Menu::flushCache();
            CollectionRules::queue($product->id);
        });
        static::deleted(fn () => Menu::flushCache());
        static::restored(fn (Product $product) => CollectionRules::queue($product->id));
    }

    public static function uniqueSlug(string $title, ?int $ignoreId = null): string
    {
        $base = Str::slug($title) ?: 'produit';
        $slug = $base;
        $i = 2;

        while (static::withTrashed()->where('slug', $slug)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
