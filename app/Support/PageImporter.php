<?php

namespace App\Support;

use App\Models\ActivityLog;
use App\Models\Page;
use App\Models\PageTemplate;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/** JSON import of the page builder (pages and templates), shared by the admin screens. */
class PageImporter
{
    /** Livewire upload rules: small JSON file only. */
    public static function rules(): array
    {
        return ['required', 'file', 'max:2048', 'mimes:json,txt', 'mimetypes:application/json,text/plain'];
    }

    /** @return array{name:string, kind:string, project:array, html:string, css:string} */
    public static function read(UploadedFile $file): array
    {
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath());
        if (! in_array($mime, ['application/json', 'text/plain'], true)) {
            throw ValidationException::withMessages(['importFile' => 'Le fichier doit être un export JSON.']);
        }

        try {
            return PageBuilder::import((string) file_get_contents($file->getRealPath()));
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(['importFile' => collect($e->errors())->flatten()->first()]);
        }
    }

    /** New hidden page (builder) from imported data or a template. */
    public static function createPage(string $title, array $project, ?string $html, ?string $css, array $code = []): Page
    {
        $page = Page::create([
            'custom_css' => ($code['custom_css'] ?? '') ?: null,
            'custom_js' => auth()->user()?->is_owner ? (($code['custom_js'] ?? '') ?: null) : null,
            'title' => mb_substr($title, 0, 190),
            'slug' => Page::uniqueSlug($title),
            'editor' => 'builder',
            'builder' => $project,
            'body' => $html,
            'builder_css' => $css,
            'is_published' => false,
        ]);

        ActivityLog::record('page.imported', $page);

        return $page;
    }

    public static function createTemplate(array $data): PageTemplate
    {
        // An imported header / footer is never switched on by itself.
        $template = PageTemplate::create(array_merge($data, ['is_active' => false, 'user_id' => auth()->id()]));
        ActivityLog::record('page_template.imported', $template);

        return $template;
    }
}
