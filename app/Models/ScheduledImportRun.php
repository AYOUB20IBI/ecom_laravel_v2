<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScheduledImportRun extends Model
{
    /** Runs kept per task (older ones are deleted). */
    public const KEEP = 50;

    protected $fillable = [
        'scheduled_import_id', 'status', 'trigger', 'rows', 'updated', 'unchanged', 'not_found', 'invalid',
        'details', 'message', 'started_at', 'finished_at', 'user_id',
    ];

    protected function casts(): array
    {
        return [
            'details' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function scheduledImport(): BelongsTo
    {
        return $this->belongsTo(ScheduledImport::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'running' => 'En cours',
            'success' => 'Réussie',
            'failed' => 'Échouée',
            default => $this->status,
        };
    }

    public function statusTone(): string
    {
        return match ($this->status) {
            'running' => 'info',
            'success' => 'success',
            'failed' => 'critical',
            default => 'neutral',
        };
    }
}
