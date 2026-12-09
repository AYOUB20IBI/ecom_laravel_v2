<?php

namespace App\Support;

/**
 * Product CSV of WooCommerce (Produits › Exporter / Importer in WordPress).
 * Headers in English (what WooCommerce writes and always understands) and in French (French sites).
 */
class WooCommerce
{
    /** key => [English header, French header(s)…]. The first one is written by our export. */
    public const COLUMNS = [
        'id' => ['ID'],
        'type' => ['Type'],
        'sku' => ['SKU', 'UGS'],
        'name' => ['Name', 'Nom'],
        'published' => ['Published', 'Publié'],
        'featured' => ['Is featured?', 'Mis en avant ?', 'Mise en avant ?'],
        'visibility' => ['Visibility in catalog', 'Visibilité dans le catalogue'],
        'short_description' => ['Short description', 'Description courte'],
        'description' => ['Description'],
        'sale_starts' => ['Date sale price starts', 'Date de début de promo'],
        'sale_ends' => ['Date sale price ends', 'Date de fin de promo'],
        'tax_status' => ['Tax status', 'État de la TVA', 'Statut fiscal'],
        'tax_class' => ['Tax class', 'Classe de TVA', 'Classe de taxe'],
        'in_stock' => ['In stock?', 'En stock ?'],
        'stock' => ['Stock'],
        'low_stock' => ['Low stock amount', 'Montant de stock faible', 'Seuil de stock faible'],
        'backorders' => ['Backorders allowed?', 'Autoriser les commandes de produits en rupture ?', 'Commandes en réapprovisionnement autorisées ?'],
        'sold_individually' => ['Sold individually?', 'Vendre individuellement ?', 'Vendu individuellement ?'],
        'weight' => ['Weight (kg)', 'Poids (kg)'],
        'length' => ['Length (cm)', 'Longueur (cm)'],
        'width' => ['Width (cm)', 'Largeur (cm)'],
        'height' => ['Height (cm)', 'Hauteur (cm)'],
        'reviews' => ['Allow customer reviews?', 'Autoriser les avis clients ?'],
        'purchase_note' => ['Purchase note', "Note d'achat"],
        'sale_price' => ['Sale price', 'Tarif promo', 'Prix promo'],
        'regular_price' => ['Regular price', 'Tarif régulier', 'Prix normal'],
        'categories' => ['Categories', 'Catégories'],
        'tags' => ['Tags', 'Étiquettes'],
        'shipping_class' => ['Shipping class', "Classe d'expédition"],
        'images' => ['Images'],
        'external_images' => ['External images', 'Images externes'],
        'download_limit' => ['Download limit', 'Limite de téléchargement'],
        'download_expiry' => ['Download expiry days', "Jours d'expiration du téléchargement"],
        'parent' => ['Parent'],
        'grouped' => ['Grouped products', 'Produits groupés'],
        'upsells' => ['Upsells', 'Montée en gamme', 'Produits suggérés'],
        'cross_sells' => ['Cross-sells', 'Ventes croisées'],
        'external_url' => ['External URL', 'URL externe'],
        'button_text' => ['Button text', 'Libellé du bouton', 'Texte du bouton'],
        'position' => ['Position'],
        'brands' => ['Brands', 'Marques'],
        'attribute1_name' => ['Attribute 1 name', "Nom de l'attribut 1"],
        'attribute1_values' => ['Attribute 1 value(s)', "Valeur(s) de l'attribut 1"],
        'attribute1_visible' => ['Attribute 1 visible', 'Attribut 1 visible'],
        'attribute1_global' => ['Attribute 1 global', 'Attribut 1 global'],
        'attribute2_name' => ['Attribute 2 name', "Nom de l'attribut 2"],
        'attribute2_values' => ['Attribute 2 value(s)', "Valeur(s) de l'attribut 2"],
        'attribute2_visible' => ['Attribute 2 visible', 'Attribut 2 visible'],
        'attribute2_global' => ['Attribute 2 global', 'Attribut 2 global'],
        'attribute3_name' => ['Attribute 3 name', "Nom de l'attribut 3"],
        'attribute3_values' => ['Attribute 3 value(s)', "Valeur(s) de l'attribut 3"],
        'attribute3_visible' => ['Attribute 3 visible', 'Attribut 3 visible'],
        'attribute3_global' => ['Attribute 3 global', 'Attribut 3 global'],
    ];

    /** English headers, as WooCommerce writes them. */
    public static function header(): array
    {
        return array_map(fn (array $labels) => $labels[0], array_values(self::COLUMNS));
    }

    /** Woo lists: « a, b, c » with « \, » for a comma inside a value. */
    public static function split(string $value): array
    {
        $parts = preg_split('/(?<!\\\\),/', $value) ?: [];

        return array_values(array_filter(array_map(fn ($p) => trim(str_replace('\\,', ',', $p)), $parts), fn ($p) => $p !== ''));
    }

    public static function join(array $values): string
    {
        return implode(', ', array_map(fn ($v) => str_replace(',', '\\,', (string) $v), $values));
    }
}
