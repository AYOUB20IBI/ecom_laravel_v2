<?php

namespace App\Jobs;

use App\Models\Page;

/** CSV / Excel export of pages (queue). Same columns as the import, so a file can be re-imported. */
class ExportPages extends CsvExport
{
    public static function type(): string
    {
        return 'pages';
    }

    public static function taskType(): string
    {
        return 'pages.export';
    }

    public static function label(): string
    {
        return 'Export des pages';
    }

    protected function total(): ?int
    {
        return Page::count();
    }

    protected function header(): array
    {
        return ImportPages::COLUMNS;
    }

    protected function rows(callable $write): void
    {
        Page::query()->orderBy('id')->chunk(100, function ($pages) use ($write) {
            foreach ($pages as $page) {
                $write([
                    $page->slug,
                    $page->title,
                    $page->usesBuilder() ? '' : (string) $page->body, // builder pages keep their design
                    $page->is_published ? 'true' : 'false',
                    (string) $page->seo_title,
                    (string) $page->seo_description,
                ]);
            }
        });
    }
}
