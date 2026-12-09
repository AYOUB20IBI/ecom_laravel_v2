<?php

use App\Livewire\Admin\Menus\Form as MenuForm;
use App\Livewire\Admin\Pages\Form as PageForm;
use App\Livewire\Admin\Theme\Edit as ThemeEdit;
use App\Models\Collection;
use App\Models\Menu;
use App\Models\Page;
use App\Models\Product;
use App\Models\Setting;
use Database\Seeders\MenusSeeder;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

test('home page renders the theme sections', function () {
    Product::factory()->withVariant(15000)->create(['title' => 'Babouche cuir']);

    $this->get('/')->assertOk()
        ->assertSee('Bienvenue dans notre boutique')
        ->assertSee('Babouche cuir')
        ->assertSee('150,00 MAD');
});

test('hidden sections are not rendered', function () {
    $theme = Setting::group('theme');
    $theme['home_sections'][0]['enabled'] = false;
    Setting::put('theme', $theme);

    $this->get('/')->assertOk()->assertDontSee('Bienvenue dans notre boutique');
});

test('product page shows active products only', function () {
    $active = Product::factory()->withVariant(9900, 3)->create();
    $draft = Product::factory()->draft()->withVariant()->create();

    $this->get(route('products.show', $active->slug))->assertOk()
        ->assertSee($active->title)
        ->assertSee('99,00 MAD')
        ->assertSee('application/ld+json', false);

    $this->get(route('products.show', $draft->slug))->assertNotFound();
});

test('collection page lists its active products and sorts by price', function () {
    $collection = Collection::factory()->create(['slug' => 'ete']);
    $cheap = Product::factory()->withVariant(5000)->create(['title' => 'Produit pas cher']);
    $expensive = Product::factory()->withVariant(90000)->create(['title' => 'Produit cher']);
    $other = Product::factory()->withVariant()->create(['title' => 'Hors collection']);
    $collection->products()->attach([$expensive->id => ['position' => 1], $cheap->id => ['position' => 2]]);

    $this->get('/collections/ete?sort=price_asc')->assertOk()
        ->assertSeeInOrder(['Produit pas cher', 'Produit cher'])
        ->assertDontSee('Hors collection');

    $this->get('/collections/ete')->assertSeeInOrder(['Produit cher', 'Produit pas cher']);
});

test('unpublished collections are hidden and invalid filters rejected', function () {
    Collection::factory()->create(['slug' => 'privee', 'is_published' => false]);

    $this->get('/collections/privee')->assertNotFound();
    $this->get('/collections/all?sort=hack')->assertRedirect();
});

test('collection page runs a bounded number of queries', function () {
    Product::factory()->count(24)->withVariant()->create();

    DB::enableQueryLog();
    $this->get('/collections/all')->assertOk();

    expect(count(DB::getQueryLog()))->toBeLessThan(15);
});

test('search finds products and is rate limited', function () {
    Product::factory()->withVariant()->create(['title' => 'Tajine en terre cuite']);

    $this->get('/recherche?q=tajine')->assertOk()->assertSee('Tajine en terre cuite');

    foreach (range(1, 29) as $i) {
        $this->get('/recherche?q=x'.$i);
    }
    $this->get('/recherche?q=tajine')->assertStatus(429);
});

test('pages are sanitized and only published ones are public', function () {
    Livewire::actingAs(staff(['content']))->test(PageForm::class)
        ->set('title', 'À propos')
        ->set('body', '<p>Bonjour</p><img src=x onerror=alert(1)><a href="javascript:alert(1)">x</a>')
        ->call('save')
        ->assertHasNoErrors();

    $page = Page::where('slug', 'a-propos')->firstOrFail();
    expect($page->body)->not->toContain('onerror')->not->toContain('javascript:');

    $this->get('/pages/a-propos')->assertOk()->assertSee('Bonjour');

    $page->update(['is_published' => false]);
    $this->get('/pages/a-propos')->assertNotFound();
});

test('menus resolve links and drop unsafe urls', function () {
    $page = Page::factory()->create(['slug' => 'livraison', 'title' => 'Livraison']);

    $items = Menu::resolveItems([
        ['label' => 'Livraison', 'type' => 'page', 'ref' => $page->id, 'url' => null, 'children' => []],
        ['label' => 'Piège', 'type' => 'url', 'ref' => null, 'url' => 'javascript:alert(1)', 'children' => []],
        ['label' => 'Insta', 'type' => 'url', 'ref' => null, 'url' => 'https://instagram.com/x', 'children' => []],
    ]);

    expect(collect($items)->pluck('url')->all())->toBe(['/pages/livraison', 'https://instagram.com/x']);
});

test('menu editor adds, nests and saves items; header shows them', function () {
    $this->seed(MenusSeeder::class);
    $collection = Collection::factory()->create(['title' => 'Nouveautés', 'slug' => 'nouveautes']);
    $menu = Menu::where('handle', 'main-menu')->firstOrFail();

    $component = Livewire::actingAs(staff(['content']))->test(MenuForm::class, ['menu' => $menu])
        ->call('openItem')
        ->set('editing.label', 'Nouveautés')
        ->set('editing.type', 'collection')
        ->set('editing.ref', (string) $collection->id)
        ->call('saveItem')
        ->assertHasNoErrors();

    $lastId = collect($component->get('items'))->last()['id'];
    $component->call('indent', $lastId)->call('save')->assertHasNoErrors();

    expect($menu->fresh()->items[1]['children'][0]['label'])->toBe('Nouveautés');
    $this->get('/')->assertSee('/collections/nouveautes', false);
});

test('menu editor rejects javascript links', function () {
    $this->seed(MenusSeeder::class);

    Livewire::actingAs(staff(['content']))->test(MenuForm::class, ['menu' => Menu::first()])
        ->call('openItem')
        ->set('editing.label', 'X')->set('editing.type', 'url')->set('editing.url', 'javascript:alert(1)')
        ->call('saveItem')
        ->assertHasErrors('editing.url');
});

test('theme editor saves colors and sections', function () {
    Livewire::actingAs(staff(['content']))->test(ThemeEdit::class)
        ->set('primaryColor', '#112233')
        ->call('addSection', 'newsletter')
        ->call('save')
        ->assertHasNoErrors();

    $theme = Setting::group('theme');
    expect($theme['primary_color'])->toBe('#112233')
        ->and(collect($theme['home_sections'])->pluck('type'))->toContain('newsletter');

    $this->get('/')->assertSee('--store-primary: #112233', false);
});

test('theme editor rejects bad colors and links', function () {
    Livewire::actingAs(staff(['content']))->test(ThemeEdit::class)
        ->set('primaryColor', 'red;}</style><script>')
        ->call('save')
        ->assertHasErrors('primaryColor');

    $component = Livewire::actingAs(staff(['content']))->test(ThemeEdit::class);
    $component->set('sections.0.settings.button_url', 'javascript:alert(1)')->call('save')->assertHasErrors('sections.0.settings.button_url');
});

test('content screens need the content permission', function () {
    $user = staff(['products']);

    $this->actingAs($user)->get(route('admin.pages.index'))->assertForbidden();
    $this->actingAs($user)->get(route('admin.menus.index'))->assertForbidden();
    $this->actingAs($user)->get(route('admin.theme.edit'))->assertForbidden();
    Livewire::actingAs($user)->test(ThemeEdit::class)->assertForbidden();
});
