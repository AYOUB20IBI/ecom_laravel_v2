<?php

namespace App\Jobs;

use App\Models\BlogPost;
use App\Support\Html;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/** CSV / Excel import of blog posts (queue), matched by `handle` (slug). */
class ImportBlogPosts extends CsvImport
{
    public const COLUMNS = ['handle', 'title', 'excerpt', 'body', 'status', 'published_at', 'tags', 'seo_title', 'seo_description'];

    public static function taskType(): string
    {
        return 'blog.import';
    }

    public static function label(): string
    {
        return 'Import des articles de blog';
    }

    protected function logAction(): string
    {
        return 'blog_post.imported';
    }

    protected function importItem(string $handle, array $rows): bool
    {
        $row = $rows[0];
        $post = BlogPost::firstOrNew(['slug' => Str::limit($handle, 190, '')]);
        $created = ! $post->exists;

        $title = Str::limit(trim(strip_tags($row['title'] ?? '')), 190, '');
        if ($title === '' && $created) {
            throw new InvalidArgumentException('titre manquant');
        }

        $status = match (strtolower(trim($row['status'] ?? ''))) {
            'published', 'publié', 'publiée', 'true', '1' => 'published',
            'draft', 'brouillon', 'false', '0' => 'draft',
            default => $post->status ?? 'draft',
        };
        $publishedAt = self::date($row['published_at'] ?? '') ?? $post->published_at;
        if ($status === 'published' && ! $publishedAt) {
            $publishedAt = now();
        }

        $body = (string) ($row['body'] ?? '');
        $excerpt = trim(strip_tags((string) ($row['excerpt'] ?? '')));
        $tags = ($row['tags'] ?? '') !== ''
            ? collect(explode(',', $row['tags']))->map(fn ($t) => Str::limit(trim($t), 40, ''))->filter()->unique()->values()->take(30)->all()
            : $post->tags;

        $post->fill([
            'title' => $title ?: $post->title,
            'excerpt' => $excerpt !== '' ? Str::limit($excerpt, 500, '') : $post->excerpt,
            'body' => $body !== '' ? Html::clean(Str::limit($body, 200000, '')) : ($post->body ?? ''),
            'status' => $status,
            'published_at' => $publishedAt,
            'tags' => $tags ?: null,
            'seo_title' => self::seo($row['seo_title'] ?? null, $post->seo_title, 70),
            'seo_description' => self::seo($row['seo_description'] ?? null, $post->seo_description, 320),
        ]);
        $post->author_id ??= auth()->id();
        $post->save();

        return $created;
    }

    /** 2026-12-09, 2026-12-09 14:30 or 09/12/2026 (Excel dates arrive as text too). */
    private static function date(string $cell): ?Carbon
    {
        $cell = trim($cell);
        if ($cell === '') {
            return null;
        }
        foreach (['Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d', 'd/m/Y H:i', 'd/m/Y'] as $format) {
            try {
                $date = Carbon::createFromFormat('!'.$format, $cell);
                if ($date && $date->format($format) === $cell) {
                    return $date;
                }
            } catch (Throwable) {
                // next format
            }
        }

        return null;
    }
}
