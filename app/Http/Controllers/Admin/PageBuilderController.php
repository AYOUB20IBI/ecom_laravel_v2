<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Collection;
use App\Models\Media;
use App\Models\Page;
use App\Models\PageTemplate;
use App\Models\ProductImage;
use App\Support\BuilderLoop;
use App\Support\BuilderWidgets;
use App\Support\CssScope;
use App\Support\ImageUploader;
use App\Support\LayoutTemplate;
use App\Support\PageBuilder;
use App\Support\Theme;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Constructeur de pages (GrapesJS) b7al Elementor, for pages and for templates
 * (sections, en-têtes, pieds de page). Permission « content » everywhere; custom
 * JavaScript is owner-only.
 */
class PageBuilderController extends Controller
{
    public function edit(Request $request, Page $page): View
    {
        Gate::authorize('content');

        return $this->editor($request, [
            'title' => $page->title,
            'subtitle' => 'Page',
            'backUrl' => route('admin.pages.edit', $page),
            'exportUrl' => route('admin.pages.export', $page),
            'previewUrl' => route('pages.show', $page->slug),
            'saveUrl' => route('admin.pages.builder.update', $page),
            'renameUrl' => route('admin.pages.builder.rename', $page),
            'kind' => 'page',
            'project' => $page->usesBuilder() ? $page->builder : null,
            'html' => $page->usesBuilder() ? null : (string) $page->body,
            'css' => (string) $page->builder_css,
            'customCss' => (string) $page->custom_css,
            'customJs' => (string) $page->custom_js,
        ]);
    }

    public function editTemplate(Request $request, PageTemplate $template): View
    {
        Gate::authorize('content');

        return $this->editor($request, [
            'title' => $template->name,
            'subtitle' => (PageTemplate::KINDS[$template->kind] ?? 'Modèle').($template->isCard() ? ' · '.PageTemplate::CARD_SOURCES[$template->cardSource()] : ''),
            'backUrl' => route('admin.page-templates.index', ['tab' => $template->kind]),
            'exportUrl' => route('admin.page-templates.export', $template),
            'previewUrl' => $template->isThemePart() ? url('/') : ($template->isLayout() ? LayoutTemplate::previewUrl($template) : null),
            'saveUrl' => route('admin.page-templates.builder.update', $template),
            'renameUrl' => route('admin.page-templates.rename', $template),
            'kind' => $template->kind,
            'project' => $template->project ?: null,
            'html' => (string) $template->html,
            'css' => (string) $template->css,
            'customCss' => (string) $template->custom_css,
            'customJs' => (string) $template->custom_js,
            'cardSource' => $template->isCard() ? $template->cardSource() : ($template->isLayout() ? $template->kind : null),
        ]);
    }

    public function update(Request $request, Page $page): JsonResponse
    {
        Gate::authorize('content');
        $data = $this->validated($request, $page->custom_js);

        $page->fill([
            'editor' => 'builder',
            'builder' => $data['project'],
            'body' => $data['html'],
            'builder_css' => $data['css'],
            'custom_css' => $data['custom_css'],
            'custom_js' => $data['custom_js'],
        ])->save();

        ActivityLog::record('page.builder_saved', $page, $page->wasChanged('custom_js') ? ['custom_js' => 'updated'] : null);

        return response()->json(['message' => 'Page enregistrée']);
    }

    public function updateTemplate(Request $request, PageTemplate $template): JsonResponse
    {
        Gate::authorize('content');
        $data = $this->validated($request, $template->custom_js);

        $template->fill([
            'project' => $data['project'],
            'html' => $data['html'],
            'css' => $data['css'],
            'custom_css' => $data['custom_css'],
            'custom_js' => $data['custom_js'],
        ])->save();

        ActivityLog::record('page_template.updated', $template, $template->wasChanged('custom_js') ? ['custom_js' => 'updated'] : null);

        return response()->json(['message' => 'Modèle enregistré']);
    }

    /** Rename the template from the builder's top bar. */
    public function renameTemplate(Request $request, PageTemplate $template): JsonResponse
    {
        Gate::authorize('content');
        $template->update(['name' => self::cleanName($request, 120)]);
        ActivityLog::record('page_template.updated', $template, ['name' => $template->name]);

        return response()->json(['name' => $template->name, 'message' => 'Modèle renommé']);
    }

    /** Change the page title from the builder's top bar (the URL / slug stays the same). */
    public function renamePage(Request $request, Page $page): JsonResponse
    {
        Gate::authorize('content');
        $page->update(['title' => self::cleanName($request, 190)]);
        ActivityLog::record('page.updated', $page, ['title' => $page->title]);

        return response()->json(['name' => $page->title, 'message' => 'Titre modifié']);
    }

    private static function cleanName(Request $request, int $max): string
    {
        $request->validate(['name' => ['required', 'string', 'max:'.$max]]);
        $name = trim(strip_tags((string) $request->input('name')));
        if ($name === '') {
            throw ValidationException::withMessages(['name' => 'Le nom est obligatoire.']);
        }

        return $name;
    }

    /** GrapesJS asset manager upload → médiathèque (WebP, UUID, finfo). */
    public function upload(Request $request): JsonResponse
    {
        Gate::authorize('content');

        $files = array_slice(Arr::wrap($request->file('files')), 0, 10);
        validator(['files' => $files], [
            'files' => ['required', 'array', 'max:10'],
            'files.*' => ImageUploader::rules(),
        ])->validate();

        $assets = [];
        foreach ($files as $file) {
            $data = ImageUploader::store($file, 'files');
            $media = Media::create($data + [
                'original_name' => Str::limit($file->getClientOriginalName(), 250, ''),
                'user_id' => $request->user()->id,
            ]);
            $assets[] = ['src' => $media->url(), 'name' => $media->original_name, 'width' => $media->width, 'height' => $media->height, 'type' => 'image', 'group' => 'files'];
        }

        return response()->json(['data' => $assets]);
    }

    /** Live preview of a dynamic widget inside the editor canvas. */
    public function widget(Request $request): JsonResponse
    {
        Gate::authorize('content');

        $data = $request->validate([
            'type' => ['required', Rule::in(BuilderWidgets::TYPES)],
            'params' => ['nullable', 'array', 'max:40'],
            'params.*' => ['nullable', 'string', 'max:300'],
        ]);

        return response()->json(['html' => BuilderWidgets::render($data['type'], array_filter($data['params'] ?? [], 'is_string'))]);
    }

    /** Import a page / section / header / footer JSON into the open editor (sanitized here). */
    public function import(Request $request): JsonResponse
    {
        Gate::authorize('content');
        $request->validate(['json' => ['required', 'string', 'max:3000000']]);

        $data = PageBuilder::import($request->input('json'));
        if (! $request->user()->is_owner) {
            $data['custom_js'] = '';
        }

        return response()->json($data);
    }

    public function export(Page $page): Response
    {
        Gate::authorize('content');

        $project = $page->usesBuilder() ? (array) $page->builder : ['pages' => [['component' => (string) $page->body]]];
        ActivityLog::record('page.exported', $page);

        return self::download(
            PageBuilder::export($page->title, 'page', $project, $page->body, $page->builder_css, ['custom_css' => $page->custom_css, 'custom_js' => $page->custom_js]),
            'page-'.$page->slug,
        );
    }

    public static function download(string $json, string $name): Response
    {
        return response($json, 200, [
            'Content-Type' => 'application/json; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.(Str::slug($name) ?: 'export').'.json"',
        ]);
    }

    /** @return array<string, mixed> */
    public static function templatePayload(PageTemplate $template): array
    {
        return [
            'id' => $template->id,
            'name' => $template->name,
            'kind' => $template->kind,
            'project' => $template->kind === 'page' ? $template->project : null,
            // A section keeps its styles to itself once inserted: wrapped and its CSS scoped (CssScope).
            'html' => $template->kind === 'page' ? (string) $template->html : '<div class="ce-tpl-'.$template->id.'">'.$template->html.'</div>',
            'css' => $template->kind === 'page' ? (string) $template->css : CssScope::scope($template->css.PHP_EOL.$template->custom_css, '.ce-tpl-'.$template->id),
        ];
    }

    /** @return array{project: array, html: string, css: string, custom_css: string, custom_js: ?string} */
    private function validated(Request $request, ?string $currentJs): array
    {
        $request->validate([
            'project' => ['required', 'array'],
            'html' => ['nullable', 'string', 'max:'.PageBuilder::MAX_HTML_BYTES],
            'css' => ['nullable', 'string', 'max:'.PageBuilder::MAX_CSS_BYTES],
            'custom_css' => ['nullable', 'string', 'max:'.PageBuilder::MAX_CSS_BYTES],
            'custom_js' => ['nullable', 'string', 'max:'.PageBuilder::MAX_JS_BYTES],
        ]);

        return [
            'project' => PageBuilder::project($request->input('project')),
            'html' => PageBuilder::cleanHtml($request->input('html')),
            'css' => PageBuilder::cleanCss($request->input('css')),
            'custom_css' => PageBuilder::cleanCss($request->input('custom_css')) ?: null,
            // Arbitrary JavaScript on the storefront: only the store owner may change it.
            'custom_js' => $request->user()->is_owner ? (trim((string) $request->input('custom_js')) ?: null) : $currentJs,
        ];
    }

    /** Fichiers + product and collection pictures, for the image picker. */
    private static function mediaLibrary(): array
    {
        $files = Media::query()->where('mime', 'like', 'image/%')->latest('id')->limit(200)->get(['id', 'path', 'original_name', 'width', 'height'])
            ->map(fn (Media $m) => ['src' => $m->url(), 'name' => $m->original_name, 'width' => $m->width, 'height' => $m->height, 'group' => 'files']);
        $products = ProductImage::query()->with('product:id,title')->latest('id')->limit(200)->get(['id', 'product_id', 'path', 'external_url'])
            ->map(fn (ProductImage $i) => ['src' => $i->url(), 'name' => $i->product?->title ?? 'Produit', 'group' => 'products']);
        $collections = Collection::query()->whereNotNull('image_path')->limit(100)->get(['id', 'title', 'image_path'])
            ->map(fn (Collection $c) => ['src' => $c->imageUrl(), 'name' => $c->title, 'group' => 'collections']);

        return $files->concat($products)->concat($collections)->unique('src')->values()->all();
    }

    /** @param  array<string, mixed>  $target */
    private function editor(Request $request, array $target): View
    {
        return view('admin.page-builder', [
            'target' => $target,
            'config' => [
                'kind' => $target['kind'],
                'project' => $target['project'],
                'html' => $target['html'],
                'css' => $target['css'],
                'customCss' => $target['customCss'],
                'customJs' => $target['customJs'],
                'canEditJs' => (bool) $request->user()->is_owner,
                'saveUrl' => $target['saveUrl'],
                'renameUrl' => $target['renameUrl'],
                'uploadUrl' => route('admin.pages.builder.upload'),
                'templateUrl' => route('admin.page-templates.store'),
                'widgetUrl' => route('admin.builder.widget'),
                'importUrl' => route('admin.builder.import'),
                'canvasStyles' => [...Theme::fontUrls(), ...Theme::fontUrlsIn(($target['css'] ?? '').($target['customCss'] ?? '')), Vite::asset('resources/css/app.css')],
                'canvasCss' => Theme::canvasCss(),
                'assets' => self::mediaLibrary(),
                'options' => BuilderWidgets::editorOptions(),
                'cardSource' => $target['cardSource'] ?? null,
                'cardSample' => isset($target['cardSource'])
                    ? (isset(LayoutTemplate::FIELDS[$target['cardSource']]) ? LayoutTemplate::sample($target['cardSource']) : BuilderLoop::sample($target['cardSource']))
                    : null,
                'layoutBlocks' => isset($target['cardSource']) ? (LayoutTemplate::BLOCKS[$target['cardSource']] ?? []) : [],
                'cardsUrl' => route('admin.page-templates.index', ['tab' => 'card']),
                'menusUrl' => route('admin.menus.index'),
                'templates' => PageTemplate::query()->whereNotIn('kind', ['card', ...PageTemplate::LAYOUTS])->latest('id')->limit(100)->get()
                    ->map(fn (PageTemplate $t) => self::templatePayload($t))->all(),
            ],
        ]);
    }
}
