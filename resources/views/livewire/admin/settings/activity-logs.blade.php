@php use App\Support\ActivityPresenter; @endphp
<x-admin.settings-shell title="Journal d'activité">
    <x-ui.card :padding="false">
        <div class="flex flex-wrap items-center gap-2 border-b border-line px-3 py-2">
            <x-ui.select chip wire:model.live="section" :options="$sections" label="Section" label-hidden />
            <x-ui.select chip wire:model.live="user" :options="$users" label="Utilisateur" label-hidden />
            <x-ui.select chip wire:model.live="period" :options="\App\Livewire\Admin\Settings\ActivityLogs::PERIODS" label="Période" label-hidden />
        </div>

        @if ($logs->isEmpty())
            <x-ui.empty-state heading="Aucune activité" icon="clock">
                Les modifications importantes (prix, stock, commandes, autorisations, suppressions) apparaîtront ici.
            </x-ui.empty-state>
        @else
            <ul class="divide-y divide-line">
                @foreach ($logs as $log)
                    @php
                        $name = ActivityPresenter::subjectName($log->subject);
                        $url = ActivityPresenter::subjectUrl($log->subject);
                        $details = ActivityPresenter::details($log->changes);
                    @endphp
                    <li class="flex gap-3 px-4 py-3" wire:key="log-{{ $log->id }}" x-data="{ open: false }">
                        @if ($log->user)
                            <x-admin.avatar :user="$log->user" size="size-8" />
                        @else
                            <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-surface-selected"><flux:icon.cpu-chip variant="micro" class="size-4 text-ink-subdued" /></span>
                        @endif
                        <div class="min-w-0 flex-1">
                            <p class="text-sm">
                                <span class="font-semibold">{{ $log->user?->name ?? 'Système' }}</span>
                                {{ ActivityPresenter::sentence($log) }}
                                @if ($name)
                                    @if ($url)
                                        <a href="{{ $url }}" wire:navigate class="font-semibold text-ink-link hover:underline">{{ $name }}</a>
                                    @else
                                        <span class="font-semibold">{{ $name }}</span>
                                    @endif
                                @elseif ($log->subject_type)
                                    <span class="text-ink-subdued">(supprimé)</span>
                                @endif
                            </p>
                            <p class="mt-0.5 text-xs text-ink-subdued">
                                {{ ActivityPresenter::section($log) }} ·
                                <time datetime="{{ $log->created_at->toIso8601String() }}" title="{{ $log->created_at->translatedFormat('j F Y à H:i') }}">{{ $log->created_at->diffForHumans() }}</time>
                                @if ($details)
                                    · <button type="button" class="text-ink-link hover:underline" @click="open = !open" x-text="open ? 'Masquer les détails' : 'Voir les détails'">Voir les détails</button>
                                @endif
                            </p>
                            @if ($details)
                                <ul x-show="open" x-cloak class="mt-2 space-y-0.5 rounded-lg bg-surface-subdued px-3 py-2 text-xs text-ink-subdued">
                                    @foreach ($details as $line)<li class="break-words">{{ $line }}</li>@endforeach
                                </ul>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
            @if ($logs->hasPages())<div class="border-t border-line px-4 py-2">{{ $logs->links() }}</div>@endif
        @endif
    </x-ui.card>
</x-admin.settings-shell>
