<?php

namespace App\Livewire\Admin;

use App\Models\BackgroundTask;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Imports / exports running in the queue, shown at the top of every admin page.
 * Polls while a task runs; tells the open screen when a task finishes so it can refresh.
 */
class BackgroundTasks extends Component
{
    private const MAX_SHOWN = 5;

    /** Ids of tasks that were running at the last render (to notice the ones that just finished). */
    #[Locked]
    public array $running = [];

    public function mount(): void
    {
        $this->running = $this->tasks()->filter->isActive()->pluck('id')->all();
    }

    #[On('background-task-started')]
    public function refresh(): void {}

    public function dismiss(int $id): void
    {
        BackgroundTask::query()
            ->where('user_id', auth()->id())
            ->whereKey($id)
            ->whereNotIn('status', ['queued', 'running'])
            ->update(['dismissed_at' => now()]);
    }

    public function dismissAll(): void
    {
        BackgroundTask::query()
            ->where('user_id', auth()->id())
            ->whereNull('dismissed_at')
            ->whereNotIn('status', ['queued', 'running'])
            ->update(['dismissed_at' => now()]);
    }

    /** @return Collection<int, BackgroundTask> */
    private function tasks(): Collection
    {
        $user = auth()->user();

        return BackgroundTask::query()
            ->visibleTo($user)
            ->latest('id')
            ->limit(20)
            ->get()
            ->filter(fn (BackgroundTask $task) => $user->can($task->permission()))
            ->take(self::MAX_SHOWN)
            ->values();
    }

    public function render(): View
    {
        $tasks = $this->tasks();
        $active = $tasks->filter->isActive();

        foreach ($tasks->whereIn('id', $this->running)->reject->isActive() as $task) {
            $this->dispatch('background-task-finished', type: $task->type);
            $this->dispatch('toast',
                message: $task->status === 'done' ? $task->label.' terminé' : $task->label.' a échoué',
                tone: $task->status === 'done' ? 'success' : 'critical',
            );
        }
        $this->running = $active->pluck('id')->all();

        return view('livewire.admin.background-tasks', [
            'tasks' => $tasks,
            'active' => $active,
            'overall' => $active->isNotEmpty() && $active->every(fn ($t) => $t->percent() !== null)
                ? (int) round($active->avg(fn ($t) => $t->percent()))
                : null,
        ]);
    }
}
