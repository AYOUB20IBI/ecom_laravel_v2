<?php

namespace App\Jobs;

use App\Models\Page;
use App\Support\Html;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * CSV / Excel import of pages (queue), matched by `handle` (slug). Pages made with the page builder
 * keep their content: only title, publication and SEO change.
 */
class ImportPages extends CsvImport
{
    public const COLUMNS = ['handle', 'title', 'body', 'published', 'seo_title', 'seo_description'];

    public static function taskType(): string
    {
        return 'pages.import';
    }

    public static function label(): string
    {
        return 'Import des pages';
    }

    protected function logAction(): string
    {
        return 'page.imported';
    }

    protected function importItem(string $handle, array $rows): bool
    {
        $row = $rows[0];
        $page = Page::firstOrNew(['slug' => Str::limit($handle, 190, '')]);
        $created = ! $page->exists;

        $title = Str::limit(trim(strip_tags($row['title'] ?? '')), 190, '');
        if ($title === '' && $created) {
            throw new InvalidArgumentException('titre manquant');
        }

        $body = (string) ($row['body'] ?? '');
        $page->fill([
            'title' => $title ?: $page->title,
            'body' => ! $page->usesBuilder() && $body !== '' ? Html::clean(Str::limit($body, 200000, '')) : ($page->body ?? ''),
            'is_published' => self::flag($row['published'] ?? '', $page->is_published ?? true),
            'seo_title' => self::seo($row['seo_title'] ?? null, $page->seo_title, 70),
            'seo_description' => self::seo($row['seo_description'] ?? null, $page->seo_description, 320),
        ])->save();

        return $created;
    }

    /** « true / oui / 1 » or « false / non / 0 »; empty keeps the current value. */
    public static function flag(string $cell, bool $current): bool
    {
        $cell = strtolower(trim($cell));

        return $cell === '' ? $current : in_array($cell, ['true', '1', 'oui', 'yes', 'publiée', 'publié'], true);
    }
}
