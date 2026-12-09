<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * Import / export running in the queue (CLAUDE.md, règle 13).
 * The admin shows its progress at the top of every page until the user closes it.
 */
class BackgroundTask extends Model
{
    use Prunable;

    /** type => permission needed to see / download it */
    public const PERMISSIONS = [
        'products.export' => 'products',
        'products.import' => 'products',
        'products-woo.export' => 'products',
        'products-woo.import' => 'products',
        'collections.export' => 'products',
        'collections.import' => 'products',
        'orders.export' => 'orders',
        'orders.import' => 'orders',
        'customers.export' => 'customers',
        'customers.import' => 'customers',
        'analytics.export' => 'analytics',
        'pages.export' => 'content',
        'pages.import' => 'content',
        'blog.export' => 'content',
        'blog.import' => 'content',
    ];

    protected $fillable = ['user_id', 'type', 'label', 'status', 'total', 'processed', 'file_path', 'result', 'message', 'started_at', 'finished_at', 'dismissed_at'];

    protected $attributes = ['status' => 'queued', 'processed' => 0];

    /** Last time progress was written (avoid one UPDATE per row). */
    private float $lastWrite = 0;

    protected function casts(): array
    {
        return [
            'result' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'dismissed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function begin(int $userId, string $type, string $label): self
    {
        return self::create(['user_id' => $userId, 'type' => $type, 'label' => $label]);
    }

    /** Tasks shown to the user: running ones, and finished ones not closed yet. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->where('user_id', $user->id)
            ->whereNull('dismissed_at')
            ->where(fn ($q) => $q->whereIn('status', ['queued', 'running'])->orWhere('finished_at', '>=', now()->subDay()));
    }

    public function isActive(): bool
    {
        return in_array($this->status, ['queued', 'running'], true);
    }

    public function isExport(): bool
    {
        return str_ends_with($this->type, '.export');
    }

    public function permission(): string
    {
        return self::PERMISSIONS[$this->type] ?? 'settings';
    }

    public function percent(): ?int
    {
        if ($this->status === 'done') {
            return 100;
        }

        return $this->total ? (int) min(99, floor($this->processed * 100 / $this->total)) : null;
    }

    public function start(?int $total = null): void
    {
        $this->forceFill(['status' => 'running', 'started_at' => now(), 'total' => $total, 'processed' => 0])->save();
        $this->lastWrite = microtime(true);
    }

    /** Count processed items; written to the database at most twice a second. */
    public function advance(int $by = 1): void
    {
        $this->processed += $by;

        if (microtime(true) - $this->lastWrite >= 0.5) {
            $this->lastWrite = microtime(true);
            $this->newQuery()->whereKey($this->id)->update(['processed' => $this->processed, 'updated_at' => now()]);
        }
    }

    /** @param  array<string, int>|null  $result */
    public function finish(?array $result = null, ?string $filePath = null): void
    {
        $this->forceFill([
            'status' => 'done',
            'processed' => max($this->processed, (int) $this->total),
            'result' => $result,
            'file_path' => $filePath,
            'finished_at' => now(),
        ])->save();
    }

    public function fail(string $message = 'La tâche a échoué. Réessayez.'): void
    {
        $this->forceFill(['status' => 'failed', 'message' => $message, 'finished_at' => now()])->save();
    }

    /** Finished a week ago: removed by model:prune (scheduled daily), with the export file. */
    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subWeek());
    }

    protected static function booted(): void
    {
        static::deleting(function (self $task) {
            if ($task->file_path) {
                Storage::disk('local')->delete($task->file_path);
            }
        });
    }
}
