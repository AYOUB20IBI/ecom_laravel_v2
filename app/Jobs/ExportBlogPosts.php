<?php

namespace App\Jobs;

use App\Models\BlogPost;

/** CSV / Excel export of blog posts (queue). Same columns as the import, so a file can be re-imported. */
class ExportBlogPosts extends CsvExport
{
    public static function type(): string
    {
        return 'articles';
    }

    public static function taskType(): string
    {
        return 'blog.export';
    }

    public static function label(): string
    {
        return 'Export des articles de blog';
    }

    protected function total(): ?int
    {
        return BlogPost::count();
    }

    protected function header(): array
    {
        return ImportBlogPosts::COLUMNS;
    }

    protected function rows(callable $write): void
    {
        BlogPost::query()->orderBy('id')->chunk(100, function ($posts) use ($write) {
            foreach ($posts as $post) {
                $write([
                    $post->slug,
                    $post->title,
                    (string) $post->excerpt,
                    (string) $post->body,
                    $post->status,
                    $post->published_at?->format('Y-m-d H:i') ?? '',
                    implode(', ', $post->tags ?? []),
                    (string) $post->seo_title,
                    (string) $post->seo_description,
                ]);
            }
        });
    }
}
