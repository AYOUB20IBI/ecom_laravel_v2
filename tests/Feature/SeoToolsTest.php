<?php

use App\Livewire\Admin\Blog\Form as BlogForm;
use App\Livewire\Admin\Collections\Form as CollectionForm;
use App\Livewire\Admin\Pages\Form as PageForm;
use App\Livewire\Admin\Products\Form as ProductForm;
use App\Livewire\Admin\Seo\Audit;
use App\Models\BlogPost;
use App\Models\Collection;
use App\Models\Media;
use App\Models\Page;
use App\Models\Product;
use App\Models\ProductImage;
use App\Support\MediaLibrary;
use App\Support\Seo\SeoImage;
use App\Support\Seo\SeoScore;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

beforeEach(fn () => Storage::fake('public'));

function libraryImage(string $name = 'atelier.webp'): Media
{
    Storage::disk('public')->put('files/'.$name, 'x');

    return Media::create(['path' => 'files/'.$name, 'original_name' => $name, 'mime' => 'image/webp', 'size' => 1, 'alt' => 'Atelier de Fès']);
}

test('the SEO score follows its rules (same as the live score of the forms)', function () {
    $content = '<p>'.str_repeat('Caftan brodé main en soie naturelle, cousu dans notre atelier de Fès. ', 12).'</p>';
    $perfect = SeoScore::analyze([
        'title' => 'Caftan brodé main en soie naturelle - Dar Artisan',
        'seo_description' => 'Caftan en soie naturelle brodé à la main à Fès : coupe ample, finitions sfifa, livraison partout au Maroc en 48 h.',
        'content' => $content, 'slug' => 'caftan-brode-soie', 'has_image' => true,
    ]);
    expect($perfect['score'])->toBe(100)->and(collect($perfect['checks'])->pluck('status')->unique()->all())->toBe(['good']);

    $poor = SeoScore::analyze(['title' => 'Robe', 'content' => '<p>Belle robe</p>', 'slug' => 'Robe_Été!', 'has_image' => false]);
    $byKey = collect($poor['checks'])->keyBy('key');
    expect($poor['score'])->toBe(10 + 5 + 0 + 15 + 0 + 5)
        ->and($byKey['title']['message'])->toContain('Titre court (4 caractères)')
        ->and($byKey['description']['points'])->toBe(5)
        ->and($byKey['image']['status'])->toBe('critical')
        ->and($byKey['slug']['message'])->toContain('caractères à éviter')
        ->and(SeoScore::tone(85))->toBe('success')->and(SeoScore::tone(60))->toBe('attention')->and(SeoScore::tone(20))->toBe('critical');
});

test('a product SEO image is automatic, uploaded or picked in Fichiers, and replaces the old upload', function () {
    $user = staff(['products']);
    $product = Product::factory()->withVariant()->create(['slug' => 'caftan']);
    ProductImage::create(['product_id' => $product->id, 'path' => 'products/photo.webp', 'alt' => 'Caftan vert', 'position' => 0]);

    // Automatic: the first product picture.
    expect(SeoImage::for($product))->toMatchArray(['url' => Storage::disk('public')->url('products/photo.webp'), 'alt' => 'Caftan vert', 'auto' => true]);
    Livewire::actingAs($user)->test(ProductForm::class, ['product' => $product])
        ->assertSee('Automatique')->assertSee('Score SEO')->assertSee('Image de partage');

    // Uploaded.
    Livewire::actingAs($user)->test(ProductForm::class, ['product' => $product])
        ->set('seoImageUpload', UploadedFile::fake()->image('partage.jpg', 1200, 630))
        ->set('seoImageAlt', 'Caftan vert brodé')
        ->call('save')->assertHasNoErrors();
    $uploaded = $product->fresh()->seo_image_path;
    expect($uploaded)->toStartWith('seo/')->toEndWith('.webp')->and($product->fresh()->seo_image_alt)->toBe('Caftan vert brodé');
    Storage::disk('public')->assertExists($uploaded);

    // Picked in Fichiers: the old upload is deleted, the library file is kept.
    $media = libraryImage();
    Livewire::actingAs($user)->test(ProductForm::class, ['product' => $product])
        ->set('seoMediaOpen', true)->assertSee('atelier.webp')
        ->call('pickSeoImage', $media->id)->assertSet('seoImagePath', 'files/atelier.webp')
        ->call('save')->assertHasNoErrors();
    expect($product->fresh()->seo_image_path)->toBe('files/atelier.webp');
    Storage::disk('public')->assertMissing($uploaded);

    // The file is now used: it cannot be deleted from Fichiers.
    expect(MediaLibrary::usage(['files/atelier.webp'])['files/atelier.webp'][0])->toMatchArray(['type' => 'Produit (partage)']);

    // Back to automatic: the library file stays.
    Livewire::actingAs($user)->test(ProductForm::class, ['product' => $product])->call('useAutomaticSeoImage')->call('save');
    expect($product->fresh()->seo_image_path)->toBeNull();
    Storage::disk('public')->assertExists('files/atelier.webp');

    // Locked: the path cannot be set from the browser, and SVG / other files cannot be picked.
    Livewire::actingAs($user)->test(ProductForm::class, ['product' => $product])->set('seoImagePath', '../../.env');
})->throws(CannotUpdateLockedPropertyException::class);

test('collections, pages and blog posts have the same SEO image choice', function () {
    $media = libraryImage('vitrine.webp');

    $page = Page::factory()->create(['body' => '<p>Bienvenue</p><img src="/storage/files/boutique.jpg" alt="Notre boutique">']);
    expect(SeoImage::for($page))->toMatchArray(['url' => '/storage/files/boutique.jpg', 'alt' => 'Notre boutique', 'auto' => true]);
    Livewire::actingAs(staff(['content']))->test(PageForm::class, ['page' => $page])
        ->call('pickSeoImage', $media->id)->set('seoImageAlt', 'Vitrine')->call('save')->assertHasNoErrors();
    expect($page->fresh())->seo_image_path->toBe('files/vitrine.webp')->seo_image_alt->toBe('Vitrine');
    $this->get(route('pages.show', $page->slug))
        ->assertSee('<meta property="og:image" content="'.url(Storage::disk('public')->url('files/vitrine.webp')).'">', false)
        ->assertSee('<meta property="og:image:alt" content="Vitrine">', false)
        ->assertSee('<meta name="twitter:card" content="summary_large_image">', false);

    $user = staff(['content']);
    Livewire::actingAs($user)->test(BlogForm::class)
        ->set('title', 'Nouveautés')->set('body', '<p>Texte</p>')
        ->set('seoImageUpload', UploadedFile::fake()->image('article.png', 800, 420))
        ->call('save')->assertHasNoErrors();
    expect(BlogPost::sole()->seo_image_path)->toStartWith('seo/');

    Livewire::actingAs(staff(['products']))->test(CollectionForm::class)
        ->set('title', 'Mariage')->call('pickSeoImage', $media->id)->call('save')->assertHasNoErrors();
    expect(Collection::sole()->seo_image_path)->toBe('files/vitrine.webp');

    // Only images of Fichiers can be picked.
    $pdf = Media::create(['path' => 'files/cgv.pdf', 'original_name' => 'cgv.pdf', 'mime' => 'application/pdf', 'size' => 1]);
    Livewire::actingAs($user)->test(BlogForm::class)->call('pickSeoImage', $pdf->id)->assertNotFound()->assertSet('seoImagePath', null);
});

test('the product page shares the SEO image, the home page describes the store', function () {
    $product = Product::factory()->withVariant()->create(['slug' => 'tajine', 'seo_image_path' => 'seo/tajine.webp', 'seo_image_alt' => 'Tajine de Safi']);

    $this->get(route('products.show', 'tajine'))
        ->assertSee('<meta property="og:image" content="'.url(Storage::disk('public')->url('seo/tajine.webp')).'">', false)
        ->assertSee('<meta property="og:image:alt" content="Tajine de Safi">', false)
        ->assertSee('<meta property="og:locale" content="fr_FR">', false);

    $home = $this->get(route('home'))->assertOk()->getContent();
    expect($home)->toContain('"@type":"WebSite"')->toContain('"@type":"SearchAction"')->toContain('"@type":"Organization"');
});

test('the SEO audit scores every page of the store, lowest first, with duplicates and technical checks', function () {
    Livewire::actingAs(staff(['orders']))->test(Audit::class)->assertForbidden();

    Product::factory()->withVariant()->create(['title' => 'Robe', 'slug' => 'robe-1']);
    Product::factory()->withVariant()->create(['title' => 'Robe', 'slug' => 'robe-2']);
    Product::factory()->withVariant()->create([
        'title' => 'Caftan brodé main en soie naturelle - Dar Artisan', 'slug' => 'caftan',
        'description' => '<p>'.str_repeat('Caftan brodé main en soie naturelle, cousu dans notre atelier de Fès. ', 12).'</p>',
        'seo_description' => 'Caftan en soie naturelle brodé à la main à Fès : coupe ample, finitions sfifa, livraison partout au Maroc en 48 h.',
        'seo_image_path' => 'seo/caftan.webp',
    ]);

    $component = Livewire::actingAs(staff(['content']))->test(Audit::class)
        ->assertSee('Contrôles techniques')->assertSee('Google Search Console')->assertSee('Mode débogage')
        ->assertSee('Même titre SEO que 1 autre(s) page(s)')
        ->assertSeeInOrder(['Robe', 'Caftan brodé main'])
        ->assertSee('100/100');

    $component->set('onlyToImprove', true)->assertDontSee('Caftan brodé main')->assertSee('Robe');
    $component->set('tab', 'pages')->assertSee('Rien à analyser')->set('tab', 'inconnu')->assertSet('tab', 'products');

    $this->actingAs(staff(['content']))->get(route('admin.seo-audit'))->assertOk()->assertSee('Audit SEO');
});

test('the SEO Score ring shows the score, its label and the tests', function () {
    $html = Blade::render('<x-admin.seo-ring :score="82" :passed="8" :to-improve="2" />');
    expect($html)->toContain('SEO Score')->toContain('Bon référencement')->toContain('8 tests réussis · 2 à améliorer')
        ->toContain('Score SEO 82 sur 100')->toContain('#1f9d55');

    expect(Blade::render('<x-admin.seo-ring :score="40" :passed="1" :to-improve="5" />'))
        ->toContain('Référencement faible')->toContain('1 test réussi · 5 à améliorer');

    Livewire::actingAs(staff(['products']))->test(ProductForm::class)->assertSee('SEO Score')->assertSee('x-text="labels[tone]"', false);
    Livewire::actingAs(staff(['content']))->test(Audit::class)->assertSee('Score SEO de la boutique')->assertSee('Pas encore analysé');
});
