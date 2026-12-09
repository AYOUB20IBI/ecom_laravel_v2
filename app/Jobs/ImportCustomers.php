<?php

namespace App\Jobs;

use App\Models\Customer;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Customers import (queue), same file as the export, matched by e-mail.
 * Orders, amount spent and account are computed by the store: those columns are ignored.
 * Imported customers have no password (they can create one with « Mot de passe oublié »).
 */
class ImportCustomers extends CsvImport
{
    public const COLUMNS = [
        'first_name' => 'Prénom',
        'last_name' => 'Nom',
        'email' => 'E-mail',
        'phone' => 'Téléphone',
        'address1' => 'Adresse',
        'address2' => 'Complément',
        'city' => 'Ville',
        'zip' => 'Code postal',
        'country' => 'Pays',
        'accepts_marketing' => 'Marketing',
        'tags' => 'Tags',
        'note' => 'Note',
        'orders_count' => 'Commandes',
        'total_spent' => 'Montant dépensé',
        'account' => 'Compte',
        'created_at' => 'Créé le',
    ];

    public static function taskType(): string
    {
        return 'customers.import';
    }

    public static function label(): string
    {
        return 'Import des clients';
    }

    protected function logAction(): string
    {
        return 'customer.imported';
    }

    protected function columns(): array
    {
        return self::COLUMNS;
    }

    protected function groupKey(array $row): string
    {
        return Str::lower(trim($row['email'] ?? ''));
    }

    protected function importItem(string $handle, array $rows): bool
    {
        $row = $rows[0];
        if (! filter_var($handle, FILTER_VALIDATE_EMAIL) || mb_strlen($handle) > 190) {
            throw new InvalidArgumentException('e-mail invalide');
        }

        $customer = Customer::firstOrNew(['email' => $handle]);
        $created = ! $customer->exists;

        $fill = [
            'first_name' => Str::limit(strip_tags($row['first_name'] ?? ''), 80, ''),
            'last_name' => Str::limit(strip_tags($row['last_name'] ?? ''), 80, ''),
            'phone' => ImportOrders::phone($row['phone'] ?? ''),
            'note' => Str::limit(strip_tags($row['note'] ?? ''), 5000, '') ?: null,
            'tags' => ($row['tags'] ?? '') !== '' ? collect(explode(',', $row['tags']))->map(fn ($t) => Str::limit(trim($t), 40, ''))->filter()->unique()->values()->take(50)->all() : null,
        ];
        if (($row['accepts_marketing'] ?? '') !== '') {
            $fill['accepts_marketing'] = in_array(Str::lower($row['accepts_marketing']), ['oui', 'yes', 'true', '1'], true);
        }
        // Empty cells keep what the customer already has.
        $customer->fill(array_filter($fill, fn ($v) => $v !== null && $v !== '') + ($created ? ['first_name' => '', 'last_name' => ''] : []));
        $customer->save();
        $this->metafields()->import('customer', $customer->id, $row);

        if (($row['address1'] ?? '') !== '' && ($row['city'] ?? '') !== '') {
            $address = $customer->addresses()->where('is_default', true)->first() ?? $customer->addresses()->make(['is_default' => true]);
            $address->fill([
                'first_name' => $customer->first_name,
                'last_name' => $customer->last_name,
                'phone' => (string) $customer->phone,
                'address1' => Str::limit($row['address1'], 190, ''),
                'address2' => Str::limit($row['address2'] ?? '', 190, '') ?: null,
                'city' => Str::limit($row['city'], 120, ''),
                'zip' => Str::limit($row['zip'] ?? '', 20, '') ?: null,
                'country' => ImportOrders::country($row['country'] ?? ''),
            ])->save();
        }

        return $created;
    }
}
