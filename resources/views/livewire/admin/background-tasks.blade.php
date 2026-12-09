{{-- Imports / exports in the queue: thin bar at the very top + a panel with each task's progress. --}}
<div @if ($active->isNotEmpty()) wire:poll.1500ms @endif x-data="{ open: $persist(true).as('admin-tasks-open') }">
    @if ($tasks->isNotEmpty())
        {{-- Thin progress line across the top of the window while something runs. --}}
        @if ($active->isNotEmpty())
            <div class="fixed inset-x-0 top-0 z-[70] h-[3px] overflow-hidden bg-black/5" role="progressbar" aria-label="Tâches en cours"
                 @if ($overall !== null) aria-valuenow="{{ $overall }}" aria-valuemin="0" aria-valuemax="100" @endif>
                @if ($overall !== null)
                    <div class="h-full bg-[#2c6ecb] transition-[width] duration-500" style="width: {{ max(3, $overall) }}%"></div>
                @else
                    <div class="bg-task-indeterminate h-full w-1/3 bg-[#2c6ecb]"></div>
                @endif
            </div>
        @endif

        <div class="fixed left-1/2 top-[64px] z-[55] w-[min(380px,calc(100vw-24px))] -translate-x-1/2 lg:left-auto lg:right-5 lg:top-[60px] lg:translate-x-0" aria-live="polite">
            <div class="overflow-hidden rounded-xl bg-white shadow-popover ring-1 ring-black/5">
                <div class="flex items-center gap-2 border-b border-line px-3 py-2">
                    <button type="button" @click="open = ! open" class="flex min-w-0 flex-1 items-center gap-2 text-left text-sm font-semibold" :aria-expanded="open">
                        @if ($active->isNotEmpty())
                            <svg class="size-4 shrink-0 animate-spin text-[#2c6ecb]" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity=".2" stroke-width="3"/><path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
                            <span class="truncate">{{ $active->count() === 1 ? '1 tâche en cours' : $active->count().' tâches en cours' }}@if ($overall !== null) · {{ $overall }} %@endif</span>
                        @else
                            <flux:icon.check-circle variant="mini" class="size-4 shrink-0 text-[#0c5132]" />
                            <span class="truncate">Tâches terminées</span>
                        @endif
                        <flux:icon.chevron-down variant="micro" class="ml-auto size-4 shrink-0 text-ink-subdued transition" x-bind:class="open || 'rotate-180'" />
                    </button>
                    @if ($active->isEmpty())
                        <button type="button" wire:click="dismissAll" class="rounded-md p-1 text-ink-subdued hover:bg-surface-hover hover:text-ink" aria-label="Fermer">
                            <flux:icon.x-mark variant="micro" class="size-4" />
                        </button>
                    @endif
                </div>

                <ul x-show="open" x-collapse class="max-h-[60vh] divide-y divide-line overflow-y-auto">
                    @foreach ($tasks as $task)
                        @php $percent = $task->percent(); @endphp
                        <li wire:key="task-{{ $task->id }}" class="px-3 py-2.5 text-sm">
                            <div class="flex items-start gap-2.5">
                                <span @class([
                                    'mt-0.5 flex size-7 shrink-0 items-center justify-center rounded-lg',
                                    'bg-[#e0f0ff] text-[#00527c]' => $task->isActive(),
                                    'bg-[#b4fed2] text-[#0c5132]' => $task->status === 'done',
                                    'bg-[#fedad9] text-[#8e0b21]' => $task->status === 'failed',
                                ])>
                                    @if ($task->isExport())
                                        <flux:icon.arrow-down-tray variant="micro" class="size-4" />
                                    @else
                                        <flux:icon.arrow-up-tray variant="micro" class="size-4" />
                                    @endif
                                </span>
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center gap-2">
                                        <p class="truncate font-semibold">{{ $task->label }}</p>
                                        @if (! $task->isActive())
                                            <button type="button" wire:click="dismiss({{ $task->id }})" class="-mr-1 ml-auto rounded-md p-0.5 text-ink-subdued hover:bg-surface-hover hover:text-ink" aria-label="Retirer">
                                                <flux:icon.x-mark variant="micro" class="size-3.5" />
                                            </button>
                                        @endif
                                    </div>

                                    @if ($task->isActive())
                                        <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-black/[.07]">
                                            @if ($percent !== null && $task->status === 'running')
                                                <div class="h-full rounded-full bg-[#2c6ecb] transition-[width] duration-500" style="width: {{ max(2, $percent) }}%"></div>
                                            @else
                                                <div class="bg-task-indeterminate h-full w-1/3 rounded-full bg-[#2c6ecb]"></div>
                                            @endif
                                        </div>
                                        <p class="mt-1 text-xs text-ink-subdued">
                                            @if ($task->status === 'queued')
                                                En attente…
                                                @if ($task->created_at->lt(now()->subSeconds(30)))
                                                    <span class="block text-[#8a6116]">La file d'attente ne semble pas démarrée (php artisan queue:work).</span>
                                                @endif
                                            @elseif ($task->total)
                                                {{ number_format($task->processed, 0, ',', ' ') }} sur {{ number_format($task->total, 0, ',', ' ') }} · {{ $percent }} %
                                            @else
                                                Traitement en cours…
                                            @endif
                                        </p>
                                    @elseif ($task->status === 'failed')
                                        <p class="mt-0.5 text-xs text-critical-ink">{{ $task->message }}</p>
                                    @else
                                        @php $r = $task->result ?? []; @endphp
                                        <p class="mt-0.5 text-xs text-ink-subdued">
                                            @if ($task->isExport())
                                                {{ ($r['rows'] ?? 0) === 1 ? '1 ligne' : number_format($r['rows'] ?? 0, 0, ',', ' ').' lignes' }} · {{ $task->finished_at->diffForHumans() }}
                                            @else
                                                {{ $r['created'] ?? 0 }} créé(s) · {{ $r['updated'] ?? 0 }} mis à jour
                                                @if (($r['errors'] ?? 0) > 0)
                                                    · <span class="text-critical-ink">{{ $r['errors'] }} ignoré(s)</span>
                                                @endif
                                            @endif
                                        </p>
                                        @if (! empty($r['skipped']))
                                            <p class="mt-0.5 truncate text-xs text-critical-ink" title="{{ implode(', ', $r['skipped']) }}">Ignorés : {{ implode(', ', $r['skipped']) }}</p>
                                        @endif
                                        @if ($task->isExport() && $task->file_path)
                                            <a href="{{ route('admin.tasks.download', $task) }}" class="mt-1.5 inline-flex items-center gap-1 rounded-lg bg-[#1a1a1a] px-2.5 py-1 text-xs font-semibold text-white hover:bg-black">
                                                <flux:icon.arrow-down-tray variant="micro" class="size-3.5" /> Télécharger
                                            </a>
                                        @endif
                                    @endif
                                </div>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    @endif
</div>
