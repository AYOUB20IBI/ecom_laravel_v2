<?php

use App\Livewire\Admin\Pages\Form as PageForm;
use App\Livewire\Admin\Theme\Index as ThemeIndex;
use App\Models\ActivityLog;
use App\Models\Page;
use Livewire\Livewire;

test('the home page shows the theme sections until a page is chosen in Boutique en ligne', function () {
    $page = Page::factory()->create(['title' => 'Bienvenue chez nous', 'slug' => 'bienvenue', 'body' => '<p>Notre histoire</p>', 'is_published' => true]);
    $hidden = Page::factory()->create(['title' => 'Brouillon', 'is_published' => false]);

    $this->get(route('home'))->assertOk()->assertDontSee('Notre histoire');

    Livewire::actingAs(staff(['orders']))->test(ThemeIndex::class)->assertForbidden();

    $theme = Livewire::actingAs(staff(['content']))->test(ThemeIndex::class)
        ->assertSee("Page d'accueil")->assertSee('Sections du thème (par défaut)')->assertSee('Bienvenue chez nous')
        ->set('homePage', (string) $hidden->id)->assertHasErrors('homePage');
    expect(Page::homeId())->toBeNull();

    $theme->set('homePage', (string) $page->id)->assertHasNoErrors()->assertDispatched('toast');
    expect(Page::homeId())->toBe($page->id)
        ->and(ActivityLog::where('action', 'storefront.home_page_changed')->exists())->toBeTrue();

    // « / » shows the page, its own address redirects there, and the sitemap lists it once.
    $this->get(route('home'))->assertOk()->assertSee('Notre histoire')
        ->assertSee('<link rel="canonical" href="'.route('home').'">', false);
    $this->get(route('pages.show', 'bienvenue'))->assertRedirect(route('home'))->assertStatus(301);
    $this->get(route('seo.sitemap'))->assertDontSee('/pages/bienvenue');

    // Hidden page: back to the sections.
    $page->update(['is_published' => false]);
    $this->get(route('home'))->assertOk()->assertDontSee('Notre histoire');

    // Back to the sections from Boutique en ligne.
    $page->update(['is_published' => true]);
    $theme->set('homePage', 'sections');
    expect(Page::homeId())->toBeNull();
});

test('a page can be set as home page from its form, and deleting it brings the sections back', function () {
    $page = Page::factory()->create(['title' => 'Accueil', 'is_published' => true]);
    $user = staff(['content']);

    Livewire::actingAs($user)->test(PageForm::class, ['page' => $page])
        ->assertSee("Utiliser comme page d'accueil")
        ->set('isHome', true)->call('save')->assertHasNoErrors();
    expect(Page::homeId())->toBe($page->id);

    $this->actingAs($user)->get(route('admin.pages.index'))->assertSee("Page d'accueil", false);

    // Hiding the page also stops using it as home page.
    Livewire::actingAs($user)->test(PageForm::class, ['page' => $page])
        ->assertSet('isHome', true)->set('isPublished', false)->call('save')->assertSet('isHome', false);
    expect(Page::homeId())->toBeNull();

    $page->update(['is_published' => true]);
    Page::setHome($page->id);
    Livewire::actingAs($user)->test(PageForm::class, ['page' => $page])->call('delete');
    expect(Page::homeId())->toBeNull();
});
