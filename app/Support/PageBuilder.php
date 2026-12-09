<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Constructeur de pages (GrapesJS, dans l'admin):
 * HTML and CSS coming from the editor are sanitized before save (CLAUDE.md, règle 8),
 * export / import uses one JSON format, and dynamic blocks are rendered server-side.
 */
class PageBuilder
{
    public const FORMAT = 'commerce-engine/page-builder';

    public const VERSION = 1;

    public const MAX_PROJECT_BYTES = 2_000_000;

    public const MAX_HTML_BYTES = 500_000;

    public const MAX_CSS_BYTES = 200_000;

    public const MAX_JS_BYTES = 100_000;

    public const KINDS = ['page', 'section', 'header', 'footer', 'card'];

    private const LAYOUT = ['section', 'header', 'footer', 'article', 'aside', 'nav', 'main', 'figure', 'figcaption', 'div', 'span'];

    private const GLOBAL_ATTRIBUTES = ['class', 'id', 'title'];

    public static function cleanHtml(?string $html): string
    {
        $html = (string) $html;
        if (strlen($html) > self::MAX_HTML_BYTES) {
            throw ValidationException::withMessages(['builder' => 'La page est trop volumineuse.']);
        }

        $config = (new HtmlSanitizerConfig)
            ->allowSafeElements()
            ->allowLinkSchemes(['https', 'http', 'mailto', 'tel'])
            ->allowRelativeLinks()
            ->allowMediaSchemes(['https', 'http'])
            ->allowRelativeMedias()
            ->forceAttribute('a', 'rel', 'noopener noreferrer')
            ->withMaxInputLength(self::MAX_HTML_BYTES);

        foreach (self::LAYOUT as $element) {
            $config = $config->allowElement($element, self::GLOBAL_ATTRIBUTES);
        }
        // Embeds: only known video / map players (BuilderEmbedSanitizer checks the host).
        $config = $config
            ->allowElement('iframe', ['src', 'width', 'height', 'title', 'allow', 'allowfullscreen', 'loading'])
            ->forceAttribute('iframe', 'referrerpolicy', 'strict-origin-when-cross-origin')
            // Background videos (muted, no controls): src goes through the media URL rules.
            ->allowElement('video', ['src', 'poster', 'autoplay', 'muted', 'loop', 'playsinline', 'preload'])
            ->withAttributeSanitizer(new BuilderEmbedSanitizer)
            ->withAttributeSanitizer(new BuilderStyleSanitizer);

        foreach ([...self::GLOBAL_ATTRIBUTES, 'style'] as $attribute) {
            $config = $config->allowAttribute($attribute, '*');
        }
        $config = $config->allowAttribute('target', ['a'])
            ->allowAttribute('data-ce-bind', '*'); // card templates: dynamic field (BuilderLoop)
        foreach (BuilderWidgets::ATTRIBUTES as $attribute) {
            $config = $config->allowAttribute($attribute, ['div']);
        }
        foreach (BuilderWidgets::IMAGE_ATTRIBUTES as $attribute) {
            $config = $config->allowAttribute($attribute, ['img']);
        }

        return (new HtmlSanitizer($config))->sanitize($html);
    }

    /** Inline style="" value: same rules as the stylesheet, no braces. */
    public static function cleanInlineStyle(string $style): ?string
    {
        $style = trim(str_replace(['{', '}'], '', self::cleanCss($style)));

        return $style === '' ? null : mb_substr($style, 0, 2000);
    }

    /** Custom JavaScript (owner only): kept as typed, made safe to print inside <script>. */
    public static function scriptForOutput(?string $js): string
    {
        return preg_replace(['#</(script)#i', '#<!--#'], ['<\/$1', '<\!--'], (string) $js);
    }

    /** CSS from the editor: no tag break-out, imports, scripts or remote fonts. */
    public static function cleanCss(?string $css): string
    {
        $css = (string) $css;
        if (strlen($css) > self::MAX_CSS_BYTES) {
            throw ValidationException::withMessages(['builder' => 'Les styles de la page sont trop volumineux.']);
        }

        $css = str_replace(['<', '\\'], '', $css);
        $css = preg_replace('/@import[^;]*;?/i', '', $css);
        // Whole words only: « transition-behavior » (added by the editor) is a normal property.
        $css = preg_replace('/(?<![\w-])(expression|behavior|-moz-binding)\s*[:(]/i', 'blocked(', $css);
        // url(): only same-site paths or https images.
        $css = preg_replace_callback('/url\(\s*([\'"]?)(.*?)\1\s*\)/i', function ($m) {
            $url = trim($m[2]);

            return preg_match('#^(https://|/(?!/))#i', $url) && ! preg_match('/[\s"\'()]/', $url) ? 'url("'.$url.'")' : 'none';
        }, $css);

        return trim($css);
    }

    /** @return array<string, mixed> validated GrapesJS project data */
    public static function project(mixed $project): array
    {
        if (is_string($project)) {
            $project = json_decode($project, true);
        }
        if (! is_array($project) || ! isset($project['pages']) || ! is_array($project['pages'])) {
            throw ValidationException::withMessages(['builder' => 'Les données de la page sont invalides.']);
        }
        if (strlen(json_encode($project)) > self::MAX_PROJECT_BYTES) {
            throw ValidationException::withMessages(['builder' => 'La page est trop volumineuse.']);
        }

        // Keep what GrapesJS needs, drop anything else.
        return array_intersect_key($project, array_flip(['assets', 'styles', 'pages', 'symbols', 'dataSources']));
    }

    /** JSON export of a page or a template. */
    /** @param  array{custom_css?: ?string, custom_js?: ?string}  $code */
    public static function export(string $name, string $kind, array $project, ?string $html, ?string $css, array $code = []): string
    {
        return json_encode([
            'format' => self::FORMAT,
            'version' => self::VERSION,
            'kind' => $kind,
            'name' => $name,
            'exported_at' => now()->toIso8601String(),
            'project' => $project,
            'html' => $html,
            'css' => $css,
            'custom_css' => $code['custom_css'] ?? null,
            'custom_js' => $code['custom_js'] ?? null,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * custom_js is returned as typed: the caller keeps it only for the owner.
     *
     * @return array{name:string, kind:string, project:array, html:string, css:string, custom_css:string, custom_js:string}
     */
    public static function import(string $json): array
    {
        $data = json_decode($json, true);

        if (! is_array($data) || ($data['format'] ?? null) !== self::FORMAT) {
            throw ValidationException::withMessages(['import' => 'Ce fichier n\'est pas un export du constructeur de pages.']);
        }
        if ((int) ($data['version'] ?? 0) > self::VERSION) {
            throw ValidationException::withMessages(['import' => 'Ce fichier vient d\'une version plus récente.']);
        }

        return [
            'name' => mb_substr(trim(strip_tags((string) ($data['name'] ?? ''))), 0, 120) ?: 'Modèle importé',
            'kind' => in_array($data['kind'] ?? null, self::KINDS, true) ? $data['kind'] : 'page',
            'project' => self::project($data['project'] ?? null),
            'html' => self::cleanHtml(is_string($data['html'] ?? null) ? $data['html'] : ''),
            'css' => self::cleanCss(is_string($data['css'] ?? null) ? $data['css'] : ''),
            'custom_css' => self::cleanCss(is_string($data['custom_css'] ?? null) ? $data['custom_css'] : ''),
            'custom_js' => is_string($data['custom_js'] ?? null) ? mb_substr($data['custom_js'], 0, self::MAX_JS_BYTES) : '',
        ];
    }

    /** Replace dynamic widgets (products, menu, logo…) with real content. */
    public static function render(?string $html): string
    {
        return BuilderWidgets::renderAll($html);
    }
}
