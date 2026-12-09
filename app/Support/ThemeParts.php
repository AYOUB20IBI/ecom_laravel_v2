<?php

namespace App\Support;

use App\Models\PageTemplate;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Once;

/** Active header / footer built with the page builder (Boutique en ligne › Modèles). */
class ThemeParts
{
    /** @return array{id:int, html:string, css:string, custom_css:string, custom_js:string}|null */
    public static function active(string $kind): ?array
    {
        if (! in_array($kind, PageTemplate::THEME_PARTS, true)) {
            return null;
        }

        return once(fn () => Cache::rememberForever("theme-part.{$kind}", function () use ($kind) {
            $part = PageTemplate::query()->where('kind', $kind)->where('is_active', true)->latest('id')
                ->first(['id', 'html', 'css', 'custom_css', 'custom_js']);

            return $part ? [
                'id' => $part->id,
                'html' => (string) $part->html,
                'css' => (string) $part->css,
                'custom_css' => (string) $part->custom_css,
                'custom_js' => (string) $part->custom_js,
            ] : null;
        }));
    }

    /** Only one active part per kind. */
    public static function activate(PageTemplate $template): void
    {
        DB::transaction(function () use ($template) {
            PageTemplate::query()->where('kind', $template->kind)->whereKeyNot($template->id)->update(['is_active' => false]);
            $template->update(['is_active' => true]);
        });
        self::flush();
    }

    public static function flush(): void
    {
        foreach (PageTemplate::THEME_PARTS as $kind) {
            Cache::forget("theme-part.{$kind}");
        }
        Once::flush();
    }
}
