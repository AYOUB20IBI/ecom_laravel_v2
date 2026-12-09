<?php

namespace App\Livewire\Admin\ScheduledImports;

use App\Actions\Feeds\ApplyFeed;
use App\Console\Commands\RunDueScheduledImports;
use App\Jobs\RunScheduledImport;
use App\Models\ActivityLog;
use App\Models\ScheduledImport;
use App\Support\Feeds\FeedException;
use App\Support\Feeds\FeedFetcher;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Throwable;

/** Create / edit a scheduled import: where the file is, which columns, what to update, when. */
class Form extends Component
{
    #[Locked]
    public ?int $scheduledImportId = null;

    public string $name = '';

    public bool $isActive = true;

    public string $source = 'sftp';

    public string $host = '';

    public string $port = '';

    public string $username = '';

    /** Empty when editing = keep the saved password (never sent back to the browser). */
    public string $password = '';

    public string $remotePath = '';

    public string $hostFingerprint = '';

    public string $url = '';

    public string $sheet = '';

    public string $matchBy = 'sku';

    /** @var array<string, string> key / field => column name in the file */
    public array $columns = [];

    /** @var list<string> */
    public array $updateFields = ['stock', 'price'];

    public string $frequency = 'daily';

    public string $dailyAt = '06:00';

    /** « Tester la connexion » result. */
    public ?array $preview = null;

    public ?string $previewError = null;

    public function mount(?ScheduledImport $scheduledImport = null): void
    {
        $this->authorize('products');

        $this->columns = ['key' => ''] + array_map(fn () => '', ScheduledImport::FIELDS);

        if ($scheduledImport?->exists) {
            $this->scheduledImportId = $scheduledImport->id;
            $this->fill([
                'name' => $scheduledImport->name,
                'isActive' => $scheduledImport->is_active,
                'source' => $scheduledImport->source,
                'host' => (string) $scheduledImport->host,
                'port' => (string) $scheduledImport->port,
                'username' => (string) $scheduledImport->username,
                'remotePath' => (string) $scheduledImport->remote_path,
                'hostFingerprint' => (string) $scheduledImport->host_fingerprint,
                'url' => (string) $scheduledImport->url,
                'sheet' => (string) $scheduledImport->sheet,
                'matchBy' => $scheduledImport->match_by,
                'updateFields' => $scheduledImport->update_fields ?? [],
                'frequency' => $scheduledImport->frequency,
                'dailyAt' => $scheduledImport->daily_at,
            ]);
            foreach ($scheduledImport->columns ?? [] as $field => $column) {
                if (array_key_exists($field, $this->columns)) {
                    $this->columns[$field] = (string) $column;
                }
            }
        }
    }

    #[Computed]
    public function record(): ?ScheduledImport
    {
        return $this->scheduledImportId
            ? ScheduledImport::query()->with(['runs' => fn ($q) => $q->with('user:id,name')->limit(20)])->findOrFail($this->scheduledImportId)
            : null;
    }

    private function isRemote(): bool
    {
        return in_array($this->source, ['sftp', 'ftp', 'ftps'], true);
    }

    protected function rules(): array
    {
        $remote = $this->isRemote();
        $hasPassword = $this->record?->password !== null && $this->record?->source === $this->source;

        return [
            'name' => ['required', 'string', 'max:120'],
            'isActive' => ['boolean'],
            'source' => ['required', Rule::in(array_keys(ScheduledImport::SOURCES))],
            'host' => $remote ? ['required', 'string', 'max:190', 'regex:/^[A-Za-z0-9.:\[\]-]+$/'] : ['nullable'],
            'port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'username' => $remote ? ['required', 'string', 'max:120'] : ['nullable'],
            'password' => $remote && ! $hasPassword ? ['required', 'string', 'max:255'] : ['nullable', 'string', 'max:255'],
            'remotePath' => $remote ? ['required', 'string', 'max:500', 'not_regex:/[\x00-\x1F]/'] : ['nullable'],
            'hostFingerprint' => ['nullable', 'string', 'max:100', 'regex:/^(SHA256:)?[A-Za-z0-9+\/]{43}=?$/i'],
            'url' => $remote ? ['nullable'] : ['required', 'string', 'max:1000', 'url', 'starts_with:https://'],
            'sheet' => ['nullable', 'string', 'max:60'],
            'matchBy' => ['required', Rule::in(array_keys(ScheduledImport::MATCH_BY))],
            'columns' => ['array'],
            'columns.*' => ['nullable', 'string', 'max:80'],
            'updateFields' => ['required', 'array', 'min:1'],
            'updateFields.*' => [Rule::in(array_keys(ScheduledImport::FIELDS))],
            'frequency' => ['required', Rule::in(array_keys(ScheduledImport::FREQUENCIES))],
            'dailyAt' => ['required', 'date_format:H:i'],
        ];
    }

    protected function messages(): array
    {
        return [
            'updateFields.required' => 'Cochez au moins un champ à mettre à jour.',
            'hostFingerprint.regex' => 'Empreinte attendue : SHA256 en base64 (43 caractères), par ex. SHA256:abc…',
            'url.starts_with' => 'Le lien doit commencer par https://.',
            'host.regex' => 'Adresse invalide : nom de domaine ou adresse IP.',
        ];
    }

    /** @return array<string, mixed> */
    private function formData(): array
    {
        $remote = $this->isRemote();
        $data = [
            'name' => trim($this->name),
            'is_active' => $this->isActive,
            'source' => $this->source,
            'host' => $remote ? trim($this->host) : null,
            'port' => $remote && $this->port !== '' ? (int) $this->port : null,
            'username' => $remote ? trim($this->username) : null,
            'remote_path' => $remote ? trim($this->remotePath) : null,
            'host_fingerprint' => $this->source === 'sftp' ? (trim($this->hostFingerprint) ?: null) : null,
            'url' => $remote ? null : trim($this->url),
            'sheet' => trim($this->sheet) ?: null,
            'match_by' => $this->matchBy,
            'columns' => array_filter(array_map(fn ($c) => mb_strtolower(trim((string) $c)), $this->columns), fn ($c) => $c !== ''),
            'update_fields' => array_values(array_intersect(array_keys(ScheduledImport::FIELDS), $this->updateFields)),
            'frequency' => $this->frequency,
            'daily_at' => $this->dailyAt,
        ];
        if (! $remote) {
            $data['password'] = null;
        } elseif ($this->password !== '') {
            $data['password'] = $this->password;
        }

        return $data;
    }

    /** The task as typed (not saved): used by « Tester la connexion ». */
    private function draft(): ScheduledImport
    {
        $draft = new ScheduledImport;
        if ($this->record && $this->record->source === $this->source) {
            $draft->password = $this->record->password;
        }
        $draft->fill($this->formData());

        return $draft;
    }

    public function save(): void
    {
        $this->authorize('products');
        $this->validate();

        $feed = $this->record ?? new ScheduledImport(['user_id' => auth()->id()]);
        $feed->fill($this->formData());
        $feed->next_run_at = $feed->is_active ? $feed->nextRunAfter(now()) : null;
        $created = ! $feed->exists;
        $feed->save();

        ActivityLog::record($created ? 'scheduled_import.created' : 'scheduled_import.updated', $feed,
            collect($feed->getChanges())->except(['password', 'updated_at', 'created_at'])->all() + ($this->password !== '' ? ['password' => '••••'] : []));
        $this->password = '';

        if ($created) {
            session()->flash('toast', 'Tâche planifiée créée');
            $this->redirectRoute('admin.scheduled-imports.edit', $feed, navigate: true);

            return;
        }
        unset($this->record);
        $this->dispatch('toast', message: 'Tâche planifiée enregistrée');
    }

    /** Downloads the file now and shows its first rows and columns (nothing is changed). */
    public function testConnection(FeedFetcher $fetcher, ApplyFeed $apply): void
    {
        $this->authorize('products');
        $this->validate();
        $this->reset('preview', 'previewError');

        $key = 'scheduled-import-test:'.auth()->id();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            $this->previewError = 'Trop d\'essais. Réessayez dans une minute.';

            return;
        }
        RateLimiter::hit($key, 60);

        $draft = $this->draft();
        $path = null;
        try {
            $path = $fetcher->fetch($draft);
            $this->preview = $apply->preview($draft, $path);
            if ($this->preview['columns'] === []) {
                $this->preview = null;
                $this->previewError = $draft->sheet ? 'Feuille « '.$draft->sheet.' » introuvable ou vide.' : 'Le fichier ne contient aucune ligne.';
            }
        } catch (FeedException $e) {
            $this->previewError = $e->getMessage();
        } catch (Throwable $e) {
            report($e);
            $this->previewError = 'Le fichier n\'a pas pu être lu : vérifiez qu\'il est au format CSV ou Excel (.xlsx).';
        } finally {
            if ($path) {
                File::delete($path);
            }
        }
    }

    public function runNow(): void
    {
        $this->authorize('products');
        $feed = $this->record;
        if (! $feed) {
            return;
        }
        if (RateLimiter::tooManyAttempts('scheduled-import-run:'.$feed->id, 3)) {
            $this->dispatch('toast', message: 'Patientez une minute avant de relancer cette tâche.', tone: 'critical');

            return;
        }
        RateLimiter::hit('scheduled-import-run:'.$feed->id, 60);

        RunScheduledImport::dispatch($feed->id, 'manual', auth()->id());
        ActivityLog::record('scheduled_import.run_requested', $feed);
        $this->dispatch('toast', message: 'Tâche lancée : actualisez l\'historique dans quelques instants.');
    }

    public function refreshRuns(): void
    {
        $this->authorize('products');
        unset($this->record);
    }

    public function delete(): void
    {
        $this->authorize('products');
        $feed = $this->record;
        if (! $feed) {
            return;
        }
        ActivityLog::record('scheduled_import.deleted', $feed, ['name' => $feed->name]);
        $feed->delete();

        session()->flash('toast', 'Tâche supprimée');
        $this->redirectRoute('admin.scheduled-imports.index', navigate: true);
    }

    public function render(): View
    {
        $record = $this->record;

        return view('livewire.admin.scheduled-imports.form', [
            'record' => $record,
            'remote' => $this->isRemote(),
            'hasPassword' => $record?->password !== null && $record?->source === $this->source,
            'defaultPort' => ScheduledImport::DEFAULT_PORTS[$this->source] ?? null,
            'schedulerRunning' => RunDueScheduledImports::schedulerIsRunning(),
        ])->title($record ? $record->name : 'Créer une tâche planifiée');
    }
}
