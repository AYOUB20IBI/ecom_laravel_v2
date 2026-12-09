<?php

namespace App\Models;

use App\Support\FooterStarter;
use App\Support\ThemeParts;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Modèle du constructeur (b7al Elementor): page entière, section, en-tête, pied de page
 * ou carte (répétée par les widgets Grille / Carrousel de boucle).
 * One header and one footer can be active: they replace the default storefront ones.
 */
class PageTemplate extends Model
{
    public const KINDS = ['page' => 'Page', 'section' => 'Section', 'header' => 'En-tête', 'footer' => 'Pied de page', 'card' => 'Carte', 'product' => 'Fiche produit', 'collection' => 'Page collection'];

    /** Mise en page of a product / collection page (dynamic blocks, see LayoutTemplate). */
    public const LAYOUTS = ['product', 'collection'];

    /** Data a card template (kind "card") displays inside a loop grid / carousel. */
    public const CARD_SOURCES = ['products' => 'Produits', 'collections' => 'Collections', 'posts' => 'Articles', 'pages' => 'Pages'];

    public const THEME_PARTS = ['header', 'footer'];

    /** Starting point of a new header / footer (dynamic widgets, editable in the builder). */
    public const STARTERS = [
        'header' => [
            'html' => '<div class="ce-header-bar"><div data-ce-widget="menu" data-ce-handle="main-menu" data-ce-layout="horizontal"></div><div data-ce-widget="logo"></div><div data-ce-widget="icons"></div></div>',
            'css' => '.ce-header-bar{display:grid;grid-template-columns:1fr auto 1fr;align-items:center;gap:16px;max-width:1280px;margin:0 auto;padding:12px 24px;background-color:var(--store-bg);border-bottom:1px solid rgba(0,0,0,.06)}',
        ],
        // White header with top bar, centered logo and méga menu (transparent on the homepage).
        'header_mega' => [
            'html' => '<div class="ce-hdr" data-ce-sticky="true" data-ce-transparent="home" data-ce-topbar-hide="true"><div class="ce-hdr__top"><p class="ce-hdr__top-text">Nouvelle collection d\'hiver · Livraison offerte dès 500 MAD</p></div><div class="ce-hdr__main"><div class="ce-hdr__left"><div data-ce-widget="megamenu" data-ce-handle="main-menu" data-ce-layout="drawer"></div><a class="ce-hdr__link" href="/pages/notre-histoire">Notre histoire</a><a class="ce-hdr__link" href="/pages/services">Les services</a></div><div class="ce-hdr__logo"><div data-ce-widget="logo"></div></div><div class="ce-hdr__right"><div data-ce-widget="icons"></div></div></div><div class="ce-hdr__nav"><div data-ce-widget="megamenu" data-ce-handle="main-menu" data-ce-layout="bar"></div></div></div>',
            'css' => '.ce-hdr__top{background-color:var(--store-primary);color:#fff;text-align:center;font-size:13px;letter-spacing:.02em}.ce-hdr__top-text{margin:0;padding:9px 16px}.ce-hdr__main{display:grid;grid-template-columns:1fr auto 1fr;align-items:center;gap:16px;max-width:1440px;margin:0 auto;padding:16px 40px 4px}.ce-hdr__left{display:flex;align-items:center;gap:28px}.ce-hdr__link{color:inherit;font-size:13px;font-weight:600;letter-spacing:.1em;text-transform:uppercase;text-decoration:none}.ce-hdr__link:hover{text-decoration:underline;text-underline-offset:6px}.ce-hdr__logo{display:flex;justify-content:center}.ce-hdr__right{display:flex;justify-content:flex-end}.ce-hdr__nav{display:flex;justify-content:center;padding:4px 40px 0}.ce-header.is-transparent:not(.is-scrolled):not(.has-menu-open):not(:hover):not(:focus-within) .ce-hdr__top{background-color:transparent}@media (max-width:1023px){.ce-hdr__main{padding:10px 16px}.ce-hdr__link{display:none}.ce-hdr__nav{display:none}}',
        ],
        'footer' => [
            'html' => '<div class="ce-footer-grid"><div class="ce-footer-col"><div data-ce-widget="logo"></div><div data-ce-widget="store" data-ce-field="address"></div></div><div class="ce-footer-col"><h3 class="ce-footer-title">Liens</h3><div data-ce-widget="menu" data-ce-handle="footer" data-ce-layout="vertical"></div></div><div class="ce-footer-col"><h3 class="ce-footer-title">Contact</h3><div data-ce-widget="store" data-ce-field="email"></div><div data-ce-widget="store" data-ce-field="phone"></div></div></div><div class="ce-footer-bottom"><div data-ce-widget="copyright"></div></div>',
            'css' => '.ce-footer-grid{display:flex;flex-wrap:wrap;gap:40px;max-width:1280px;margin:0 auto;padding:56px 24px;font-size:14px;color:rgba(0,0,0,.7)}.ce-footer-col{flex:1 1 220px;display:flex;flex-direction:column;gap:8px}.ce-footer-title{margin:0 0 4px;font-size:12px;font-weight:600;letter-spacing:.14em;text-transform:uppercase;color:rgba(0,0,0,.5)}.ce-footer-bottom{border-top:1px solid rgba(0,0,0,.06);padding:20px;text-align:center;font-size:12px;color:rgba(0,0,0,.45)}',
        ],
        // Engagements, newsletter, cartes, accordéon, paiement, réseaux, texte SEO (responsive).
        'footer_full' => ['html' => FooterStarter::HTML, 'css' => FooterStarter::CSS],
    ];

    protected $fillable = ['name', 'kind', 'source', 'is_active', 'project', 'html', 'css', 'custom_css', 'custom_js', 'user_id'];

    protected $attributes = ['is_active' => false];

    protected function casts(): array
    {
        return ['project' => 'array', 'is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saved(fn () => ThemeParts::flush());
        static::deleted(fn () => ThemeParts::flush());
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isCard(): bool
    {
        return $this->kind === 'card';
    }

    public function cardSource(): string
    {
        return array_key_exists((string) $this->source, self::CARD_SOURCES) ? $this->source : 'products';
    }

    public function isLayout(): bool
    {
        return in_array($this->kind, self::LAYOUTS, true);
    }

    public function isThemePart(): bool
    {
        return in_array($this->kind, self::THEME_PARTS, true);
    }
}
