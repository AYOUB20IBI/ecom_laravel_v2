<?php

namespace App\Support;

use App\Models\ActivityLog;
use App\Models\BlogPost;
use App\Models\Collection;
use App\Models\Customer;
use App\Models\Discount;
use App\Models\DraftOrder;
use App\Models\GiftCard;
use App\Models\Menu;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\Page;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Activity log in French for the « Journal d'activité » screen:
 * « Karim a modifié le produit Caftan brodé », with a link to what changed.
 */
class ActivityPresenter
{
    /** Filter « Section » => action prefixes. */
    public const SECTIONS = [
        'orders' => ['Commandes', ['order.', 'draft_order.', 'return.']],
        'products' => ['Produits et stock', ['product.', 'variant.', 'inventory.', 'collection.', 'category.', 'review.']],
        'customers' => ['Clients', ['customer.']],
        'discounts' => ['Remises et cartes cadeaux', ['discount.', 'gift_card.']],
        'content' => ['Contenu et boutique', ['page.', 'page_template.', 'blog_post.', 'menu.', 'media.', 'metaobject.', 'metaobject_definition.', 'theme.', 'storefront.', 'redirect.', 'email_template.']],
        'settings' => ['Paramètres et équipe', ['settings.', 'shipping.', 'user.', 'metafields.', 'metafield_definition.']],
    ];

    /** Subject of the action: « la commande », « le produit »… */
    private const NOUNS = [
        'order' => 'la commande', 'draft_order' => 'la commande brouillon', 'return' => 'le retour',
        'product' => 'le produit', 'variant' => 'la variante', 'inventory' => 'le stock de', 'collection' => 'la collection',
        'category' => 'la catégorie', 'review' => 'l\'avis', 'customer' => 'le client', 'discount' => 'la remise',
        'gift_card' => 'la carte cadeau', 'page' => 'la page', 'page_template' => 'le modèle de page', 'blog_post' => 'l\'article',
        'menu' => 'le menu', 'media' => 'le fichier', 'metaobject' => 'le métaobjet', 'metaobject_definition' => 'la définition de métaobjet',
        'theme' => 'le thème', 'storefront' => 'la boutique en ligne', 'redirect' => 'la redirection', 'email_template' => 'le modèle d\'e-mail',
        'settings' => 'les paramètres', 'shipping' => 'l\'expédition', 'user' => 'l\'utilisateur', 'metafields' => 'les champs méta',
        'metafield_definition' => 'la définition de champ méta',
    ];

    /** What was done. */
    private const VERBS = [
        'created' => 'a créé', 'updated' => 'a modifié', 'deleted' => 'a supprimé', 'restored' => 'a restauré',
        'exported' => 'a exporté',
        'paid' => 'a marqué comme payée', 'fulfilled' => 'a traité', 'refunded' => 'a remboursé', 'cancelled' => 'a annulé',
        'archived' => 'a archivé', 'edited' => 'a modifié les articles de', 'confirmed' => 'a confirmé', 'confirmation_changed' => 'a changé la confirmation de',
        'completed' => 'a finalisé', 'price_changed' => 'a changé le prix de', 'adjusted' => 'a ajusté',
        'replied' => 'a répondu à', 'invited' => 'a invité', 'password_changed' => 'a changé le mot de passe de',
        'email_changed' => 'a changé l\'e-mail de', 'logged_out_other_devices' => 'a déconnecté les autres appareils de',
        'renamed' => 'a renommé', 'builder_saved' => 'a enregistré dans l\'éditeur', 'editor_changed' => 'a changé l\'éditeur de',
        'visibility_changed' => 'a changé la visibilité de', 'zone_deleted' => 'a supprimé une zone de', 'rate_deleted' => 'a supprimé un tarif de',
        'store_updated' => 'a modifié les informations de la boutique', 'taxes_updated' => 'a modifié les taxes',
        'notifications_updated' => 'a modifié les notifications', 'reviews_updated' => 'a modifié les réglages des avis',
        'received' => 'a reçu', 'closed' => 'a clôturé', 'disabled' => 'a désactivé',
    ];

    /** Actions on several items at once: « a supprimé des produits ». */
    private const BULK_VERBS = [
        'bulk_deleted' => 'a supprimé des', 'bulk_status' => 'a changé le statut de', 'bulk_enabled' => 'a activé des',
        'bulk_disabled' => 'a désactivé des', 'bulk_edited' => 'a modifié en masse des', 'imported' => 'a importé des',
        'import_started' => 'a lancé un import de', 'bulk_' => 'a modifié des',
    ];

    private const PLURALS = [
        'order' => 'commandes', 'product' => 'produits', 'customer' => 'clients', 'collection' => 'collections',
        'discount' => 'remises', 'review' => 'avis', 'page' => 'pages', 'variant' => 'variantes', 'gift_card' => 'cartes cadeaux',
    ];

    /** Verbs that are a whole sentence. */
    private const STANDALONE = ['store_updated', 'taxes_updated', 'notifications_updated', 'reviews_updated'];

    /** Keys holding amounts in cents. */
    private const MONEY_KEYS = ['price', 'compare_at_price', 'cost', 'amount', 'total', 'subtotal', 'balance', 'initial_value', 'value_cents'];

    public static function sectionPrefixes(string $section): array
    {
        return self::SECTIONS[$section][1] ?? [];
    }

    /** « a modifié le produit » */
    public static function sentence(ActivityLog $log): string
    {
        [$domain, $verb] = array_pad(explode('.', $log->action, 2), 2, '');
        if (in_array($verb, self::STANDALONE, true)) {
            return self::VERBS[$verb];
        }
        if (isset(self::BULK_VERBS[$verb]) || str_starts_with($verb, 'bulk_')) {
            $did = self::BULK_VERBS[$verb] ?? self::BULK_VERBS['bulk_'];
            $what = self::PLURALS[$domain] ?? str_replace('_', ' ', $domain);

            return str_ends_with($did, ' de') && preg_match('/^[aeiouyéè]/u', $what) ? substr($did, 0, -2)."d'".$what : $did.' '.$what;
        }
        $did = self::VERBS[$verb] ?? 'a fait « '.str_replace('_', ' ', $verb).' » sur';

        return $did.' '.(self::NOUNS[$domain] ?? str_replace('_', ' ', $domain));
    }

    public static function section(ActivityLog $log): string
    {
        foreach (self::SECTIONS as [$label, $prefixes]) {
            if (Str::startsWith($log->action, $prefixes)) {
                return $label;
            }
        }

        return 'Autre';
    }

    /** Name of the subject (« #1001 », « Caftan brodé »), null when it no longer exists. */
    public static function subjectName(?Model $subject): ?string
    {
        return match (true) {
            $subject === null => null,
            $subject instanceof Order, $subject instanceof DraftOrder, $subject instanceof Customer => $subject->name(),
            $subject instanceof Product, $subject instanceof Collection, $subject instanceof Page, $subject instanceof BlogPost, $subject instanceof Menu => $subject->title,
            $subject instanceof ProductVariant => trim(($subject->product?->title ?? 'Produit').' '.($subject->title() ? '– '.$subject->title() : '')),
            $subject instanceof Discount => $subject->code,
            $subject instanceof GiftCard => '•••• '.$subject->lastCharacters(),
            $subject instanceof OrderReturn => $subject->name(),
            $subject instanceof User => $subject->name,
            default => $subject->getAttributes()['title'] ?? $subject->getAttributes()['name'] ?? null,
        };
    }

    public static function subjectUrl(?Model $subject): ?string
    {
        $can = fn (string $permission) => auth()->user()?->can($permission);

        return match (true) {
            $subject instanceof Order && $can('orders') => route('admin.orders.show', $subject),
            $subject instanceof OrderReturn && $can('orders') => route('admin.orders.show', $subject->order_id),
            $subject instanceof DraftOrder && $can('orders') => route('admin.draft-orders.edit', $subject),
            $subject instanceof Product && $can('products') => route('admin.products.edit', $subject),
            $subject instanceof ProductVariant && $can('products') => route('admin.products.edit', $subject->product_id),
            $subject instanceof Collection && $can('products') => route('admin.collections.edit', $subject),
            $subject instanceof Customer && $can('customers') => route('admin.customers.show', $subject),
            $subject instanceof Discount && $can('discounts') => route('admin.discounts.edit', $subject),
            $subject instanceof GiftCard && $can('discounts') => route('admin.gift-cards.edit', $subject),
            $subject instanceof Page && $can('content') => route('admin.pages.edit', $subject),
            $subject instanceof BlogPost && $can('content') => route('admin.blog.edit', $subject),
            $subject instanceof Menu && $can('content') => route('admin.menus.edit', $subject),
            $subject instanceof User && ! $subject->is_owner && $can('settings') => route('admin.settings.users.edit', $subject),
            default => null,
        };
    }

    /**
     * Details as short lines: « Prix : 640,00 MAD → 590,00 MAD ».
     *
     * @return list<string>
     */
    public static function details(?array $changes, int $max = 8): array
    {
        if (! $changes) {
            return [];
        }

        // { before: {...}, after: {...} } → one line per key.
        if (isset($changes['before'], $changes['after']) && is_array($changes['before']) && is_array($changes['after'])) {
            $lines = [];
            foreach ($changes['after'] as $key => $after) {
                $before = $changes['before'][$key] ?? null;
                if ($before !== $after) {
                    $lines[] = self::label($key).' : '.self::value($key, $before).' → '.self::value($key, $after);
                }
            }

            return array_slice($lines, 0, $max);
        }

        $lines = [];
        foreach ($changes as $key => $value) {
            if (in_array($key, ['updated_at', 'created_at', 'password', 'remember_token'], true)) {
                continue;
            }
            $lines[] = self::label((string) $key).' : '.self::value((string) $key, $value);
        }

        return array_slice($lines, 0, $max);
    }

    private static function label(string $key): string
    {
        return [
            'price' => 'Prix', 'compare_at_price' => 'Prix barré', 'cost' => 'Coût', 'amount' => 'Montant', 'total' => 'Total',
            'stock' => 'Stock', 'change' => 'Variation', 'restock' => 'Remis en stock', 'items' => 'Articles', 'title' => 'Titre',
            'status' => 'Statut', 'ids' => 'Éléments', 'created' => 'Créés', 'updated' => 'Mis à jour', 'errors' => 'Erreurs',
            'reason' => 'Motif', 'note' => 'Note', 'tags' => 'Tags', 'email' => 'E-mail', 'phone' => 'Téléphone', 'code' => 'Code',
            'balance' => 'Solde', 'confirmation_status' => 'Confirmation', 'from' => 'Depuis', 'to' => 'Vers',
        ][$key] ?? Str::ucfirst(str_replace('_', ' ', $key));
    }

    private static function value(string $key, mixed $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }
        if (is_bool($value)) {
            return $value ? 'oui' : 'non';
        }
        if (is_int($value) && in_array($key, self::MONEY_KEYS, true)) {
            return Money::format($value);
        }
        if ($key === 'ids' && is_array($value)) {
            return count($value).' élément(s)';
        }
        if (is_array($value)) {
            return Str::limit(json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '', 120);
        }

        return Str::limit((string) $value, 120);
    }
}
