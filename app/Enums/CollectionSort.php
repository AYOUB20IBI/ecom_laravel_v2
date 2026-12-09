<?php

namespace App\Enums;

enum CollectionSort: string
{
    case Manual = 'manual';
    case BestSelling = 'best_selling';
    case PriceAsc = 'price_asc';
    case PriceDesc = 'price_desc';
    case Newest = 'newest';
    case Position = 'position';

    public function label(): string
    {
        return match ($this) {
            self::Manual => 'Manuel',
            self::BestSelling => 'Meilleures ventes',
            self::PriceAsc => 'Prix croissant',
            self::PriceDesc => 'Prix décroissant',
            self::Newest => 'Nouveautés',
            self::Position => 'Position des produits',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $s) => [$s->value => $s->label()])->all();
    }
}
