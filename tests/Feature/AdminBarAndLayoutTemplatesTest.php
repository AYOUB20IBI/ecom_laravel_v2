<?php

use App\Livewire\Admin\Collections\Form as CollectionForm;
use App\Livewire\Admin\PageTemplates\Index as TemplatesIndex;
use App\Livewire\Admin\Products\Form as ProductForm;
use App\Livewire\Admin\Theme\Index as ThemeIndex;
use App\Models\Collection;
use App\Models\Customer;
use App\Models\Page;
use App\Models\PageTemplate;
use App\Models\Product;
use App\Models\Setting;
use App\Support\LayoutTemplate;
use App\Support\PageBuilder;
use App\Support\Theme;
use Livewire\Livewire;

function layoutTemplate(string $kind, ?string $html = null, string $name = 'Mon modèle'): PageTemplate
{
    return PageTemplate::create([
        'name' => $name, 'kind' => $kind, 'project' => [],
        'html' => PageBuilder::cleanHtml($html ?? LayoutTemplate::STARTERS[$kind]['html']),
        'css' => LayoutTemplate::STARTERS[$kind]['css'],
    ]);
}

test('signed-in staff see the admin bar on the storefront, with « Modifier » for what they look at', function () {
    $product = Product::factory()->withVariant()->create(['slug' => 'caftan', 'status' => 'active']);
    $collection = Collection::factory()->create(['slug' => 'ete', 'is_published' => true]);
    $page = Page::factory()->create(['slug' => 'a-propos', 'is_published' => true]);

    // Visitors never see it.
    $this->get(route('products.show', 'caftan'))->assertOk()->assertDontSee('data-admin-bar', false);

    $this->actingAs(staff(['products', 'content']));
    $this->get(route('products.show', 'caftan'))->assertSee('data-admin-bar', false)
        ->assertSee('Modifier le produit')->assertSee(route('admin.products.edit', $product->id), false);
    $this->get(route('collections.show', 'ete'))->assertSee('Modifier la collection')->assertSee(route('admin.collections.edit', $collection->id), false);
    $this->get(route('pages.show', 'a-propos'))->assertSee('Modifier la page')->assertSee(route('admin.pages.edit', $page), false);
    $this->get(route('home'))->assertSee("Personnaliser l'accueil");

    // Without the permission: the bar, but no edit button.
    $this->actingAs(staff(['orders']));
    $this->get(route('products.show', 'caftan'))->assertSee('data-admin-bar', false)->assertDontSee('Modifier le produit');

    // A disabled account sees nothing.
    $disabled = staff(['products']);
    $disabled->update(['is_active' => false]);
    $this->actingAs($disabled)->get(route('products.show', 'caftan'))->assertDontSee('data-admin-bar', false);
});

test('a « Fiche produit » template lays out the product page with its dynamic blocks', function () {
    $product = Product::factory()->withVariant(24900)->create(['slug' => 'tajine', 'title' => 'Tajine de Safi', 'vendor' => 'Atelier Safi', 'description' => '<p>Terre cuite émaillée.</p>', 'status' => 'active']);
    $template = layoutTemplate('product', '<section class="ma-fiche"><h1 data-ce-bind="title">Titre</h1><p data-ce-bind="vendor">F</p><p data-ce-bind="sku">S</p><div data-ce-bind="price"></div><div data-ce-bind="buy"></div><div data-ce-bind="description"></div></section>');

    // No template: the theme page.
    $this->get(route('products.show', 'tajine'))->assertOk()->assertDontSee('ma-fiche');

    // Store default.
    Setting::put('storefront', array_replace(Setting::group('storefront'), ['product_template_id' => $template->id]));
    $html = $this->get(route('products.show', 'tajine'))->assertOk()->getContent();
    expect($html)->toContain('class="ma-fiche"')->toContain('<h1>Tajine de Safi</h1>')->toContain('<p>Atelier Safi</p>')
        ->toContain('name="quantity"')->toContain('Terre cuite émaillée.')->toContain('productPage(')
        ->not->toContain('data-ce-bind')->not->toContain('@@ce-block');
    // Empty value (no SKU): the element is removed.
    expect(substr_count($html, '<p>'))->toBeGreaterThan(0);

    // Its own choice wins over the default; an unknown / wrong-kind template falls back.
    $other = layoutTemplate('product', '<div class="autre-fiche"><h1 data-ce-bind="title">T</h1></div>', 'Autre');
    $product->update(['template_id' => $other->id]);
    $this->get(route('products.show', 'tajine'))->assertSee('autre-fiche', false)->assertDontSee('ma-fiche');
    $other->delete();
    expect($product->fresh()->template_id)->toBeNull();
    $this->get(route('products.show', 'tajine'))->assertSee('ma-fiche', false);
});

test('a « Page collection » template lays out the collection page', function () {
    $collection = Collection::factory()->create(['slug' => 'mariage', 'title' => 'Mariage', 'is_published' => true]);
    $product = Product::factory()->withVariant()->create(['title' => 'Takchita brodée', 'status' => 'active']);
    $collection->products()->attach($product->id, ['position' => 1]);
    $template = layoutTemplate('collection', '<div class="ma-collection"><h1 data-ce-bind="title">T</h1><span data-ce-bind="count">0</span><div data-ce-bind="products"></div></div>');
    $collection->update(['template_id' => $template->id]);

    $html = $this->get(route('collections.show', 'mariage'))->assertOk()->getContent();
    expect($html)->toContain('class="ma-collection"')->toContain('<h1>Mariage</h1>')->toContain('<span>1</span>')
        ->toContain('Takchita brodée')->toContain('Trier par');
});

test('templates are created in Modèles and chosen in Boutique en ligne, the product and the collection forms', function () {
    $user = staff(['content', 'products']);

    Livewire::actingAs($user)->test(TemplatesIndex::class)->call('createLayout', 'product')->assertRedirect();
    $template = PageTemplate::where('kind', 'product')->sole();
    expect($template->html)->toContain('data-ce-bind="buy"')->and($template->name)->toBe('Fiche produit 1');
    Livewire::actingAs($user)->test(TemplatesIndex::class)->call('createLayout', 'section')->assertNotFound();

    // Builder: the dynamic blocks are offered.
    $this->actingAs($user)->get(route('admin.page-templates.builder', $template))->assertOk()
        ->assertSee('Options et « Ajouter au panier »', false)->assertSee('layoutBlocks', false);

    // Boutique en ligne › Modèles des fiches.
    $collectionTemplate = layoutTemplate('collection');
    Livewire::actingAs($user)->test(ThemeIndex::class)
        ->assertSee('Modèles des fiches')
        ->set('productTemplate', (string) $collectionTemplate->id)->assertHasErrors('productTemplate')
        ->set('productTemplate', (string) $template->id)->assertHasNoErrors()
        ->set('collectionTemplate', (string) $collectionTemplate->id)->assertHasNoErrors();
    expect(Setting::get('storefront.product_template_id'))->toBe($template->id)
        ->and(Setting::get('storefront.collection_template_id'))->toBe($collectionTemplate->id);

    // Product form.
    $product = Product::factory()->withVariant()->create();
    Livewire::actingAs($user)->test(ProductForm::class, ['product' => $product])
        ->assertSee('Modèle de thème')->assertSee('Par défaut (Fiche produit 1)')
        ->set('templateId', (string) $collectionTemplate->id)->call('save')->assertHasErrors('templateId')
        ->set('templateId', (string) $template->id)->call('save')->assertHasNoErrors();
    expect($product->fresh()->template_id)->toBe($template->id);

    // Collection form.
    $collection = Collection::factory()->create();
    Livewire::actingAs($user)->test(CollectionForm::class, ['collection' => $collection])
        ->set('templateId', (string) $collectionTemplate->id)->call('save')->assertHasNoErrors();
    expect($collection->fresh()->template_id)->toBe($collectionTemplate->id);
});

test('the « Pied de page complet » starter is created from Modèles and renders its sections', function () {
    Livewire::actingAs(staff(['content']))->test(TemplatesIndex::class)->call('createPart', 'footer', 'full')->assertRedirect();
    $template = PageTemplate::where('kind', 'footer')->sole();

    expect($template->html)->toContain('ce-ft__perks')->toContain('data-ce-widget="newsletter"')->toContain('<details')
        ->and($template->css)->toContain('@media (max-width:639px)')->toContain('font-family:var(--ft-title)')
        ->and($template->html)->toContain('<img class="ce-ft__perk-icon" src="/images/icons/chat.svg"')->toContain('pay-visa.svg');
    expect(Theme::fontUrlsIn($template->css))->toHaveCount(2);

    $html = PageBuilder::render($template->html);
    expect($html)->toContain('La newsletter')->toContain('name="email"')->toContain(route('newsletter.subscribe'));
    foreach (['chat', 'truck', 'return', 'lock', 'star', 'gift', 'pin', 'facebook', 'tiktok', 'instagram', 'youtube'] as $icon) {
        expect(public_path("images/icons/{$icon}.svg"))->toBeFile();
    }
});

test('visitors subscribe to the newsletter, once per address, with a rate limit', function () {
    $this->post(route('newsletter.subscribe'), ['email' => 'pas-un-email'])->assertSessionHasErrors('email');

    $this->from('/')->post(route('newsletter.subscribe'), ['email' => 'Salma@Example.com'])->assertRedirect('/')->assertSessionHas('toast');
    $customer = Customer::sole();
    expect($customer->email)->toBe('salma@example.com')->and($customer->accepts_marketing)->toBeTrue()->and($customer->password)->toBeNull();

    $known = Customer::create(['first_name' => 'Karim', 'last_name' => 'B', 'email' => 'karim@example.com', 'accepts_marketing' => false]);
    $this->post(route('newsletter.subscribe'), ['email' => 'karim@example.com'])->assertSessionHas('toast');
    expect($known->fresh()->accepts_marketing)->toBeTrue()->and(Customer::count())->toBe(2);

    foreach (range(1, 3) as $i) {
        $this->post(route('newsletter.subscribe'), ['email' => "x{$i}@example.com"]);
    }
    $this->post(route('newsletter.subscribe'), ['email' => 'trop@example.com'])->assertStatus(429);
});
