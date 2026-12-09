<?php

namespace App\Enums;

enum Permission: string
{
    case Orders = 'orders';
    case Products = 'products';
    case Customers = 'customers';
    case Discounts = 'discounts';
    case Content = 'content';
    case Analytics = 'analytics';
    case Settings = 'settings';

    public function label(): string
    {
        return match ($this) {
            self::Orders => 'Commandes',
            self::Products => 'Produits',
            self::Customers => 'Clients',
            self::Discounts => 'Remises',
            self::Content => 'Contenu',
            self::Analytics => 'Analyse',
            self::Settings => 'Paramètres',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Orders => 'Voir, traiter, rembourser et annuler les commandes',
            self::Products => 'Gérer les produits, collections et le stock',
            self::Customers => 'Voir et modifier les clients',
            self::Discounts => 'Créer et modifier les codes promo',
            self::Content => 'Blog, pages, menus, fichiers et boutique en ligne',
            self::Analytics => 'Voir les rapports et statistiques',
            self::Settings => 'Modifier les paramètres et les utilisateurs',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
