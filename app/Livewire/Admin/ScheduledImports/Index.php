<?php

namespace App\Livewire\Admin\ScheduledImports;

use App\Console\Commands\RunDueScheduledImports;
use App\Jobs\RunScheduledImport;
use App\Models\ActivityLog;
use App\Models\ScheduledImport;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Tâches planifiées: automatic updates of stock, prices and positions from a supplier file. */
#[Title('Tâches planifiées')]
class Index extends Component
{
    public function mount(): void
    {
        $this->authorize('products');
    }

    public function toggle(int $id): void
    {
        $this->authorize('products');
        $feed = ScheduledImport::query()->findOrFail($id);
        $active = ! $feed->is_active;
        $feed->update(['is_active' => $active, 'next_run_at' => $active ? $feed->nextRunAfter(now()) : null]);
        ActivityLog::record($active ? 'scheduled_import.enabled' : 'scheduled_import.disabled', $feed);

        $this->dispatch('toast', message: $active ? 'Tâche activée' : 'Tâche mise en pause');
    }

    public function runNow(int $id): void
    {
        $this->authorize('products');
        $feed = ScheduledImport::query()->findOrFail($id);
        if (RateLimiter::tooManyAttempts('scheduled-import-run:'.$feed->id, 3)) {
            $this->dispatch('toast', message: 'Patientez une minute avant de relancer cette tâche.', tone: 'critical');

            return;
        }
        RateLimiter::hit('scheduled-import-run:'.$feed->id, 60);

        RunScheduledImport::dispatch($feed->id, 'manual', auth()->id());
        ActivityLog::record('scheduled_import.run_requested', $feed);
        $this->dispatch('toast', message: 'Tâche lancée : le résultat apparaîtra dans quelques instants.');
    }

    public function render(): View
    {
        return view('livewire.admin.scheduled-imports.index', [
            'feeds' => ScheduledImport::query()->with('latestRun')->orderBy('name')->limit(200)->get(),
            'schedulerRunning' => RunDueScheduledImports::schedulerIsRunning(),
        ]);
    }
}
