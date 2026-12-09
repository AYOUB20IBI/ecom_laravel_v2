<?php

namespace App\Livewire\Admin\Seo;

use App\Support\Seo\SeoAudit;
use App\Support\Seo\SeoScore;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Audit SEO: technical checks of the store and the score of each product, collection, page and article. */
#[Title('Audit SEO')]
class Audit extends Component
{
    use WithPagination;

    private const PER_PAGE = 50;

    #[Url]
    public string $tab = 'products';

    /** Only what scores under 80. */
    #[Url(as: 'a_ameliorer', except: false)]
    public bool $onlyToImprove = false;

    public function mount(): void
    {
        $this->authorize('content');
        if (! array_key_exists($this->tab, SeoAudit::TYPES)) {
            $this->tab = 'products';
        }
    }

    public function updated(string $name): void
    {
        if (in_array($name, ['tab', 'onlyToImprove'], true)) {
            if (! array_key_exists($this->tab, SeoAudit::TYPES)) {
                $this->tab = 'products';
            }
            $this->resetPage();
        }
    }

    public function render(): View
    {
        $averages = [];
        $all = collect();
        foreach (array_keys(SeoAudit::TYPES) as $type) {
            $items = SeoAudit::items($type);
            $averages[$type] = SeoAudit::average($items);
            $all = $all->merge($items->pluck('score'));
            if ($type === $this->tab) {
                $current = $items;
            }
        }

        $typeCount = $current->count();
        $current = $this->onlyToImprove ? $current->where('score', '<', 80)->values() : $current;
        $page = max(1, $this->getPage());
        $items = new LengthAwarePaginator($current->forPage($page, self::PER_PAGE)->values(), $current->count(), self::PER_PAGE, $page, ['pageName' => 'page']);

        $technical = SeoAudit::technical();
        $overall = $all->isEmpty() ? null : (int) round($all->avg());

        return view('livewire.admin.seo.audit', [
            'technical' => $technical,
            'technicalOk' => collect($technical)->where('status', 'good')->count(),
            'averages' => $averages,
            'overall' => $overall,
            'overallTone' => $overall === null ? 'neutral' : SeoScore::tone($overall),
            'good' => $all->filter(fn ($score) => $score >= 80)->count(),
            'toImprove' => $all->filter(fn ($score) => $score < 80)->count(),
            'items' => $items,
            'typeCount' => $typeCount,
        ]);
    }
}
