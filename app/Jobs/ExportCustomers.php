<?php

namespace App\Jobs;

use App\Models\Customer;
use App\Support\Money;
use App\Support\Spreadsheet\Text;

/** Same columns as the customers import (orders and amount spent are informative). */
class ExportCustomers extends CsvExport
{
    public static function type(): string
    {
        return 'clients';
    }

    public static function taskType(): string
    {
        return 'customers.export';
    }

    public static function label(): string
    {
        return 'Export des clients';
    }

    protected function total(): ?int
    {
        return Customer::count();
    }

    protected function header(): array
    {
        return [...array_values(ImportCustomers::COLUMNS), ...$this->metafields()->headers('customer')];
    }

    protected function rows(callable $write): void
    {
        Customer::query()->with('defaultAddress')->orderBy('id')->chunk(500, function ($customers) use ($write) {
            $values = $this->metafields()->values('customer', $customers->pluck('id'));

            foreach ($customers as $c) {
                $a = $c->defaultAddress;
                $write([
                    $c->first_name, $c->last_name, $c->email, Text::of($c->phone),
                    (string) $a?->address1, (string) $a?->address2, (string) $a?->city, Text::of($a?->zip), (string) $a?->country,
                    $c->accepts_marketing ? 'oui' : 'non', implode(', ', $c->tags ?? []), (string) $c->note,
                    $c->orders_count, Money::toDecimal($c->total_spent), $c->password ? 'oui' : 'invité', $c->created_at,
                    ...$this->metafields()->cells('customer', $values, $c->id),
                ]);
            }
        });
    }
}
