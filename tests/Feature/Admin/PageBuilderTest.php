<?php

use App\Livewire\Admin\Pages\Form as PageForm;
use App\Livewire\Admin\Pages\Index as PagesIndex;
use App\Livewire\Admin\PageTemplates\Index as TemplatesIndex;
use App\Livewire\Admin\Theme\Index as ThemeIndex;
use App\Models\ActivityLog;
use App\Models\Collection;
use App\Models\Page;
use App\Models\PageTemplate;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Setting;
use App\Support\PageBuilder;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;

function builderPage(array $attributes = []): Page
{
    return Page::create(array_merge(['title' => 'À propos', 'slug' => 'a-propos', 'body' => '<p>Bonjour</p>', 'is_published' => true], $attributes));
}

function builderPayload(array $overrides = []): array
{
    return array_merge([
        'project' => ['pages' => [['component' => '<section>x</section>']], 'styles' => [], 'evil' => 'drop'],
        'html' => '<section id="i1" class="ce-hero" style="color:red;background:url(javascript:alert(1))" onclick="x()"><h1>Titre</h1><script>alert(1)</script><a href="javascript:alert(1)">x</a></section>',
        'css' => '@import url(//evil.test/x.css); #i1{color:red}</style><script>',
    ], $overrides);
}

test('the page builder needs the content permission', function () {
    $page = builderPage();

    $this->actingAs(staff(['orders']))->get(route('admin.pages.builder', $page))->assertForbidden();
    $this->actingAs(staff(['orders']))->putJson(route('admin.pages.builder.update', $page), builderPayload())->assertForbidden();
    $this->actingAs(staff(['content']))->get(route('admin.pages.builder', $page))->assertOk()->assertSee('page-builder-config', false);
});

test('saving from the builder sanitizes html and css', function () {
    $page = builderPage();

    $this->actingAs(staff(['content']))
        ->putJson(route('admin.pages.builder.update', $page), builderPayload())
        ->assertOk()->assertJson(['message' => 'Page enregistrée']);

    $page->refresh();
    expect($page->usesBuilder())->toBeTrue()
        ->and($page->body)->toContain('<section id="i1" class="ce-hero" style="color:red;background:none')
        ->and($page->body)->not->toContain('script')
        ->and($page->body)->not->toContain('onclick')
        ->and($page->body)->not->toContain('javascript:')
        ->and($page->builder_css)->not->toContain('@import')
        ->and($page->builder_css)->not->toContain('<')
        ->and($page->builder_css)->toContain('#i1{color:red}')
        ->and($page->builder)->not->toHaveKey('evil')
        ->and(ActivityLog::where('action', 'page.builder_saved')->exists())->toBeTrue();
});

test('the builder rejects an invalid project', function () {
    $page = builderPage();

    $this->actingAs(staff(['content']))
        ->putJson(route('admin.pages.builder.update', $page), builderPayload(['project' => ['nope' => 1]]))
        ->assertUnprocessable();
});

test('a builder page renders its css and the products of a collection', function () {
    $collection = Collection::factory()->create(['title' => 'Robes', 'slug' => 'robes']);
    $product = Product::factory()->withVariant()->create(['title' => 'Robe en lin']);
    $collection->products()->attach($product->id, ['position' => 1]);

    builderPage([
        'editor' => 'builder',
        'body' => PageBuilder::cleanHtml('<section class="ce-x"><h2>Nos robes</h2><div data-ce-collection="robes" data-ce-limit="4"></div></section>'),
        'builder_css' => '.ce-x{padding:10px}',
    ]);

    $this->get(route('pages.show', 'a-propos'))
        ->assertOk()
        ->assertSee('.ce-x{padding:10px}', false)
        ->assertSee('Nos robes')
        ->assertSee('Robe en lin');
});

test('a page can be exported and imported as json', function () {
    $page = builderPage(['editor' => 'builder', 'builder' => ['pages' => [['component' => '<p>Hi</p>']]], 'body' => '<p>Hi</p>', 'builder_css' => 'p{color:red}']);

    $json = $this->actingAs(staff(['content']))->get(route('admin.pages.export', $page))
        ->assertOk()->assertHeader('Content-Type', 'application/json; charset=utf-8')
        ->getContent();
    expect(json_decode($json, true))->toMatchArray(['format' => PageBuilder::FORMAT, 'name' => 'À propos', 'kind' => 'page']);

    $file = UploadedFile::fake()->createWithContent('page.json', $json);
    Livewire::actingAs(staff(['content']))->test(PagesIndex::class)
        ->set('importFile', $file)
        ->call('import')
        ->assertHasNoErrors();

    $imported = Page::where('slug', 'a-propos-2')->firstOrFail();
    expect($imported->usesBuilder())->toBeTrue()
        ->and($imported->is_published)->toBeFalse()
        ->and($imported->body)->toBe('<p>Hi</p>')
        ->and($imported->builder_css)->toBe('p{color:red}');
});

test('importing a file that is not a builder export fails', function () {
    $file = UploadedFile::fake()->createWithContent('page.json', json_encode(['hello' => 'world']));

    Livewire::actingAs(staff(['content']))->test(PagesIndex::class)
        ->set('importFile', $file)
        ->call('import')
        ->assertHasErrors('importFile');

    expect(Page::count())->toBe(0);
});

test('templates are saved from the builder, exported, imported and turned into pages', function () {
    $user = staff(['content']);

    $this->actingAs($user)->postJson(route('admin.page-templates.store'), [
        'name' => 'Bannière été', 'kind' => 'section', 'html' => '<section class="b"><img src="x" onerror="alert(1)"></section>', 'css' => '.b{color:red}',
    ])->assertOk()->assertJsonPath('template.name', 'Bannière été');

    $template = PageTemplate::firstOrFail();
    expect($template->html)->not->toContain('onerror')->and($template->user_id)->toBe($user->id);

    $json = $this->actingAs($user)->get(route('admin.page-templates.export', $template))->assertOk()->getContent();

    Livewire::actingAs($user)->test(TemplatesIndex::class)
        ->set('importFile', UploadedFile::fake()->createWithContent('modele.json', $json))
        ->call('import')
        ->assertHasNoErrors()
        ->call('createPage', $template->id)
        ->assertRedirect();

    expect(PageTemplate::count())->toBe(2)
        ->and(Page::where('title', 'Bannière été')->where('editor', 'builder')->exists())->toBeTrue()
        ->and(ActivityLog::where('action', 'page_template.imported')->exists())->toBeTrue();

    Livewire::actingAs($user)->test(TemplatesIndex::class)->call('delete', $template->id);
    expect(PageTemplate::count())->toBe(1);
});

test('templates need the content permission', function () {
    $this->actingAs(staff(['orders']))->get(route('admin.page-templates.index'))->assertForbidden();
    $this->actingAs(staff(['orders']))->postJson(route('admin.page-templates.store'), ['name' => 'x', 'kind' => 'page'])->assertForbidden();
});

test('a builder page can go back to the text editor', function () {
    $page = builderPage(['editor' => 'builder', 'builder' => ['pages' => []], 'body' => '<section class="x"><h2>Titre</h2><p>Texte</p></section>', 'builder_css' => 'p{}']);

    Livewire::actingAs(staff(['content']))->test(PageForm::class, ['page' => $page])
        ->call('useRichEditor')
        ->assertSet('editor', 'rich');

    $page->refresh();
    expect($page->usesBuilder())->toBeFalse()
        ->and($page->builder)->toBeNull()
        ->and($page->body)->toContain('<h2>Titre</h2>')
        ->and($page->body)->not->toContain('<section');
});

test('saving the page form keeps the builder content', function () {
    $page = builderPage(['editor' => 'builder', 'builder' => ['pages' => []], 'body' => '<section class="x">Builder</section>']);

    Livewire::actingAs(staff(['content']))->test(PageForm::class, ['page' => $page])
        ->set('title', 'Nouveau titre')
        ->set('body', '<p>autre</p>')
        ->call('save');

    expect($page->fresh()->body)->toBe('<section class="x">Builder</section>')
        ->and($page->fresh()->title)->toBe('Nouveau titre');
});

test('the online store overview shows the theme and the visibility needs the settings permission', function () {
    $this->actingAs(staff(['content']))->get(route('admin.theme.index'))->assertOk()->assertSee('Modifier le thème')->assertSee('Atelier');
    $this->actingAs(staff(['content']))->get(route('admin.theme.edit'))->assertOk();

    Livewire::actingAs(staff(['content']))->test(ThemeIndex::class)->call('setVisibility', 'private')->assertForbidden();
    expect(Setting::get('storefront.visibility'))->toBe('public');
});

test('a private store shows a coming soon page to visitors but not to staff', function () {
    Livewire::actingAs(owner())->test(ThemeIndex::class)
        ->set('privateMessage', 'Ouverture le 1er janvier')
        ->call('makePrivate');

    expect(Setting::get('storefront.visibility'))->toBe('private');

    auth()->logout();
    $this->get('/')->assertStatus(503)->assertSee('Ouverture le 1er janvier');
    $this->get(route('pages.show', 'x'))->assertStatus(503);

    $this->actingAs(staff(['orders']))->get('/')->assertOk();

    Livewire::actingAs(owner())->test(ThemeIndex::class)->call('setVisibility', 'public');
    auth()->logout();
    $this->get('/')->assertOk();
});

test('dynamic widgets render menus, products, store info and embeds', function () {
    Setting::put('store', array_replace(Setting::group('store'), ['email' => 'salam@boutique.ma', 'name' => 'Dar Lalla']));
    $sale = Product::factory()->withVariant()->create(['title' => 'Caftan soldé']);
    $sale->variants()->update(['price' => 100, 'compare_at_price' => 150]);
    Product::factory()->withVariant()->create(['title' => 'Jellaba neuve']);

    $html = PageBuilder::cleanHtml(
        '<div data-ce-widget="products" data-ce-source="sale" data-ce-limit="4" data-ce-columns="3" class="grid-x"></div>'
        .'<div data-ce-widget="store" data-ce-field="email"></div>'
        .'<div data-ce-widget="copyright"></div>'
        .'<div data-ce-widget="unknown"></div>'
        .'<div class="ce-video" data-ce-video-url="https://youtu.be/abc"><iframe src="https://www.youtube-nocookie.com/embed/abc123"></iframe></div>'
        .'<iframe src="https://evil.test/embed/x"></iframe>'
    );
    $rendered = PageBuilder::render($html);

    expect($rendered)->toContain('Caftan soldé')
        ->and($rendered)->not->toContain('Jellaba neuve')
        ->and($rendered)->toContain('class="grid-x"')
        ->and($rendered)->toContain('mailto:salam@boutique.ma')
        ->and($rendered)->toContain('© '.date('Y').' Dar Lalla')
        ->and($rendered)->toContain('https://www.youtube-nocookie.com/embed/abc123')
        ->and($rendered)->not->toContain('evil.test');
});

test('the widget preview endpoint renders a widget for the editor', function () {
    Product::factory()->withVariant()->create(['title' => 'Babouches']);

    $this->actingAs(staff(['content']))
        ->postJson(route('admin.builder.widget'), ['type' => 'products', 'params' => ['source' => 'latest', 'limit' => '2']])
        ->assertOk()->assertJsonPath('html', fn ($html) => str_contains($html, 'Babouches'));

    $this->actingAs(staff(['content']))->postJson(route('admin.builder.widget'), ['type' => 'evil'])->assertUnprocessable();
    $this->actingAs(staff(['orders']))->postJson(route('admin.builder.widget'), ['type' => 'logo'])->assertForbidden();
});

test('custom css is saved for everyone but custom javascript only by the owner', function () {
    $page = builderPage();
    $payload = builderPayload(['custom_css' => '.x{color:red}</style>', 'custom_js' => 'alert(1)']);

    $this->actingAs(staff(['content']))->putJson(route('admin.pages.builder.update', $page), $payload)->assertOk();
    expect($page->fresh()->custom_css)->toBe('.x{color:red}/style>')
        ->and($page->fresh()->custom_js)->toBeNull();

    $this->actingAs(owner())->putJson(route('admin.pages.builder.update', $page), array_merge($payload, ['custom_js' => 'console.log("</script><b>")']))->assertOk();
    expect($page->fresh()->custom_js)->toBe('console.log("</script><b>")');

    // A staff member saving again keeps the owner's script.
    $this->actingAs(staff(['content']))->putJson(route('admin.pages.builder.update', $page), builderPayload(['custom_js' => 'evil()']))->assertOk();
    expect($page->fresh()->custom_js)->toBe('console.log("</script><b>")');

    $this->get(route('pages.show', $page->slug))->assertOk()
        ->assertSee('console.log("<\/script><b>")', false)
        ->assertDontSee('console.log("</script>', false);
});

test('a section or page json can be imported into the editor', function () {
    $json = PageBuilder::export('Bandeau', 'section', ['pages' => []], '<section class="b" onclick="x()">Hi</section>', '.b{color:red}', ['custom_js' => 'alert(1)']);

    $this->actingAs(staff(['content']))->postJson(route('admin.builder.import'), ['json' => $json])
        ->assertOk()
        ->assertJson(['kind' => 'section', 'name' => 'Bandeau', 'html' => '<section class="b">Hi</section>', 'css' => '.b{color:red}', 'custom_js' => '']);

    $this->actingAs(owner())->postJson(route('admin.builder.import'), ['json' => $json])->assertJson(['custom_js' => 'alert(1)']);
    $this->actingAs(staff(['content']))->postJson(route('admin.builder.import'), ['json' => '{"x":1}'])->assertUnprocessable();
});

test('an active header and footer template replace the storefront ones', function () {
    $user = staff(['content']);

    Livewire::actingAs($user)->test(TemplatesIndex::class)->call('createPart', 'header')->assertRedirect();
    $header = PageTemplate::where('kind', 'header')->firstOrFail();
    expect($header->is_active)->toBeFalse();

    $this->actingAs($user)->get(route('admin.page-templates.builder', $header))->assertOk();
    $this->actingAs($user)->putJson(route('admin.page-templates.builder.update', $header), [
        'project' => ['pages' => []],
        'html' => '<div class="my-head">Mon en-tête <div data-ce-widget="copyright"></div></div>',
        'css' => '.my-head{color:red}',
    ])->assertOk();

    $this->get('/')->assertOk()->assertDontSee('Mon en-tête');

    Livewire::actingAs($user)->test(TemplatesIndex::class)->call('toggleActive', $header->id);
    expect($header->fresh()->is_active)->toBeTrue();

    $this->get('/')->assertOk()->assertSee('Mon en-tête')->assertSee('.my-head{color:red}', false)->assertSee('© '.date('Y'), false);

    // Only one active header.
    Livewire::actingAs($user)->test(TemplatesIndex::class)->call('createPart', 'header');
    $second = PageTemplate::where('kind', 'header')->latest('id')->first();
    Livewire::actingAs($user)->test(TemplatesIndex::class)->call('toggleActive', $second->id);
    expect($header->fresh()->is_active)->toBeFalse()->and($second->fresh()->is_active)->toBeTrue();

    Livewire::actingAs($user)->test(TemplatesIndex::class)->call('toggleActive', $second->id);
    $this->get('/')->assertOk()->assertDontSee('Mon en-tête');
});

test('images can take a dynamic source and a safe link on click', function () {
    $collection = Collection::factory()->create(['title' => 'Robes', 'slug' => 'robes', 'image_path' => 'collections/robes.webp']);

    $html = PageBuilder::cleanHtml(
        '<img src="/a.webp" alt="a" data-ce-link="javascript:alert(1)">'
        .'<img src="/b.webp" alt="b" data-ce-link="/collections/robes" data-ce-link-blank="true">'
        .'<img src="/c.webp" alt="c" data-ce-image="collection:robes" data-ce-link="@dynamic">'
        .'<img src="/d.webp" alt="d" data-ce-image="product:inconnu">'
    );
    $rendered = PageBuilder::render($html);

    expect($rendered)->not->toContain('href="javascript')
        ->and($rendered)->toContain('<a href="/collections/robes" target="_blank" rel="noopener noreferrer" class="ce-image-link"><img src="/b.webp"')
        ->and($rendered)->toContain('<a href="'.route('collections.show', 'robes').'" class="ce-image-link"><img src="'.$collection->imageUrl().'"')
        ->and($rendered)->toContain('src="/d.webp"');
});

test('backgrounds keep safe videos and overlays only', function () {
    $html = PageBuilder::cleanHtml(
        '<section class="ce-bg-host">'
        .'<video class="ce-bg-media" src="https://cdn.example.com/fond.mp4" autoplay muted loop playsinline onplay="alert(1)"></video>'
        .'<video class="ce-bg-media" src="javascript:alert(1)"></video>'
        .'<iframe class="ce-bg-media" src="https://www.youtube-nocookie.com/embed/abc123?autoplay=1&amp;mute=1"></iframe>'
        .'<iframe class="ce-bg-media" src="https://evil.example.com/embed/x"></iframe>'
        .'<div class="ce-bg-overlay"></div><h2>Titre</h2></section>'
    );

    expect($html)->toContain('src="https://cdn.example.com/fond.mp4"')
        ->and($html)->toContain('autoplay')
        ->and($html)->not->toContain('onplay')
        ->and($html)->not->toContain('javascript:')
        ->and($html)->toContain('youtube-nocookie.com/embed/abc123')
        ->and($html)->not->toContain('evil.example.com')
        ->and($html)->toContain('<div class="ce-bg-overlay"></div>');

    expect(PageBuilder::cleanCss('#s{background-image:url("https://cdn.example.com/a.jpg");background-size:cover}#t{background-image:url(javascript:alert(1))}'))
        ->toContain('url("https://cdn.example.com/a.jpg")')
        ->not->toContain('javascript');
});

test('loop grid repeats a card template with dynamic data, query and pagination', function () {
    $sale = Product::factory()->withVariant()->create(['title' => 'Caftan soldé', 'vendor' => 'Atelier Fès']);
    $sale->variants()->update(['price' => 100, 'compare_at_price' => 150]);
    Product::factory()->withVariant()->create(['title' => 'Jellaba neuve']);
    Product::factory()->withVariant()->create(['title' => 'Babouches']);
    Product::factory()->draft()->withVariant()->create(['title' => 'Brouillon caché']);

    $card = PageTemplate::create([
        'name' => 'Ma carte', 'kind' => 'card', 'source' => 'products', 'project' => [],
        'html' => PageBuilder::cleanHtml('<div class="my-card"><a class="ce-card__cover" data-ce-bind="url" href="#"></a><h3 data-ce-bind="title" onclick="x()">Titre</h3><span data-ce-bind="compare_price">Prix barré</span><b data-ce-bind="vendor">Vendeur</b><a data-ce-bind="url" href="#">Voir</a></div>'),
        'css' => '.my-card{color:red}',
    ]);

    // Grid of 2 per page, sorted by title, own card template.
    $html = PageBuilder::cleanHtml('<div data-ce-widget="loop" data-ce-source="products" data-ce-template="'.$card->id.'" data-ce-sort="title" data-ce-limit="2" data-ce-pagination="numbers"></div>');
    $rendered = PageBuilder::render($html);

    expect($rendered)->toContain('<h3>Babouches</h3>')
        ->and($rendered)->toContain('<h3>Caftan soldé</h3>')
        ->and($rendered)->not->toContain('Jellaba neuve')
        ->and($rendered)->not->toContain('Brouillon caché')
        ->and($rendered)->not->toContain('onclick')
        ->and($rendered)->toContain('.my-card{color:red}')
        ->and($rendered)->toContain('aria-label="Caftan soldé"')
        ->and($rendered)->toContain('href="'.route('products.show', $sale->slug).'"')
        ->and($rendered)->toContain('Atelier Fès')
        ->and($rendered)->toContain('?ce1=2');
    // Only the sale product has a compare price: the empty field is removed elsewhere.
    expect(substr_count($rendered, '<span>'))->toBe(1);

    // Page 2 through the widget's own query parameter.
    $this->get('/?ce1=2'); // sets the current request
    request()->query->set('ce1', '2');
    expect(PageBuilder::render($html))->toContain('Jellaba neuve')->not->toContain('<h3>Babouches</h3>');

    // Carousel of sale products with the built-in card.
    $carousel = PageBuilder::render(PageBuilder::cleanHtml('<div data-ce-widget="loop" data-ce-layout="carousel" data-ce-query="sale" data-ce-autoplay="true" data-ce-dots="true"></div>'));
    expect($carousel)->toContain('data-ce-carousel')->toContain('data-ce-autoplay="5000"')->toContain('Caftan soldé')->not->toContain('Babouches');

    // Other sources and an unknown collection.
    Collection::factory()->create(['title' => 'Robes', 'slug' => 'robes', 'is_published' => true]);
    expect(PageBuilder::render('<div data-ce-widget="loop" data-ce-source="collections"></div>'))->toContain('Robes')
        ->and(PageBuilder::render('<div data-ce-widget="loop" data-ce-query="collection" data-ce-collection="inconnue" data-ce-empty="Rien ici"></div>'))->toContain('Rien ici');
});

test('card templates are created per source and never become pages', function () {
    $user = staff(['content']);

    Livewire::actingAs($user)->test(TemplatesIndex::class)->call('createCard', 'posts')->assertRedirect();
    $card = PageTemplate::where('kind', 'card')->latest('id')->first();
    expect($card->source)->toBe('posts')->and($card->html)->toContain('data-ce-bind="title"');

    Livewire::actingAs($user)->test(TemplatesIndex::class)->call('createCard', 'evil')->assertNotFound();
    Livewire::actingAs($user)->test(TemplatesIndex::class)->call('createPage', $card->id)->assertNotFound();
    Livewire::actingAs(staff(['orders']))->test(TemplatesIndex::class)->assertForbidden();

    $this->actingAs($user)->get(route('admin.page-templates.builder', $card))->assertOk()->assertSee('Carte · Articles');
});

test('templates and pages can be renamed from the builder', function () {
    $template = PageTemplate::create(['name' => 'Ancien', 'kind' => 'section', 'project' => [], 'html' => '', 'css' => '']);
    $page = Page::factory()->create(['title' => 'Avant', 'slug' => 'avant']);

    $this->actingAs(staff(['content']))->patchJson(route('admin.page-templates.rename', $template), ['name' => ' <b>Nouveau</b> nom '])
        ->assertOk()->assertJsonPath('name', 'Nouveau nom');
    $this->actingAs(staff(['content']))->patchJson(route('admin.pages.builder.rename', $page), ['name' => 'Après'])->assertOk();
    $this->actingAs(staff(['content']))->patchJson(route('admin.page-templates.rename', $template), ['name' => '<i></i>'])->assertUnprocessable();
    $this->actingAs(staff(['content']))->patchJson(route('admin.page-templates.rename', $template), ['name' => str_repeat('a', 121)])->assertUnprocessable();
    $this->actingAs(staff(['orders']))->patchJson(route('admin.page-templates.rename', $template), ['name' => 'Pirate'])->assertForbidden();

    expect($template->fresh()->name)->toBe('Nouveau nom')
        ->and($page->fresh()->title)->toBe('Après')
        ->and($page->fresh()->slug)->toBe('avant')
        ->and(ActivityLog::where('action', 'page_template.updated')->exists())->toBeTrue();
});

test('the builder opens when products have pictures, external links included', function () {
    $page = Page::factory()->create();
    $product = Product::factory()->withVariant()->create(['status' => 'active']);
    ProductImage::create(['product_id' => $product->id, 'path' => 'products/a.webp', 'position' => 0]);
    ProductImage::create(['product_id' => $product->id, 'path' => '', 'external_url' => 'https://cdn.example.com/caftan.jpg', 'position' => 1]);
    $other = Product::factory()->withVariant()->create(['status' => 'active']);
    ProductImage::create(['product_id' => $other->id, 'path' => '', 'external_url' => 'https://cdn.example.com/tajine.jpg', 'position' => 0]);

    $this->actingAs(staff(['content']))->get(route('admin.pages.builder', $page))->assertOk()
        ->assertSee('cdn.example.com', false);
});
