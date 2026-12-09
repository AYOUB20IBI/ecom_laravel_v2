<?php

namespace App\Livewire\Admin\Settings;

use App\Models\ActivityLog;
use App\Models\ProductVariant;
use App\Models\User;
use App\Support\ActivityPresenter;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Paramètres › Journal d'activité: who did what in the admin (read only). */
#[Title('Journal d\'activité')]
class ActivityLogs extends Component
{
    use WithPagination;

    public const PERIODS = ['' => 'Toutes les dates', 'today' => 'Aujourd\'hui', '7' => '7 derniers jours', '30' => '30 derniers jours', '90' => '90 derniers jours'];

    #[Url]
    public string $section = '';

    #[Url]
    public string $user = '';

    #[Url]
    public string $period = '';

    public function mount(): void
    {
        $this->authorize('settings');
    }

    public function updating(string $name): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $section = array_key_exists($this->section, ActivityPresenter::SECTIONS) ? $this->section : '';
        $period = array_key_exists($this->period, self::PERIODS) ? $this->period : '';

        $logs = ActivityLog::query()
            ->with(['user', 'subject' => fn (MorphTo $morph) => $morph->morphWith([ProductVariant::class => ['product']])])
            ->when($section, fn ($q) => $q->where(function ($q) use ($section) {
                foreach (ActivityPresenter::sectionPrefixes($section) as $prefix) {
                    $q->orWhere('action', 'like', $prefix.'%');
                }
            }))
            ->when(ctype_digit($this->user), fn ($q) => $q->where('user_id', (int) $this->user))
            ->when($period === 'today', fn ($q) => $q->where('created_at', '>=', now()->startOfDay()))
            ->when(ctype_digit($period), fn ($q) => $q->where('created_at', '>=', now()->subDays((int) $period)->startOfDay()))
            ->latest('id')
            ->paginate(50);

        return view('livewire.admin.settings.activity-logs', [
            'logs' => $logs,
            'sections' => ['' => 'Toutes les sections'] + array_map(fn ($s) => $s[0], ActivityPresenter::SECTIONS),
            'users' => ['' => 'Tous les utilisateurs'] + User::query()->orderBy('name')->pluck('name', 'id')->all(),
        ]);
    }
}
