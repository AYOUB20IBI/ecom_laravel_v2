<?php

use App\Http\Controllers\Admin\PageBuilderController;
use App\Models\Page;
use App\Models\PageTemplate;
use App\Support\CssScope;
use App\Support\PageBuilder;

test('CSS of a part is kept inside its wrapper', function () {
    $css = '/* note */ body{margin:0} *{box-sizing:border-box} .a,.b:is(.c, .d){color:red} .ce-header.is-transparent .x{top:0}'
        .' body[data-page="home"] .hero{color:#fff} @media (max-width:600px){.a{color:blue}} @keyframes spin{from{opacity:0}to{opacity:1}}';

    expect(CssScope::scope($css, '.ce-footer'))->toBe(
        '.ce-footer{margin:0}.ce-footer *{box-sizing:border-box}.ce-footer .a,.ce-footer .b:is(.c, .d){color:red}'
        .'.ce-footer .ce-header.is-transparent .x{top:0}body[data-page="home"] .ce-footer .hero{color:#fff}'
        .'@media (max-width:600px){.ce-footer .a{color:blue}}@keyframes spin{from{opacity:0}to{opacity:1}}'
    );
    // The part's own wrapper keeps its rules (transparent header).
    expect(CssScope::scope('.ce-header.is-transparent .x{top:0}', '.ce-header'))->toBe('.ce-header.is-transparent .x{top:0}');
});

test('the CSS sanitizer keeps « transition-behavior » (written by the editor) and still blocks behavior:', function () {
    expect(PageBuilder::cleanCss('.a{transition-behavior:normal;transition-duration:.2s}.b{color:red}'))
        ->toBe('.a{transition-behavior:normal;transition-duration:.2s}.b{color:red}')
        ->and(PageBuilder::cleanCss('.a{behavior:url(x.htc)}'))->toContain('blocked(');
});

test('header, footer and page CSS are scoped on the storefront, and inserted sections in the builder', function () {
    PageTemplate::create(['name' => 'Pied', 'kind' => 'footer', 'is_active' => true, 'project' => [], 'html' => '<div class="mon-pied">Pied</div>', 'css' => '.mon-pied{color:red} h2{font-size:50px}']);
    $page = Page::factory()->create(['slug' => 'test-css', 'is_published' => true, 'editor' => 'builder', 'body' => '<h2 class="t">Titre</h2>', 'builder_css' => 'h2{color:blue}']);

    $this->get(route('pages.show', 'test-css'))->assertOk()
        ->assertSee('.ce-footer .mon-pied{color:red}.ce-footer h2{font-size:50px}', false)
        ->assertSee('.ce-page h2{color:blue}', false)
        ->assertDontSee('}h2{font-size:50px}', false);

    $section = PageTemplate::create(['name' => 'Bandeau', 'kind' => 'section', 'project' => [], 'html' => '<p class="x">Hi</p>', 'css' => 'p{color:green}']);
    $payload = PageBuilderController::templatePayload($section);
    expect($payload['html'])->toBe('<div class="ce-tpl-'.$section->id.'"><p class="x">Hi</p></div>')
        ->and($payload['css'])->toBe('.ce-tpl-'.$section->id.' p{color:green}');
});
