<?php

namespace App\Models;

use App\Enums\CollectionSort;
use App\Models\Concerns\HasMetafields;
use App\Models\Concerns\RedirectsOldSlug;
use App\Support\CollectionRules;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Collection extends Model
{
    use HasFactory, HasMetafields, RedirectsOldSlug;

    public static function storefrontPrefix(): string
    {
        return '/collections/';
    }

    protected $fillable = ['title', 'slug', 'type', 'rules', 'rules_match_all', 'description', 'image_path', 'sort_order', 'is_published', 'seo_title', 'seo_description', 'seo_image_path', 'seo_image_alt', 'template_id'];

    protected $attributes = ['type' => 'manual', 'rules_match_all' => true];

    protected function casts(): array
    {
        return [
            'sort_order' => CollectionSort::class,
            'is_published' => 'boolean',
            'rules' => 'array',
            'rules_match_all' => 'boolean',
        ];
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class)->withPivot('position')->withTimestamps()->orderByPivot('position');
    }

    public function isAutomatic(): bool
    {
        return $this->type === 'automatic';
    }

    public function imageUrl(): ?string
    {
        return $this->image_path ? Storage::disk('public')->url($this->image_path) : null;
    }

    protected static function booted(): void
    {
        static::saved(function () {
            Menu::flushCache();
            CollectionRules::flush();
        });
        static::deleted(function () {
            Menu::flushCache();
            CollectionRules::flush();
        });
    }

    public static function uniqueSlug(string $title, ?int $ignoreId = null): string
    {
        $base = Str::slug($title) ?: 'collection';
        $slug = $base;
        $i = 2;

        while (static::where('slug', $slug)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
