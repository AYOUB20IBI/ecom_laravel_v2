<?php

namespace App\Jobs;

use App\Models\ActivityLog;
use App\Models\BackgroundTask;
use App\Models\User;
use App\Support\AdminNotifier;
use App\Support\Spreadsheet\MetafieldColumns;
use App\Support\Spreadsheet\SheetReader;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Base for queued imports, CSV or Excel .xlsx (CLAUDE.md, règle 13). Rows sharing a `handle` form one item
 * (a product and its variants). Progress and the summary are kept on a BackgroundTask.
 */
abstract class CsvImport implements ShouldQueue
{
    use Queueable;

    public const MAX_ROWS = 5000;

    /** Handles listed in the summary when rows are skipped. */
    private const MAX_SKIPPED_SHOWN = 10;

    public int $timeout = 900;

    public int $tries = 1;

    public function __construct(public int $taskId, public string $path) {}

    private ?MetafieldColumns $metafieldColumns = null;

    /** Champs méta columns (definitions loaded once per job). */
    protected function metafields(): MetafieldColumns
    {
        return $this->metafieldColumns ??= new MetafieldColumns;
    }

    /** BackgroundTask type: products.import… */
    abstract public static function taskType(): string;

    abstract public static function label(): string;

    /** ActivityLog action written at the end: product.imported… */
    abstract protected function logAction(): string;

    /**
     * Create or update one item from its rows. Returns true when it was created.
     *
     * @param  list<array<string, string>>  $rows
     */
    abstract protected function importItem(string $handle, array $rows): bool;

    /** Store the uploaded file, create the task and queue the job. */
    public static function start(int $userId, string $path): BackgroundTask
    {
        $task = BackgroundTask::begin($userId, static::taskType(), static::label());
        static::dispatch($task->id, $path);

        return $task;
    }

    public function handle(): void
    {
        $task = BackgroundTask::find($this->taskId);
        if (! $task) {
            Storage::disk('local')->delete($this->path);

            return;
        }

        if ($user = User::find($task->user_id)) {
            Auth::setUser($user); // ActivityLog / inventory movements know who imported
        }

        $groups = $this->groups();
        $task->start(count($groups));

        $created = 0;
        $updated = 0;
        $skipped = [];

        AdminNotifier::muted(function () use ($groups, $task, &$created, &$updated, &$skipped) { // no bell for each imported row
            foreach ($groups as $handle => $rows) {
                try {
                    DB::transaction(function () use ($handle, $rows, &$created, &$updated) {
                        $this->importItem((string) $handle, $rows) ? $created++ : $updated++;
                    }, 3);
                } catch (Throwable $e) {
                    $skipped[] = (string) $handle;
                    Log::warning(static::label()." : « {$handle} » ignoré: ".$e->getMessage());
                }
                $task->advance();
            }
        });

        ActivityLog::record($this->logAction(), null, ['created' => $created, 'updated' => $updated, 'errors' => count($skipped)]);
        Storage::disk('local')->delete($this->path);

        $task->finish([
            'created' => $created,
            'updated' => $updated,
            'errors' => count($skipped),
            'skipped' => array_slice($skipped, 0, self::MAX_SKIPPED_SHOWN),
        ]);
    }

    public function failed(?Throwable $e): void
    {
        Storage::disk('local')->delete($this->path);
        BackgroundTask::find($this->taskId)?->fail('L\'import a échoué : vérifiez que le fichier est un CSV ou un Excel (.xlsx) valide.');
    }

    /**
     * Columns as key => header label (the export's French headers), or key => list of accepted headers.
     * Keys are accepted too.
     *
     * @return array<string, string|list<string>>
     */
    protected function columns(): array
    {
        return [];
    }

    /**
     * SEO cell (seo_title ≤ 70, seo_description ≤ 320): empty keeps the current value, « - » removes it.
     */
    public static function seo(?string $cell, ?string $current, int $max): ?string
    {
        $cell = trim(preg_replace('/\s+/u', ' ', strip_tags((string) $cell)) ?? '');
        if ($cell === '') {
            return $current;
        }

        return $cell === '-' ? null : Str::limit($cell, $max, '');
    }

    /** Rows with the same key form one item (a product and its variants, an order and its items). */
    protected function groupKey(array $row): string
    {
        return Str::slug($row['handle'] ?? '') ?: Str::slug($row['title'] ?? '');
    }

    /** @return array<string, list<array<string, string>>> rows grouped by key */
    protected function groups(): array
    {
        $groups = [];
        foreach ($this->records() as $row) {
            $key = $this->groupKey($row);
            if ($key !== '') {
                $groups[$key][] = $row;
            }
        }

        return $groups;
    }

    /**
     * File rows with headers turned into column keys (labels compared without case or accents of quotes).
     * $sheet: an Excel sheet by name (null = the first one).
     *
     * @return \Generator<int, array<string, string>>
     */
    protected function records(?string $sheet = null): \Generator
    {
        $labels = [];
        foreach ($this->columns() as $key => $label) {
            foreach ((array) $label as $alias) { // a label, or a list of accepted headers
                $labels[self::normalizeHeader($alias)] = $key;
            }
        }

        foreach (SheetReader::rows($this->file(), static::MAX_ROWS, $sheet) as $record) {
            $row = [];
            foreach ($record as $header => $value) {
                $row[$labels[self::normalizeHeader($header)] ?? $header] = $value;
            }
            yield $row;
        }
    }

    /** Full path of the imported file. */
    protected function file(): string
    {
        return Storage::disk('local')->path($this->path);
    }

    /** « Note d’achat » and « note d'achat » are the same header. */
    protected static function normalizeHeader(string $header): string
    {
        $header = mb_strtolower(trim($header));
        $header = str_replace(['’', '‘', "\u{00A0}"], ["'", "'", ' '], $header);

        return preg_replace('/\s+/u', ' ', $header) ?? $header;
    }
}
