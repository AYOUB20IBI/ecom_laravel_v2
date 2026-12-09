<?php

namespace App\Livewire\Concerns;

use App\Support\DateRange;
use Carbon\CarbonImmutable;
use Livewire\Attributes\Url;

/**
 * Adds a « Du / Au » range to a screen that already has a `$period` preset property.
 * Picking a range sets period = "custom"; invalid ranges fall back to the default preset.
 */
trait WithDateRange
{
    #[Url(as: 'du')]
    public string $from = '';

    #[Url(as: 'au')]
    public string $to = '';

    public function applyRange(string $from, string $to): void
    {
        if (DateRange::parse($from, $to) === null) {
            $this->addError('range', 'Choisissez une période valide (au plus 366 jours, sans date future).');

            return;
        }

        $this->resetErrorBag('range');
        $this->from = $from;
        $this->to = $to;
        $this->period = 'custom';
        $this->resetPageIfPaginated();
    }

    public function updatedPeriod(): void
    {
        if ($this->period !== 'custom') {
            $this->from = '';
            $this->to = '';
        }
        $this->resetPageIfPaginated();
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable}|null */
    protected function customRange(): ?array
    {
        return $this->period === 'custom' ? DateRange::parse($this->from, $this->to) : null;
    }

    protected function rangeLabel(): ?string
    {
        $range = $this->customRange();

        return $range ? DateRange::label(...$range) : null;
    }

    private function resetPageIfPaginated(): void
    {
        if (method_exists($this, 'resetPage')) {
            $this->resetPage();
        }
    }
}
