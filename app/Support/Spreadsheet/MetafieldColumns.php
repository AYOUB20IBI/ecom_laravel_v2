<?php

namespace App\Support\Spreadsheet;

use App\Models\Media;
use App\Models\Metafield;
use App\Models\MetafieldDefinition;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/**
 * Champs méta in exports / imports, b7al Shopify: one column per definition,
 * header « Matière (product.metafields.custom.matiere) ». Import reads any header ending with
 * « (owner.metafields.namespace.key) » (or the bare « owner.metafields.namespace.key »):
 * a value is validated like in the admin editor; an empty cell removes the value;
 * an invalid value is skipped (logged), the rest of the row is still imported.
 */
class MetafieldColumns
{
    /** @var array<string, Collection<int, MetafieldDefinition>> */
    private array $definitions = [];

    /** @return Collection<int, MetafieldDefinition> */
    public function definitions(string $ownerType): Collection
    {
        return $this->definitions[$ownerType] ??= MetafieldDefinition::query()
            ->where('owner_type', $ownerType)->orderBy('position')->orderBy('id')->get();
    }

    public static function header(MetafieldDefinition $definition): string
    {
        return $definition->name.' ('.$definition->owner_type.'.metafields.'.$definition->handle().')';
    }

    /** @return list<string> */
    public function headers(string $ownerType): array
    {
        return $this->definitions($ownerType)->map(fn ($d) => self::header($d))->values()->all();
    }

    /**
     * Stored values of many owners at once (no N+1): owner id => definition id => value.
     *
     * @param  iterable<int>  $ownerIds
     * @return array<int, array<int, string>>
     */
    public function values(string $ownerType, iterable $ownerIds): array
    {
        $ids = collect($ownerIds)->filter()->unique()->values();
        if ($ids->isEmpty() || $this->definitions($ownerType)->isEmpty()) {
            return [];
        }

        $map = [];
        Metafield::query()->where('owner_type', $ownerType)->whereIn('owner_id', $ids)
            ->get(['owner_id', 'definition_id', 'value'])
            ->each(function (Metafield $m) use (&$map) {
                $map[$m->owner_id][$m->definition_id] = (string) $m->value;
            });

        return $map;
    }

    /**
     * Cells of one owner, in the headers' order. Files are written as their link.
     *
     * @param  array<int, array<int, string>>  $values  from values()
     * @return list<string|Text>
     */
    public function cells(string $ownerType, array $values, ?int $ownerId, bool $blank = false): array
    {
        $definitions = $this->definitions($ownerType);
        if ($blank || ! $ownerId) {
            return array_fill(0, $definitions->count(), '');
        }

        $mediaUrls = $this->mediaUrls($definitions, $values);

        return $definitions->map(function (MetafieldDefinition $d) use ($values, $ownerId, $mediaUrls) {
            $value = $values[$ownerId][$d->id] ?? '';
            if ($value !== '' && $d->type === 'file') {
                return $mediaUrls[(int) $value] ?? $value;
            }

            return in_array($d->type, ['single_line_text', 'multi_line_text'], true) ? Text::of($value) : $value;
        })->values()->all();
    }

    /** @return array<int, string> media id => absolute link */
    private function mediaUrls(Collection $definitions, array $values): array
    {
        $fileIds = $definitions->where('type', 'file')->pluck('id')->all();
        if (! $fileIds) {
            return [];
        }
        static $cache = [];
        $ids = [];
        foreach ($values as $byDefinition) {
            foreach ($fileIds as $id) {
                if (isset($byDefinition[$id]) && ! isset($cache[(int) $byDefinition[$id]])) {
                    $ids[] = (int) $byDefinition[$id];
                }
            }
        }
        if ($ids) {
            Media::query()->whereIn('id', array_unique($ids))->get()->each(function (Media $m) use (&$cache) {
                $cache[$m->id] = url($m->url());
            });
        }

        return $cache;
    }

    /**
     * Saves the champs méta found in an imported row. Only columns present in the file are touched.
     *
     * @param  array<string, string>  $row  header (or column key) => cell
     * @return int number of values written or removed
     */
    public function import(string $ownerType, int $ownerId, array $row): int
    {
        $definitions = $this->definitions($ownerType)->keyBy(fn ($d) => strtolower($d->handle()));
        if ($definitions->isEmpty()) {
            return 0;
        }

        $changed = 0;
        foreach ($row as $header => $cell) {
            if (! preg_match('/(?:^|\()\s*([a-z_]+)\.metafields\.([a-z0-9_]+)\.([a-z0-9_]+)\s*\)?\s*$/i', (string) $header, $m)
                || strtolower($m[1]) !== $ownerType) {
                continue;
            }
            $definition = $definitions->get(strtolower($m[2].'.'.$m[3]));
            if (! $definition) {
                continue; // unknown champ méta: create its definition first in Paramètres
            }

            $value = $this->prepare($definition, trim((string) $cell));
            if ($value === false) {
                Log::info("Import : champ méta {$definition->handle()} ignoré pour {$ownerType} #{$ownerId} (valeur invalide).");

                continue;
            }

            $current = Metafield::query()->where('owner_type', $ownerType)->where('owner_id', $ownerId)->where('definition_id', $definition->id)->first();
            if ($value === null) {
                if ($current) {
                    $current->delete();
                    $changed++;
                }

                continue;
            }
            if ($current?->value !== $value) {
                Metafield::query()->updateOrCreate(
                    ['definition_id' => $definition->id, 'owner_id' => $ownerId],
                    ['owner_type' => $ownerType, 'value' => $value],
                );
                $changed++;
            }
        }

        return $changed;
    }

    /** Validated, normalised value; null = empty (remove), false = invalid. */
    private function prepare(MetafieldDefinition $definition, string $value): string|false|null
    {
        if ($value === '') {
            return null;
        }

        $value = match ($definition->type) {
            'boolean' => match (mb_strtolower($value)) {
                'true', 'vrai', 'oui', 'yes', '1' => 'true',
                'false', 'faux', 'non', 'no', '0' => 'false',
                default => $value,
            },
            'date' => substr((string) (SheetReader::date($value) ?? $value), 0, 10),
            'decimal' => str_replace(',', '.', $value),
            'file' => (string) ($this->mediaId($value) ?? $value),
            default => $value,
        };

        if (Validator::make(['v' => $value], ['v' => $definition->valueRules()])->fails()) {
            return false;
        }

        return $definition->normalize($value);
    }

    /** A file can be given by its id or by its link (as exported). */
    private function mediaId(string $value): ?int
    {
        if (ctype_digit($value)) {
            return (int) $value;
        }
        $path = parse_url($value, PHP_URL_PATH);
        if (! $path) {
            return null;
        }
        $path = ltrim(preg_replace('#^/storage/#', '', $path) ?? $path, '/');

        return Media::query()->where('path', urldecode($path))->value('id');
    }
}
