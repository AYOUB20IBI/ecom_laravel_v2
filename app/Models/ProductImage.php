<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/** A file in storage (path, WebP) or a link to an image hosted elsewhere (external_url, never downloaded). */
class ProductImage extends Model
{
    public const MAX_URL = 2048;

    protected $fillable = ['product_id', 'path', 'external_url', 'alt', 'position'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function url(): string
    {
        return $this->external_url ?: Storage::disk('public')->url((string) $this->path);
    }

    public function isExternal(): bool
    {
        return (bool) $this->external_url;
    }

    /**
     * A usable external image link, or null: https only (the shop is served in https and its
     * Content-Security-Policy allows https images), no credentials, no local address.
     */
    public static function externalUrl(?string $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '' || mb_strlen($url) > self::MAX_URL || ! filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }

        $parts = parse_url($url);
        $host = strtolower($parts['host'] ?? '');
        if (strtolower($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || $host === '' || $host === 'localhost' || str_ends_with($host, '.localhost')
            || (filter_var($host, FILTER_VALIDATE_IP) && ! filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE))) {
            return null;
        }

        return $url;
    }
}
