<?php

namespace App\Models;

use App\Support\Theme;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Once;

class Setting extends Model
{
    protected $fillable = ['key', 'value'];

    protected function casts(): array
    {
        return ['value' => 'array'];
    }

    /** Defaults for every settings group. */
    public static function defaults(): array
    {
        return [
            'store' => [
                'name' => config('app.name'),
                'email' => 'contact@example.com',
                'phone' => '',
                'address' => '',
                'currency' => 'MAD',
                'logo' => null,
                'icon' => null,
            ],
            'taxes' => ['rate' => 20, 'prices_include_tax' => true],
            'checkout' => ['guest_checkout' => true, 'require_phone' => true],
            'reviews' => ['auto_publish' => false],
            'storefront' => [
                'visibility' => 'public', // public | private (only signed-in staff see the store)
                'private_message' => 'Notre boutique ouvre bientôt. Revenez vite !',
                'theme_name' => 'Atelier',
                'home_page_id' => null,
                'product_template_id' => null, // Modèle « Fiche produit » par défaut (null = thème)
                'collection_template_id' => null, // null = sections du thème, sinon une page (b7al WordPress « page statique »)
            ],
            'notifications' => [
                'order_confirmation' => true,
                'shipping_confirmation' => true,
                'order_cancelled' => true,
                'refund' => true,
                'welcome' => true,
                'order_confirmed' => true,
                'order_edited' => true,
                'return_created' => true,
                'return_received' => true,
                'gift_card_issued' => true,
                'staff_email' => '',
                'staff_new_order' => true,
                'staff_order_declined' => false,
                'staff_low_stock' => false,
                'staff_new_review' => false,
                'staff_new_return' => false,
                'staff_feed_failed' => true,
                'recipients' => [],
                'low_stock_threshold' => 5,
            ],
            'google' => [
                'verification' => '', // Search Console: content of the google-site-verification tag
                'site_verified_at' => null,
                'ga_id' => '', // Google Analytics 4: G-XXXXXXX
                'gtm_id' => '', // Google Tag Manager: GTM-XXXXXX
                'track_ecommerce' => true, // view_item, view_item_list, search events
                'merchant_id' => '',
                'feed_key' => '', // secret key of the Google Shopping feed URL
                'llms_enabled' => true, // /llms.txt: the store explained to AI assistants
                'llms_summary' => '',
                'block_ai_training' => false, // robots.txt: GPTBot, ClaudeBot, Google-Extended, CCBot…
            ],
            'theme' => [
                'primary_color' => '#1a1a1a',
                'accent_color' => '#008060',
                'background_color' => '#ffffff',
                'font' => 'Inter',
                'heading_font' => 'Inter',
                'announcement' => 'Livraison partout au Maroc',
                'home_sections' => Theme::defaultSections(),
            ],
        ];
    }

    /** @return array<string, mixed> */
    public static function group(string $key): array
    {
        // Memoized per request (layouts read settings many times), cached forever across requests.
        return once(fn () => self::loadGroup($key));
    }

    /** @return array<string, mixed> */
    private static function loadGroup(string $key): array
    {
        $stored = Cache::rememberForever("settings.{$key}", fn () => self::query()->where('key', $key)->value('value'));

        if (is_string($stored)) {
            $stored = json_decode($stored, true);
        }

        return array_replace(self::defaults()[$key] ?? [], (array) $stored);
    }

    public static function get(string $path, mixed $default = null): mixed
    {
        [$group, $field] = array_pad(explode('.', $path, 2), 2, null);
        $values = self::group($group);

        return $field === null ? $values : data_get($values, $field, $default);
    }

    /** @param  array<string, mixed>  $value */
    public static function put(string $key, array $value): void
    {
        self::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forget("settings.{$key}");
        Once::flush();
    }
}
