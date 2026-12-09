<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * URL redirect (301), used when a storefront page is not found: an old WooCommerce link,
 * a renamed product… Created by hand (Contenu › Redirections) or when a slug changes.
 */
class Redirect extends Model
{
    protected $fillable = ['from_path', 'to_path', 'hits', 'last_hit_at'];

    protected function casts(): array
    {
        return ['hits' => 'integer', 'last_hit_at' => 'datetime'];
    }

    /** Paths that are never redirected (admin, Livewire, auth…). */
    public const RESERVED = ['/admin', '/livewire', '/login', '/logout', '/register', '/up', '/storage', '/build', '/settings'];

    /** « https://shop.ma/Ancien-Lien/?x=1 » → « /ancien-lien ». Null when not a usable path. */
    public static function normalizeFrom(string $value): ?string
    {
        $value = trim($value);
        if (preg_match('#^https?://#i', $value)) {
            $value = (string) parse_url($value, PHP_URL_PATH);
        }
        $path = '/'.trim(rawurldecode(strtok($value, '?#') ?: ''), '/');
        $path = mb_strtolower(preg_replace('#/+#', '/', $path) ?? $path);

        if ($path === '/' || mb_strlen($path) > 255 || preg_match('/[\s<>"\\\\]/u', $path)) {
            return null;
        }
        foreach (self::RESERVED as $reserved) {
            if ($path === $reserved || str_starts_with($path, $reserved.'/')) {
                return null;
            }
        }

        return $path;
    }

    /** Target: a path of the store (« /produits/caftan ») or an https link. Null when not allowed. */
    public static function normalizeTo(string $value): ?string
    {
        $value = trim($value);
        if (preg_match('#^https://#i', $value)) {
            $parts = parse_url($value);

            return ! empty($parts['host']) && ! isset($parts['user']) && mb_strlen($value) <= 500 && ! preg_match('/[\s<>"]/', $value) ? $value : null;
        }
        if (! str_starts_with($value, '/') || str_starts_with($value, '//') || mb_strlen($value) > 500 || preg_match('/[\s<>"\\\\]/', $value)) {
            return null;
        }

        return $value;
    }

    public static function findFor(string $path): ?self
    {
        $from = self::normalizeFrom($path);

        return $from ? self::query()->where('from_path', $from)->first() : null;
    }

    /** A slug changed: the old link leads to the new one (and older links too, without chains). */
    public static function forSlugChange(string $prefix, string $old, string $new): void
    {
        $from = self::normalizeFrom($prefix.$old);
        $to = $prefix.$new;
        if (! $from || $old === $new) {
            return;
        }

        self::query()->where('from_path', self::normalizeFrom($to))->delete(); // the new link is a real page again
        self::query()->where('to_path', $from)->update(['to_path' => $to]); // no chain a → b → c
        self::query()->updateOrCreate(['from_path' => $from], ['to_path' => $to]);
    }

    public function isExternal(): bool
    {
        return Str::startsWith($this->to_path, 'https://');
    }
}
