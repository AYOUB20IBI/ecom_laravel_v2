<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * Navigation menus. Items are stored as references (type + id) and resolved to
 * URLs at render time, so renaming a product / collection / page never breaks a link.
 * items: [{label, type: url|page|collection|product|home|search, ref, url, mega?, children: [...]}] — 3 levels.
 * mega (top level only): {enabled, layout: columns|feature, images: [{path, title, url}]}
 */
class Menu extends Model
{
    protected $fillable = ['handle', 'title', 'items'];

    public const TYPES = [
        'home' => 'Accueil',
        'collection' => 'Collection',
        'product' => 'Produit',
        'page' => 'Page',
        'search' => 'Recherche',
        'url' => 'Lien web',
    ];

    /** Méga menu layouts: sub-items as columns, or one big picture with the links beside it. */
    public const MEGA_LAYOUTS = ['columns' => 'Colonnes de liens', 'feature' => 'Grande image et liens'];

    public static function blankMega(): array
    {
        return ['enabled' => false, 'layout' => 'columns', 'images' => []];
    }

    /** Whitelisted méga menu settings (types, lengths, max 4 images). */
    public static function normalizeMega(mixed $mega): array
    {
        $mega = is_array($mega) ? $mega : [];
        $images = array_values(array_filter(is_array($mega['images'] ?? null) ? $mega['images'] : [], 'is_array'));

        return [
            'enabled' => (bool) ($mega['enabled'] ?? false),
            'layout' => array_key_exists($mega['layout'] ?? '', self::MEGA_LAYOUTS) ? $mega['layout'] : 'columns',
            'images' => array_map(fn ($i) => [
                'path' => mb_substr((string) ($i['path'] ?? ''), 0, 255),
                'title' => mb_substr(trim((string) ($i['title'] ?? '')), 0, 80),
                'url' => mb_substr(trim((string) ($i['url'] ?? '')), 0, 500),
            ], array_slice($images, 0, 4)),
        ];
    }

    protected function casts(): array
    {
        return ['items' => 'array'];
    }

    protected static function booted(): void
    {
        static::saved(fn () => self::flushCache());
        static::deleted(fn () => self::flushCache());
    }

    public static function flushCache(): void
    {
        foreach (['main-menu', 'footer'] as $handle) {
            Cache::forget("menu.{$handle}");
        }
        foreach (self::query()->pluck('handle') as $handle) {
            Cache::forget("menu.{$handle}");
        }
    }

    /** Resolved items [{label, url, children}] for the storefront, cached. */
    public static function resolved(string $handle): array
    {
        return once(fn () => Cache::rememberForever("menu.{$handle}", function () use ($handle) {
            $items = self::query()->where('handle', $handle)->value('items');
            $items = is_string($items) ? json_decode($items, true) : ($items ?? []);

            return self::resolveItems($items);
        }));
    }

    /** @param  list<array<string, mixed>>  $items */
    public static function resolveItems(array $items): array
    {
        $ids = ['collection' => [], 'product' => [], 'page' => []];
        $walk = function (array $items) use (&$walk, &$ids) {
            foreach ($items as $item) {
                if (isset($ids[$item['type'] ?? '']) && ! empty($item['ref'])) {
                    $ids[$item['type']][] = (int) $item['ref'];
                }
                $walk($item['children'] ?? []);
            }
        };
        $walk($items);

        $slugs = [
            'collection' => $ids['collection'] ? Collection::whereIn('id', $ids['collection'])->where('is_published', true)->pluck('slug', 'id') : collect(),
            'product' => $ids['product'] ? Product::whereIn('id', $ids['product'])->where('status', 'active')->pluck('slug', 'id') : collect(),
            'page' => $ids['page'] ? Page::whereIn('id', $ids['page'])->where('is_published', true)->pluck('slug', 'id') : collect(),
        ];

        $map = function (array $items) use (&$map, $slugs) {
            $out = [];
            foreach ($items as $item) {
                $type = $item['type'] ?? 'url';
                $url = match ($type) {
                    'home' => '/',
                    'search' => '/recherche',
                    'collection' => isset($slugs['collection'][$item['ref'] ?? 0]) ? '/collections/'.$slugs['collection'][$item['ref']] : null,
                    'product' => isset($slugs['product'][$item['ref'] ?? 0]) ? '/produits/'.$slugs['product'][$item['ref']] : null,
                    'page' => isset($slugs['page'][$item['ref'] ?? 0]) ? '/pages/'.$slugs['page'][$item['ref']] : null,
                    default => self::safeUrl($item['url'] ?? null),
                };

                if ($url !== null) {
                    $out[] = ['label' => (string) ($item['label'] ?? ''), 'url' => $url, 'children' => $map($item['children'] ?? []), 'mega' => self::resolveMega($item['mega'] ?? null)];
                }
            }

            return $out;
        };

        return $map($items);
    }

    /** Storefront méga menu: null when off, else layout + images with public URLs. */
    private static function resolveMega(mixed $mega): ?array
    {
        $mega = self::normalizeMega($mega);
        if (! $mega['enabled']) {
            return null;
        }

        return [
            'layout' => $mega['layout'],
            'images' => array_values(array_filter(array_map(fn ($i) => $i['path'] === '' ? null : [
                'src' => Storage::disk('public')->url($i['path']),
                'title' => $i['title'],
                'url' => self::safeUrl($i['url']),
            ], $mega['images']))),
        ];
    }

    /** Only http(s), mailto, tel and relative links — never javascript:. */
    public static function safeUrl(?string $url): ?string
    {
        $url = trim((string) $url);

        if ($url === '') {
            return null;
        }

        if (str_starts_with($url, '/') && ! str_starts_with($url, '//')) {
            return $url;
        }

        return preg_match('#^(https?://|mailto:|tel:)#i', $url) ? $url : null;
    }
}
