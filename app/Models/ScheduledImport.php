<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Tâche planifiée: a file fetched from SFTP / FTP / Google Drive / a URL on a schedule,
 * whose rows update the variants' stock and prices and the products' positions.
 */
class ScheduledImport extends Model
{
    public const SOURCES = [
        'sftp' => 'SFTP',
        'ftp' => 'FTP',
        'ftps' => 'FTPS (FTP sécurisé)',
        'google_drive' => 'Google Drive / Google Sheets',
        'url' => 'Lien web (HTTPS)',
    ];

    public const FREQUENCIES = [
        '15' => 'Toutes les 15 minutes',
        '30' => 'Toutes les 30 minutes',
        '60' => 'Toutes les heures',
        '360' => 'Toutes les 6 heures',
        '720' => 'Toutes les 12 heures',
        'daily' => 'Tous les jours',
    ];

    public const MATCH_BY = [
        'sku' => 'SKU de la variante',
        'barcode' => 'Code-barres de la variante',
        'handle' => 'Handle du produit',
    ];

    /** Field => [label, default column, level]. */
    public const FIELDS = [
        'stock' => ['Stock', 'stock', 'variant'],
        'price' => ['Prix', 'price', 'variant'],
        'compare_at_price' => ['Prix barré', 'compare_at_price', 'variant'],
        'cost' => ['Coût', 'cost', 'variant'],
        'position' => ['Position du produit', 'position', 'product'],
    ];

    public const DEFAULT_PORTS = ['sftp' => 22, 'ftp' => 21, 'ftps' => 21];

    protected $fillable = [
        'name', 'is_active', 'source', 'host', 'port', 'username', 'password', 'remote_path', 'url', 'host_fingerprint',
        'sheet', 'match_by', 'columns', 'update_fields', 'frequency', 'daily_at', 'next_run_at',
        'last_run_at', 'last_status', 'last_message', 'user_id',
    ];

    protected $hidden = ['password'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'port' => 'integer',
            'password' => 'encrypted',
            'columns' => 'array',
            'update_fields' => 'array',
            'next_run_at' => 'datetime',
            'last_run_at' => 'datetime',
        ];
    }

    public function runs(): HasMany
    {
        return $this->hasMany(ScheduledImportRun::class)->latest('id');
    }

    public function latestRun(): HasOne
    {
        return $this->hasOne(ScheduledImportRun::class)->latestOfMany();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeDue(Builder $query): void
    {
        $query->where('is_active', true)->whereNotNull('next_run_at')->where('next_run_at', '<=', now());
    }

    public function isRemoteServer(): bool
    {
        return in_array($this->source, ['sftp', 'ftp', 'ftps'], true);
    }

    /** Column of the file for a field (or the key), lowercase like SheetReader's headers. */
    public function column(string $field): string
    {
        $default = $field === 'key' ? $this->match_by : (self::FIELDS[$field][1] ?? $field);

        return mb_strtolower(trim((string) ($this->columns[$field] ?? '') ?: $default));
    }

    /** Next run after $from: every N minutes, or every day at « daily_at » (store time zone). */
    public function nextRunAfter(CarbonInterface $from): CarbonInterface
    {
        if ($this->frequency !== 'daily') {
            return $from->copy()->addMinutes(max(15, (int) $this->frequency))->startOfMinute();
        }

        [$hour, $minute] = array_map('intval', explode(':', $this->daily_at ?: '06:00') + [1 => 0]);
        $next = $from->copy()->setTime($hour, $minute);

        return $next->lessThanOrEqualTo($from) ? $next->addDay() : $next;
    }

    public function frequencyLabel(): string
    {
        return $this->frequency === 'daily'
            ? 'Tous les jours à '.$this->daily_at
            : (self::FREQUENCIES[$this->frequency] ?? $this->frequency);
    }

    /** « Stock, Prix, Position du produit ». */
    public function fieldsLabel(): string
    {
        return collect($this->update_fields ?? [])->map(fn ($f) => self::FIELDS[$f][0] ?? null)->filter()->implode(', ');
    }

    /** Where the file comes from, without secrets. */
    public function sourceSummary(): string
    {
        if ($this->isRemoteServer()) {
            return self::SOURCES[$this->source].' · '.$this->host.($this->remote_path ? ' · '.$this->remote_path : '');
        }

        return self::SOURCES[$this->source] ?? $this->source;
    }
}
