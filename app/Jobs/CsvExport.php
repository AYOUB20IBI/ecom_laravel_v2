<?php

namespace App\Jobs;

use App\Models\BackgroundTask;
use App\Support\Spreadsheet\MetafieldColumns;
use App\Support\Spreadsheet\Text;
use App\Support\Spreadsheet\XlsxWriter;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\Csv\Writer;
use Throwable;

/**
 * Base for queued exports, Excel (.xlsx) or CSV (CLAUDE.md, règle 13).
 * Progress is kept on a BackgroundTask (shown at the top of the admin); the file lands in
 * storage/app/private/exports/{user}/ and is downloaded through the task (owner only).
 * Rows may hold Text (kept as text: phones, SKUs) and dates (real dates in Excel).
 */
abstract class CsvExport implements ShouldQueue
{
    use Queueable;

    public int $timeout = 600;

    public int $tries = 1;

    /** @param  array<string, mixed>  $filters */
    public function __construct(public int $taskId, public array $filters = []) {}

    private ?MetafieldColumns $metafieldColumns = null;

    /** Champs méta columns (definitions loaded once per job). */
    protected function metafields(): MetafieldColumns
    {
        return $this->metafieldColumns ??= new MetafieldColumns;
    }

    /** File name: commandes, clients, produits… */
    abstract public static function type(): string;

    /** BackgroundTask type: orders.export… */
    abstract public static function taskType(): string;

    /** Shown in the progress panel. */
    abstract public static function label(): string;

    /** @return list<string> */
    abstract protected function header(): array;

    /** Write rows with $write(array $row). */
    abstract protected function rows(callable $write): void;

    /** Number of rows, for the progress bar (null = unknown). */
    protected function total(): ?int
    {
        return null;
    }

    /** Name of the first sheet (Excel). */
    protected function sheetName(): string
    {
        return static::label();
    }

    /**
     * More sheets, Excel only (a CSV has one table): name => [header, rows callable($write)].
     *
     * @return array<string, array{0: list<string>, 1: callable(callable): void}>
     */
    protected function extraSheets(): array
    {
        return [];
    }

    protected function isXlsx(): bool
    {
        return ($this->filters['format'] ?? 'xlsx') === 'xlsx';
    }

    public const FORMATS = ['xlsx' => 'Excel (.xlsx)', 'csv' => 'CSV'];

    /** Create the task and queue the job. */
    public static function start(int $userId, array $filters = [], string $format = 'xlsx'): BackgroundTask
    {
        $task = BackgroundTask::begin($userId, static::taskType(), static::label());
        static::dispatch($task->id, [...$filters, 'format' => array_key_exists($format, self::FORMATS) ? $format : 'xlsx']);

        return $task;
    }

    public function handle(): void
    {
        $task = BackgroundTask::find($this->taskId);
        if (! $task) {
            return;
        }
        $task->start($this->total());

        $directory = 'exports/'.$task->user_id;
        Storage::disk('local')->makeDirectory($directory);
        $xlsx = $this->isXlsx();
        $path = $directory.'/'.Str::uuid().($xlsx ? '.xlsx' : '.csv');
        $full = Storage::disk('local')->path($path);

        $rows = 0;
        if ($xlsx) {
            $sheet = new XlsxWriter($full, $this->sheetName());
            $write = function (array $row) use ($sheet, $task, &$rows) {
                $sheet->row(array_map(fn ($v) => $this->safe($v, true), $row));
                $rows++;
                $task->advance();
            };
            $sheet->header($this->header());
            $this->rows($write);
            foreach ($this->extraSheets() as $name => [$header, $fill]) {
                $sheet->addSheet($name);
                $sheet->header($header);
                $fill($write);
            }
            $sheet->close();
        } else {
            file_put_contents($full, "\xEF\xBB\xBF"); // UTF-8 BOM: Excel reads the accents correctly
            $csv = Writer::from($full, 'a');
            $csv->insertOne($this->header());
            $this->rows(function (array $row) use ($csv, $task, &$rows) {
                $csv->insertOne(array_map(fn ($v) => $this->safe($v, false), $row));
                $rows++;
                $task->advance();
            });
        }

        $task->finish(['rows' => $rows], $path);
    }

    public function failed(?Throwable $e): void
    {
        BackgroundTask::find($this->taskId)?->fail('L\'export a échoué. Réessayez.');
    }

    /**
     * Neutralise formula injection (=, +, -, @ at the start of a text cell).
     * CSV: dates as « 2026-12-07 14:30 », phones as ="0612…" so Excel keeps the leading zero.
     */
    private function safe(mixed $value, bool $xlsx): mixed
    {
        if ($value instanceof DateTimeInterface) {
            return $xlsx ? $value : $value->format('Y-m-d H:i');
        }
        if ($value instanceof Text) {
            if ($xlsx) {
                return $value;
            }

            return preg_match('/^[+0][0-9 .()-]{3,29}$/', $value->value) ? '="'.$value->value.'"' : $this->safe($value->value, false);
        }
        if (is_int($value) || is_float($value) || is_bool($value) || $value === null) {
            return $xlsx ? $value : (string) $value;
        }

        $value = (string) $value;
        if ($xlsx) {
            return $value; // inline text in .xlsx is never a formula
        }

        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) && ! is_numeric($value) ? "'".$value : $value;
    }
}
