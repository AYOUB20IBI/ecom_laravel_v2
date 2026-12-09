@php use App\Models\ScheduledImport; use App\Support\Money; @endphp
<x-ui.page :title="$record ? $record->name : 'Créer une tâche planifiée'" :back="route('admin.scheduled-imports.index')">
    @if ($record)
        <x-slot:badges>
            @if ($record->is_active)<x-ui.badge tone="success">Active</x-ui.badge>@else<x-ui.badge>En pause</x-ui.badge>@endif
        </x-slot:badges>
        <x-slot:actions>
            <x-ui.button icon="play" wire:click="runNow">Exécuter maintenant</x-ui.button>
        </x-slot:actions>
    @endif

    @include('livewire.admin.scheduled-imports.partials.scheduler-notice')

    <form wire:submit="save" class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_320px]">
        <div class="space-y-4">
            <x-ui.card title="Général">
                <div class="space-y-4">
                    <x-ui.input label="Nom de la tâche" wire:model="name" maxlength="120" placeholder="Stock fournisseur Casablanca" />
                    <x-ui.checkbox wire:model="isActive" label="Active" help="En pause, la tâche ne se lance plus automatiquement (le bouton « Exécuter » reste disponible)." />
                </div>
            </x-ui.card>

            <x-ui.card title="Source du fichier" :clip="false">
                <div class="space-y-4">
                    <x-ui.select label="Type de source" wire:model.live="source" :options="ScheduledImport::SOURCES" />

                    @if ($remote)
                        <div class="grid gap-4 sm:grid-cols-[minmax(0,1fr)_120px]">
                            <x-ui.input label="Serveur" wire:model="host" maxlength="190" placeholder="ftp.fournisseur.ma" />
                            <x-ui.input label="Port" wire:model="port" inputmode="numeric" maxlength="5" :placeholder="(string) $defaultPort" />
                        </div>
                        <div class="grid gap-4 sm:grid-cols-2">
                            <x-ui.input label="Identifiant" wire:model="username" maxlength="120" autocomplete="off" />
                            <x-ui.input label="Mot de passe" type="password" wire:model="password" maxlength="255" autocomplete="new-password"
                                        :placeholder="$hasPassword ? '•••••••• (inchangé)' : ''"
                                        :help="$hasPassword ? 'Laissez vide pour garder le mot de passe enregistré.' : 'Enregistré chiffré, jamais réaffiché.'" />
                        </div>
                        <x-ui.input label="Chemin du fichier" wire:model="remotePath" maxlength="500" placeholder="/export/stock.csv"
                                    help="{{ $source === 'sftp' ? 'Commençant par / : chemin absolu ; sinon, depuis le dossier de l\'utilisateur.' : 'Depuis le dossier de connexion FTP.' }}" />
                        @if ($source === 'sftp')
                            <x-ui.input label="Empreinte de la clé du serveur (recommandé)" wire:model="hostFingerprint" maxlength="100" placeholder="SHA256:…"
                                        help="Empreinte SHA256 donnée par votre fournisseur : la connexion est refusée si le serveur ne correspond pas." />
                        @endif
                    @else
                        <x-ui.input :label="$source === 'google_drive' ? 'Lien de partage Google Drive / Google Sheets' : 'Lien du fichier'" wire:model="url" maxlength="1000"
                                    placeholder="{{ $source === 'google_drive' ? 'https://docs.google.com/spreadsheets/d/…' : 'https://fournisseur.ma/export/stock.csv' }}"
                                    help="{{ $source === 'google_drive' ? 'Partagez le fichier avec « Tous les utilisateurs disposant du lien » (lecteur). Une feuille Google Sheets est lue en Excel.' : 'Lien direct vers un fichier CSV ou Excel, en https.' }}" />
                    @endif

                    <x-ui.input label="Feuille Excel (facultatif)" wire:model="sheet" maxlength="60" placeholder="Première feuille" help="Nom de l'onglet à lire dans un fichier Excel ou Google Sheets." />
                </div>
            </x-ui.card>

            <x-ui.card title="Colonnes et mise à jour" :clip="false">
                <div class="space-y-4">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-ui.select label="Retrouver les produits par" wire:model.live="matchBy" :options="ScheduledImport::MATCH_BY" />
                        <x-ui.input label="Colonne de correspondance" wire:model="columns.key" maxlength="80" :placeholder="$matchBy"
                                    help="Nom de la colonne dans le fichier (majuscules ignorées)." />
                    </div>

                    <div>
                        <p class="mb-2 text-sm text-ink">Champs à mettre à jour</p>
                        <ul class="divide-y divide-line rounded-xl border border-line">
                            @foreach (ScheduledImport::FIELDS as $field => [$label, $defaultColumn, $level])
                                <li class="grid items-center gap-2 px-3 py-2 sm:grid-cols-[minmax(0,1fr)_220px]" wire:key="field-{{ $field }}">
                                    <x-ui.checkbox wire:model="updateFields" value="{{ $field }}" :label="$label"
                                                   :help="$level === 'product' ? 'Niveau produit : 1 = affiché en premier, 0 = retirer la position.' : null" />
                                    <x-ui.input wire:model="columns.{{ $field }}" :label="'Colonne '.$label" label-hidden maxlength="80" :placeholder="'Colonne : '.$defaultColumn" />
                                </li>
                            @endforeach
                        </ul>
                        @error('updateFields') <p class="mt-1 text-sm text-critical-ink">{{ $message }}</p> @enderror
                        <p class="mt-2 text-xs text-ink-subdued">
                            Une cellule vide ne change rien. Une ligne avec une valeur invalide est ignorée.
                            @if ($matchBy === 'handle') Par handle, le stock et les prix ne s'appliquent qu'aux produits à une seule variante. @endif
                        </p>
                    </div>
                </div>
            </x-ui.card>

            <x-ui.card title="Planification" :clip="false">
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.select label="Fréquence" wire:model.live="frequency" :options="ScheduledImport::FREQUENCIES" />
                    @if ($frequency === 'daily')
                        <x-ui.time-picker label="Heure" wire:model="dailyAt" step="15" />
                    @endif
                </div>
            </x-ui.card>

            @if ($record)
                <x-ui.card title="Historique" :padding="false">
                    <x-slot:actions><x-ui.button size="sm" variant="tertiary" icon="arrow-path" wire:click="refreshRuns">Actualiser</x-ui.button></x-slot:actions>
                    @if ($record->runs->isEmpty())
                        <p class="px-5 py-6 text-sm text-ink-subdued">Pas encore exécutée.</p>
                    @else
                        <ul class="mt-2">
                            @foreach ($record->runs as $run)
                                <li class="border-t border-line px-5 py-3 text-sm" wire:key="run-{{ $run->id }}">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <x-ui.badge :tone="$run->statusTone()" dot>{{ $run->statusLabel() }}</x-ui.badge>
                                        <span class="text-ink">{{ $run->started_at?->translatedFormat('j M Y, H:i') }}</span>
                                        <span class="text-ink-subdued">· {{ $run->trigger === 'manual' ? 'Manuelle'.($run->user ? ' ('.$run->user->name.')' : '') : 'Automatique' }}</span>
                                        @if ($run->finished_at && $run->started_at)<span class="text-ink-subdued">· {{ max(1, (int) $run->started_at->diffInSeconds($run->finished_at)) }} s</span>@endif
                                    </div>
                                    @if ($run->status === 'success')
                                        <p class="mt-1 text-ink-subdued">{{ \App\Jobs\RunScheduledImport::summary($run->only(['rows', 'updated', 'unchanged', 'not_found', 'invalid'])) }}</p>
                                    @elseif ($run->message)
                                        <p class="mt-1 text-critical-ink">{{ $run->message }}</p>
                                    @endif
                                    @php $details = $run->details ?? []; @endphp
                                    @if (! empty($details['not_found']) || ! empty($details['invalid']) || ! empty($details['prices']))
                                        <details class="mt-1">
                                            <summary class="cursor-pointer text-ink-subdued hover:text-ink">Détails</summary>
                                            <div class="mt-2 space-y-2 rounded-lg bg-surface-subdued p-3 text-xs">
                                                @if (! empty($details['not_found']))
                                                    <p><span class="font-semibold">Introuvables :</span> {{ implode(', ', $details['not_found']) }}{{ $run->not_found > count($details['not_found']) ? '…' : '' }}</p>
                                                @endif
                                                @if (! empty($details['invalid']))
                                                    <ul class="list-disc pl-4">@foreach ($details['invalid'] as $line)<li>{{ $line }}</li>@endforeach</ul>
                                                @endif
                                                @if (! empty($details['prices']))
                                                    <p class="font-semibold">Prix modifiés</p>
                                                    <ul>@foreach ($details['prices'] as $p)<li>{{ $p['sku'] }} : {{ Money::format($p['from']) }} → {{ Money::format($p['to']) }}</li>@endforeach</ul>
                                                @endif
                                            </div>
                                        </details>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </x-ui.card>
            @endif
        </div>

        <div class="space-y-4">
            <x-ui.card title="Tester">
                <p class="text-sm text-ink-subdued">Télécharge le fichier et affiche ses premières lignes, sans rien modifier.</p>
                <x-ui.button class="mt-3 w-full" icon="signal" wire:click="testConnection" loading="testConnection">Tester la connexion</x-ui.button>

                @if ($previewError)
                    <p class="mt-3 rounded-lg bg-critical-bg px-3 py-2 text-sm text-critical-ink">{{ $previewError }}</p>
                @elseif ($preview)
                    <div class="mt-3 space-y-2 text-sm">
                        <p class="font-semibold text-success-ink">Fichier lu.</p>
                        <p><span class="text-ink-subdued">Colonnes :</span> {{ implode(', ', $preview['columns']) }}</p>
                        @if ($preview['missing'])
                            <p class="rounded-lg bg-attention-bg px-3 py-2 text-attention-ink">Colonnes attendues absentes : {{ implode(', ', $preview['missing']) }}</p>
                        @endif
                        <div class="overflow-x-auto rounded-lg border border-line">
                            <table class="w-full text-xs">
                                <thead><tr>@foreach ($preview['columns'] as $c)<th class="whitespace-nowrap px-2 py-1 text-left font-semibold">{{ $c }}</th>@endforeach</tr></thead>
                                <tbody>
                                    @foreach ($preview['rows'] as $row)
                                        <tr class="border-t border-line">@foreach ($preview['columns'] as $c)<td class="whitespace-nowrap px-2 py-1">{{ \Illuminate\Support\Str::limit($row[$c] ?? '', 30) }}</td>@endforeach</tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif
            </x-ui.card>

            @if ($record)
                <x-ui.card title="Résumé">
                    <dl class="space-y-2 text-sm">
                        <div><dt class="text-ink-subdued">Source</dt><dd>{{ $record->sourceSummary() }}</dd></div>
                        <div><dt class="text-ink-subdued">Met à jour</dt><dd>{{ $record->fieldsLabel() }}</dd></div>
                        <div><dt class="text-ink-subdued">Fréquence</dt><dd>{{ $record->frequencyLabel() }}</dd></div>
                        <div><dt class="text-ink-subdued">Prochaine exécution</dt><dd>{{ $record->is_active && $record->next_run_at ? $record->next_run_at->translatedFormat('j M Y, H:i') : '—' }}</dd></div>
                    </dl>
                </x-ui.card>
                <x-ui.button variant="tertiary" class="w-full text-critical-ink" icon="trash" wire:click="delete" wire:confirm="Supprimer cette tâche et son historique ?">Supprimer la tâche</x-ui.button>
            @endif

            <div class="flex justify-end">
                <x-ui.button type="submit" variant="primary" loading="save">Enregistrer</x-ui.button>
            </div>
        </div>
    </form>
</x-ui.page>
