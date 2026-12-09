<?php

use App\Livewire\Admin\Menus\Form as MenuForm;
use App\Livewire\Admin\PageTemplates\Index as TemplatesIndex;
use App\Models\Collection;
use App\Models\Media;
use App\Models\Menu;
use App\Models\PageTemplate;
use App\Support\PageBuilder;
use App\Support\ThemeParts;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(fn () => Storage::fake('public'));

function megaMenu(): Menu
{
    return Menu::create(['handle' => 'main-menu', 'title' => 'Menu principal', 'items' => [
        ['label' => 'Noël', 'type' => 'url', 'url' => '/collections/noel', 'mega' => [
            'enabled' => true, 'layout' => 'columns',
            'images' => [['path' => 'files/noel.webp', 'title' => 'Boutique de Noël', 'url' => '/collections/noel'], ['path' => 'files/x.webp', 'title' => 'Piège', 'url' => 'javascript:alert(1)']],
        ], 'children' => [
            ['label' => 'Tenues de fêtes', 'type' => 'url', 'url' => '/collections/fetes', 'children' => [
                ['label' => 'Robes de fête', 'type' => 'url', 'url' => '/collections/robes', 'children' => []],
            ]],
            ['label' => 'Cadeaux', 'type' => 'url', 'url' => '/collections/cadeaux', 'children' => []],
        ]],
        ['label' => 'Outlet', 'type' => 'url', 'url' => '/collections/outlet', 'children' => []],
    ]]);
}

test('menu editor builds 3 levels and a méga menu with images', function () {
    $menu = Menu::create(['handle' => 'main-menu', 'title' => 'Menu principal', 'items' => []]);
    $collection = Collection::factory()->create(['title' => 'Manteaux', 'slug' => 'manteaux']);

    $c = Livewire::actingAs(staff(['content']))->test(MenuForm::class, ['menu' => $menu])
        ->call('openItem')->set('editing.label', 'Manteaux')->set('editing.type', 'collection')->set('editing.ref', (string) $collection->id)
        ->set('editing.mega.enabled', true)->set('editing.mega.layout', 'feature')
        ->set('megaUpload', UploadedFile::fake()->image('hiver.jpg', 800, 500))
        ->set('editing.mega.images.0.title', 'Plein hiver')
        ->call('saveItem')->assertHasNoErrors();

    $top = $c->get('items')[0]['id'];
    $c->call('openItem', null, $top)->set('editing.label', 'Plein hiver')->set('editing.type', 'url')->set('editing.url', '/collections/hiver')->call('saveItem');
    $column = $c->get('items')[0]['children'][0]['id'];
    $c->call('openItem', null, $column)->set('editing.label', 'Manteaux fille')->set('editing.type', 'url')->set('editing.url', '/collections/fille')->call('saveItem');
    $c->call('save')->assertHasNoErrors();

    $items = $menu->fresh()->items;
    expect($items[0]['mega']['layout'])->toBe('feature')
        ->and($items[0]['mega']['images'][0]['title'])->toBe('Plein hiver')
        ->and($items[0]['children'][0]['children'][0]['label'])->toBe('Manteaux fille')
        ->and(Media::count())->toBe(1);

    // A 4th level is refused, unknown pictures and javascript: links too.
    $leaf = $c->get('items')[0]['children'][0]['children'][0]['id'];
    $c->call('openItem', null, $leaf)->set('editing.label', 'Trop profond')->set('editing.type', 'url')->set('editing.url', '/x')->call('saveItem');
    expect($c->get('items')[0]['children'][0]['children'][0]['children'])->toBe([]);

    $c->call('openItem', $top)->set('editing.mega.images.0.url', 'javascript:alert(1)')->call('saveItem')->assertHasErrors('editing.mega.images.0.url');
    $c->call('openItem', $top)->set('editing.mega.images.0.path', '../../.env')->call('saveItem')->assertHasErrors('editing.mega.images.0.path');
});

test('the méga menu widget renders columns, images and the mobile drawer', function () {
    megaMenu();

    $bar = PageBuilder::render(PageBuilder::cleanHtml('<div data-ce-widget="megamenu" data-ce-handle="main-menu" data-ce-layout="bar"></div>'));
    expect($bar)->toContain('ce-mm__panel')
        ->toContain('>Tenues de fêtes</a>')
        ->toContain('href="/collections/robes"')
        ->toContain('Boutique de Noël')
        ->toContain('/storage/files/noel.webp')
        ->not->toContain('javascript:')
        ->toContain('>Outlet</a>');

    $drawer = PageBuilder::render('<div data-ce-widget="megamenu" data-ce-layout="drawer"></div>');
    expect($drawer)->toContain('ce-mm-drawer__burger')->toContain('Tout voir · Noël');
});

test('the méga menu header starter keeps its options and shows on the storefront', function () {
    megaMenu();
    $user = staff(['content']);

    Livewire::actingAs($user)->test(TemplatesIndex::class)->call('createPart', 'header', 'mega')->assertRedirect();
    $header = PageTemplate::where('kind', 'header')->latest('id')->firstOrFail();
    expect($header->html)->toContain('data-ce-transparent="home"')->toContain('data-ce-sticky="true"')->toContain('data-ce-topbar-hide="true"');

    ThemeParts::activate($header);
    $this->get('/')->assertOk()
        ->assertSee('data-page="home"', false)
        ->assertSee('data-ce-transparent="home"', false)
        ->assertSee('ce-mm__panel', false)
        ->assertSee('Livraison offerte');
});
