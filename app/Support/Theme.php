<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Str;

/** Storefront theme: fonts and home page section types (stored in settings.theme). */
class Theme
{
    public const FONTS = [
        'Inter' => 'Inter',
        'DM Sans' => 'DM Sans',
        'Poppins' => 'Poppins',
        'Montserrat' => 'Montserrat',
        'Playfair Display' => 'Playfair Display',
        'Cormorant Garamond' => 'Cormorant Garamond',
        'Raleway' => 'Raleway',
        'Open Sans' => 'Open Sans',
        'Lato' => 'Lato',
    ];

    public const SECTIONS = [
        'banner' => ['label' => 'Bannière', 'icon' => 'photo'],
        'featured_collection' => ['label' => 'Collection en vedette', 'icon' => 'tag'],
        'collection_list' => ['label' => 'Liste de collections', 'icon' => 'rectangle-stack'],
        'image_text' => ['label' => 'Image avec texte', 'icon' => 'newspaper'],
        'rich_text' => ['label' => 'Texte riche', 'icon' => 'document-text'],
        'newsletter' => ['label' => 'Newsletter', 'icon' => 'envelope'],
    ];

    public const MAX_SECTIONS = 20;

    /** @return array{id: string, type: string, enabled: bool, settings: array<string, mixed>} */
    public static function newSection(string $type): array
    {
        $settings = match ($type) {
            'banner' => ['heading' => 'Bienvenue dans notre boutique', 'text' => 'Découvrez nos nouveautés, livrées partout au Maroc.', 'button_label' => 'Découvrir', 'button_url' => '/collections/all', 'image_path' => null],
            'featured_collection' => ['heading' => 'Nos produits', 'collection_id' => null, 'limit' => 8],
            'collection_list' => ['heading' => 'Nos collections', 'collection_ids' => []],
            'image_text' => ['heading' => 'Notre histoire', 'text' => 'Racontez ce qui rend votre marque unique.', 'button_label' => '', 'button_url' => '', 'image_path' => null, 'image_position' => 'left'],
            'rich_text' => ['heading' => 'À propos', 'text' => 'Partagez des informations sur votre marque avec vos clients.'],
            'newsletter' => ['heading' => 'Inscrivez-vous à notre newsletter', 'text' => 'Recevez nos offres et nouveautés en avant-première.'],
            default => [],
        };

        return ['id' => (string) Str::uuid(), 'type' => $type, 'enabled' => true, 'settings' => $settings];
    }

    /** Sections shown on a fresh store. */
    public static function defaultSections(): array
    {
        return [self::newSection('banner'), self::newSection('featured_collection'), self::newSection('rich_text')];
    }

    /**
     * Fonts a builder stylesheet asks for (font-family: "Raleway"…), among the store fonts:
     * their stylesheet URLs, so a header / footer / page keeps its own typography.
     *
     * @param  list<string>  $except  fonts already loaded (the theme's)
     * @return list<string>
     */
    public static function fontUrlsIn(?string $css, array $except = []): array
    {
        $css = (string) $css;
        $urls = [];
        foreach (array_keys(self::FONTS) as $font) {
            // In a font-family declaration or a custom property (--ft-title:"Raleway",…).
            $name = preg_quote($font, '/');
            $used = preg_match('/font-family\s*:[^;}]*\b'.$name.'\b/i', $css) || preg_match('/--[\w-]+\s*:\s*["\']?'.$name.'\b/i', $css);
            if ($used && ! in_array($font, $except, true)) {
                $urls[] = self::fontUrl($font);
            }
        }

        return $urls;
    }

    /** Bunny Fonts stylesheet URL for the chosen font. */
    public static function fontUrl(string $font): string
    {
        $font = array_key_exists($font, self::FONTS) ? $font : 'Inter';

        return 'https://fonts.bunny.net/css?family='.Str::slug($font).':400,500,600,700&display=swap';
    }

    public static function safeColor(?string $color, string $fallback): string
    {
        return is_string($color) && preg_match('/^#[0-9a-fA-F]{6}$/', $color) ? $color : $fallback;
    }

    /** @return array{font: string, heading_font: string, primary: string, accent: string, background: string} */
    public static function current(): array
    {
        $theme = Setting::group('theme');
        $font = array_key_exists($theme['font'] ?? '', self::FONTS) ? $theme['font'] : 'Inter';

        return [
            'font' => $font,
            'heading_font' => array_key_exists($theme['heading_font'] ?? '', self::FONTS) ? $theme['heading_font'] : $font,
            'primary' => self::safeColor($theme['primary_color'] ?? null, '#1a1a1a'),
            'accent' => self::safeColor($theme['accent_color'] ?? null, '#008060'),
            'background' => self::safeColor($theme['background_color'] ?? null, '#ffffff'),
        ];
    }

    /** Store look inside the page builder canvas (same variables as the storefront layout). */
    public static function canvasCss(): string
    {
        $t = self::current();

        return ":root{--store-primary:{$t['primary']};--store-accent:{$t['accent']};--store-bg:{$t['background']};--store-radius:14px;"
            ."--store-font:'{$t['font']}',ui-sans-serif,system-ui,sans-serif;--store-heading-font:'{$t['heading_font']}',ui-sans-serif,system-ui,sans-serif}"
            .'body{font-family:var(--store-font);background:var(--store-bg);color:#1a1a1a;margin:0}'
            .'h1,h2,h3{font-family:var(--store-heading-font)}';
    }

    /** @return list<string> */
    public static function fontUrls(): array
    {
        $t = self::current();

        return array_values(array_unique([self::fontUrl($t['font']), self::fontUrl($t['heading_font'])]));
    }
}
