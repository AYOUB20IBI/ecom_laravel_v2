<?php

namespace App\Models;

use App\Support\AdminNotifier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Avis client sur un produit, modéré par l'équipe (Produits › Avis). */
class ProductReview extends Model
{
    public const STATUSES = ['pending' => 'En attente', 'published' => 'Publié', 'hidden' => 'Masqué'];

    protected $fillable = ['product_id', 'customer_id', 'author_name', 'author_email', 'rating', 'title', 'body', 'status', 'is_verified', 'reply', 'replied_at'];

    protected static function booted(): void
    {
        static::created(fn (ProductReview $review) => AdminNotifier::newReview($review));
    }

    protected $attributes = ['status' => 'pending', 'is_verified' => false];

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'is_verified' => 'boolean',
            'replied_at' => 'datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function scopePublished(Builder $query): void
    {
        $query->where('status', 'published');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function statusTone(): string
    {
        return match ($this->status) {
            'pending' => 'attention',
            'published' => 'success',
            default => 'neutral',
        };
    }
}
