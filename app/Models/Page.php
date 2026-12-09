<?php

namespace App\Models;

use App\Models\Concerns\HasMetafields;
use App\Models\Concerns\RedirectsOldSlug;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Page extends Model
{
    use HasFactory, HasMetafields, RedirectsOldSlug;

    public static function storefrontPrefix(): string
    {
        return '/pages/';
    }

    protected $fillable = ['title', 'slug', 'editor', 'body', 'builder', 'builder_css', 'custom_css', 'custom_js', 'is_published', 'seo_title', 'seo_description', 'seo_image_path', 'seo_image_alt'];

    protected $attributes = ['editor' => 'rich'];

    protected function casts(): array
    {
        return ['is_published' => 'boolean', 'builder' => 'array'];
    }

    /** The page shown at « / » instead of the theme sections (null = sections du thème). */
    public static function homeId(): ?int
    {
        $id = Setting::get('storefront.home_page_id');

        return $id ? (int) $id : null;
    }

    /** The published page used as home page, if any. */
    public static function home(): ?self
    {
        $id = static::homeId();

        return $id ? static::query()->whereKey($id)->where('is_published', true)->first() : null;
    }

    public static function setHome(?int $id): void
    {
        Setting::put('storefront', array_replace(Setting::group('storefront'), ['home_page_id' => $id]));
    }

    public function isHome(): bool
    {
        return $this->exists && $this->id === static::homeId();
    }

    public function usesBuilder(): bool
    {
        return $this->editor === 'builder';
    }

    protected static function booted(): void
    {
        static::saved(fn () => Menu::flushCache());
        static::deleted(function (Page $page) {
            Menu::flushCache();
            if ($page->id === static::homeId()) {
                static::setHome(null); // back to the theme sections
            }
        });
    }

    public static function uniqueSlug(string $title, ?int $ignoreId = null): string
    {
        $base = Str::slug($title) ?: 'page';
        $slug = $base;
        $i = 2;

        while (static::where('slug', $slug)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
