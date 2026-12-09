<?php

namespace App\Livewire\Admin\Analytics;

use App\Jobs\ExportAnalytics;
use App\Livewire\Concerns\WithDateRange;
use App\Support\SalesStats;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Title('Analyse')]
class Index extends Component
{
    use WithDateRange;

    #[Url]
    public string $period = '30';

    public function mount(): void
    {
        $this->authorize('analytics');
    }

    public function export(string $format = 'xlsx'): void
    {
        $this->authorize('analytics');
        ExportAnalytics::start(auth()->id(), $this->customRange()
            ? ['from' => $this->from, 'to' => $this->to]
            : ['period' => array_key_exists($this->period, SalesStats::PERIODS) ? $this->period : '30'], $format);

        $this->dispatch('background-task-started');
        $this->dispatch('toast', message: 'Export lancé : suivez la progression en haut de la page');
    }

    public function render(): View
    {
        $range = $this->customRange();
        $stats = $range ? new SalesStats('custom', ...$range) : new SalesStats($this->period);

        return view('livewire.admin.analytics.index', [
            'stats' => $stats->comparison(),
            'series' => $stats->series(),
            'products' => $stats->topProducts(10),
            'collections' => $stats->byCollection(10),
            'discounts' => $stats->byDiscount(10),
            'lowStock' => SalesStats::lowStock(5, 10),
            'bucket' => $stats->bucket,
            'currentPeriod' => $stats->period,
            'rangeLabel' => $this->rangeLabel(),
        ]);
    }
}
