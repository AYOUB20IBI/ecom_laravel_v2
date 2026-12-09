<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\PageTemplate;
use App\Support\PageBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Modèles du constructeur (page entière ou section): création depuis l'éditeur et export JSON. */
class PageTemplateController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        Gate::authorize('content');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'kind' => ['required', Rule::in(array_keys(PageTemplate::KINDS))],
            'project' => ['nullable', 'array'],
            'html' => ['nullable', 'string', 'max:'.PageBuilder::MAX_HTML_BYTES],
            'css' => ['nullable', 'string', 'max:'.PageBuilder::MAX_CSS_BYTES],
        ]);

        $html = PageBuilder::cleanHtml($data['html'] ?? '');
        $template = PageTemplate::create([
            'name' => trim(strip_tags($data['name'])) ?: 'Modèle',
            'kind' => $data['kind'],
            // A section is inserted from its HTML + CSS; a page keeps the full editor project.
            'project' => $data['kind'] !== 'section' && ! empty($data['project']) ? PageBuilder::project($data['project']) : ['pages' => [['component' => $html]]],
            'html' => $html,
            'css' => PageBuilder::cleanCss($data['css'] ?? ''),
            'user_id' => $request->user()->id,
        ]);

        ActivityLog::record('page_template.created', $template);

        return response()->json(['message' => 'Modèle enregistré', 'template' => PageBuilderController::templatePayload($template)]);
    }

    public function export(PageTemplate $template): Response
    {
        Gate::authorize('content');
        ActivityLog::record('page_template.exported', $template);

        return PageBuilderController::download(
            PageBuilder::export($template->name, $template->kind, (array) $template->project, $template->html, $template->css, ['custom_css' => $template->custom_css, 'custom_js' => $template->custom_js]),
            'modele-'.$template->name,
        );
    }
}
