<?php

namespace App\Models;

use App\Models\Concerns\HasMetafields;
use App\Models\Concerns\RedirectsOldSlug;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class BlogPost extends Model
{
    use HasFactory, HasMetafields, RedirectsOldSlug;

    public static function storefrontPrefix(): string
    {
        return '/blog/';
    }

    protected $fillable = ['title', 'slug', 'excerpt', 'body', 'image_path', 'status', 'published_at', 'tags', 'seo_title', 'seo_description', 'seo_image_path', 'seo_image_alt', 'author_id'];

    protected function casts(): array
    {
        return ['published_at' => 'datetime', 'tags' => 'array'];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function scopePublished(Builder $query): void
    {
        $query->where('status', 'published')->where('published_at', '<=', now());
    }

    public function imageUrl(): ?string
    {
        return $this->image_path ? Storage::disk('public')->url($this->image_path) : null;
    }

    public static function uniqueSlug(string $title, ?int $ignoreId = null): string
    {
        $base = Str::slug($title) ?: 'article';
        $slug = $base;
        $i = 2;

        while (static::where('slug', $slug)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
