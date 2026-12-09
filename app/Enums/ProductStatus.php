<?php

namespace App\Enums;

enum ProductStatus: string
{
    case Active = 'active';
    case Draft = 'draft';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Actif',
            self::Draft => 'Brouillon',
            self::Archived => 'Archivé',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Active => 'success',
            self::Draft => 'info',
            self::Archived => 'neutral',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $s) => [$s->value => $s->label()])->all();
    }
}
