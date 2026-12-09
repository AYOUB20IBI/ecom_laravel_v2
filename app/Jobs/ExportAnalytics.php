<?php

namespace App\Jobs;

use App\Support\DateRange;
use App\Support\Money;
use App\Support\SalesStats;

class ExportAnalytics extends CsvExport
{
    public static function type(): string
    {
        return 'ventes';
    }

    public static function taskType(): string
    {
        return 'analytics.export';
    }

    public static function label(): string
    {
        return 'Export des ventes';
    }

    protected function header(): array
    {
        return ['Période', 'Commandes', 'Ventes nettes'];
    }

    protected function rows(callable $write): void
    {
        $range = DateRange::parse($this->filters['from'] ?? null, $this->filters['to'] ?? null);
        $stats = $range ? new SalesStats('custom', ...$range) : new SalesStats((string) ($this->filters['period'] ?? '30'));

        foreach ($stats->series() as $point) {
            $write([$point['full'], $point['orders'], Money::toDecimal($point['sales'])]);
        }
    }
}
