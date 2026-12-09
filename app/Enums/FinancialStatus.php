<?php

namespace App\Enums;

enum FinancialStatus: string
{
    case Pending = 'pending';
    case Paid = 'paid';
    case PartiallyRefunded = 'partially_refunded';
    case Refunded = 'refunded';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Paiement en attente',
            self::Paid => 'Payée',
            self::PartiallyRefunded => 'Partiellement remboursée',
            self::Refunded => 'Remboursée',
        };
    }

    public function tone(): string
    {
        return $this === self::Pending ? 'warning' : 'neutral';
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $s) => [$s->value => $s->label()])->all();
    }
}
