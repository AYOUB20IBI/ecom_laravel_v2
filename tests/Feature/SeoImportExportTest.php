<?php

use App\Jobs\ExportProducts;
use App\Jobs\ImportBlogPosts;
use App\Jobs\ImportPages;
use App\Livewire\Admin\Blog\Index as BlogIndex;
use App\Livewire\Admin\Collections\Index as CollectionsIndex;
use App\Livewire\Admin\Pages\Index as PagesIndex;
use App\Livewire\Admin\Products\Index as ProductsIndex;
use App\Livewire\Admin\Settings\Google;
use App\Models\BackgroundTask;
use App\Models\BlogPost;
use App\Models\Collection;
use App\Models\Page;
use App\Models\Product;
use App\Models\Setting;
use App\Support\Spreadsheet\SheetReader;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

function seoSheet(array $columns, array $rows): UploadedFile
{
    $out = fopen('php://temp', 'r+');
    fputcsv($out, $columns, escape: '');
    foreach ($rows as $row) {
        fputcsv($out, $row, escape: '');
    }
    rewind($out);

    return UploadedFile::fake()->createWithContent('import.csv', stream_get_contents($out));
}

/** Rows of the file written by an export task, keyed by header. */
function seoExportedRows($task): array
{
    $rows = iterator_to_array(SheetReader::rows(Storage::disk('local')->path($task->fresh()->file_path), 100), false);

    return $rows;
}

beforeEach(fn () => Storage::fake('local'));

test('products: SEO columns are exported and imported (empty keeps, « - » removes)', function () {
    $user = staff(['products']);
    $product = Product::factory()->withVariant()->create(['slug' => 'caftan', 'seo_title' => 'Caftan brodé main', 'seo_description' => 'Caftan en soie brodé à Fès.']);

    $rows = seoExportedRows(ExportProducts::start($user->id));
    expect($rows[0]['seo_title'])->toBe('Caftan brodé main')->and($rows[0]['seo_description'])->toBe('Caftan en soie brodé à Fès.');

    Livewire::actingAs($user)->test(ProductsIndex::class)
        ->set('importFile', seoSheet(['handle', 'title', 'price', 'seo_title', 'seo_description'], [
            ['caftan', 'Caftan', '900.00', str_repeat('T', 80), '-'],
            ['tajine', 'Tajine', '120.00', 'Tajine en terre cuite', 'Tajine fait main à Safi.'],
        ]))->call('import')->assertHasNoErrors();

    expect($product->fresh()->seo_title)->toBe(str_repeat('T', 70))
        ->and($product->fresh()->seo_description)->toBeNull()
        ->and(Product::where('slug', 'tajine')->first())->seo_title->toBe('Tajine en terre cuite')->seo_description->toBe('Tajine fait main à Safi.');

    Livewire::actingAs($user)->test(ProductsIndex::class)
        ->set('importFile', seoSheet(['handle', 'title', 'price', 'seo_title', 'seo_description'], [['tajine', 'Tajine', '120.00', '', '']]))->call('import');
    expect(Product::where('slug', 'tajine')->first()->seo_title)->toBe('Tajine en terre cuite');
});

test('collections: SEO columns round-trip', function () {
    $user = staff(['products']);
    Livewire::actingAs($user)->test(CollectionsIndex::class)
        ->set('importFile', seoSheet(['handle', 'title', 'seo_title', 'seo_description'], [['ete', 'Été', 'Collection été', 'Légère et colorée.']]))
        ->call('import')->assertHasNoErrors();

    expect(Collection::where('slug', 'ete')->first())->seo_title->toBe('Collection été')->seo_description->toBe('Légère et colorée.');
});

test('pages: CSV / Excel import and export with SEO, builder pages keep their design', function () {
    $user = staff(['content']);
    Page::factory()->create(['slug' => 'a-propos', 'title' => 'À propos', 'seo_title' => 'Qui sommes-nous']);
    $builder = Page::factory()->create(['slug' => 'accueil-pro', 'editor' => 'builder', 'body' => '<section>design</section>']);

    Livewire::actingAs(staff(['products']))->test(PagesIndex::class)->assertForbidden();
    Livewire::actingAs($user)->test(PagesIndex::class)->assertSee('Fichier CSV ou Excel')->assertSee('Page du constructeur (JSON)')
        ->call('export', 'csv');
    $task = BackgroundTask::where('type', 'pages.export')->sole();
    $rows = collect(seoExportedRows($task))->keyBy('handle');
    expect($rows['a-propos']['seo_title'])->toBe('Qui sommes-nous')->and($rows['accueil-pro']['body'])->toBe('');
    $this->actingAs($user)->get(route('admin.tasks.download', $task))->assertOk()->assertDownload('pages-'.now()->format('Y-m-d').'.csv');

    Livewire::actingAs($user)->test(PagesIndex::class)
        ->set('sheetFile', seoSheet(ImportPages::COLUMNS, [
            ['a-propos', '', '', '', '', 'Notre histoire depuis 1998.'],
            ['accueil-pro', 'Accueil Pro', '<p>écrasé ?</p>', 'false', 'Pro', ''],
            ['cgv', 'Conditions générales', '<p>Texte <script>alert(1)</script></p>', 'true', 'CGV', 'Conditions de vente.'],
        ]))->call('importSheet')->assertHasNoErrors();

    expect(Page::where('slug', 'a-propos')->first())->title->toBe('À propos')->seo_title->toBe('Qui sommes-nous')->seo_description->toBe('Notre histoire depuis 1998.')
        ->and($builder->fresh())->body->toBe('<section>design</section>')->title->toBe('Accueil Pro')->is_published->toBeFalse()->seo_title->toBe('Pro')
        ->and(Page::where('slug', 'cgv')->first())->is_published->toBeTrue()->seo_title->toBe('CGV')->body->not->toContain('<script>');

    $this->actingAs($user)->get(route('admin.pages.import-template'))->assertOk();
});

test('blog posts: CSV / Excel import and export with SEO', function () {
    $user = staff(['content']);
    BlogPost::create(['title' => 'Ancien', 'slug' => 'ancien', 'body' => '<p>x</p>', 'status' => 'published', 'published_at' => '2026-01-05 10:00:00', 'tags' => ['news'], 'seo_title' => 'Ancien SEO', 'author_id' => $user->id]);

    Livewire::actingAs($user)->test(BlogIndex::class)->call('export', 'csv');
    $rows = seoExportedRows(BackgroundTask::where('type', 'blog.export')->sole());
    expect($rows[0])->toMatchArray(['handle' => 'ancien', 'status' => 'published', 'published_at' => '2026-01-05 10:00', 'tags' => 'news', 'seo_title' => 'Ancien SEO']);

    Livewire::actingAs($user)->test(BlogIndex::class)
        ->set('importFile', seoSheet(ImportBlogPosts::COLUMNS, [
            ['choisir-son-caftan', 'Bien choisir son caftan', 'Nos conseils.', '<p>Le caftan</p>', 'published', '2026-12-01 09:30', 'conseils, caftan', 'Comment choisir son caftan', 'Coupe, tissu, broderies.'],
            ['ancien', '', '', '', 'draft', '', '', '-', 'Nouvelle description'],
            ['sans-titre', '', '', '', '', '', '', '', ''],
        ]))->call('import')->assertHasNoErrors();

    $post = BlogPost::where('slug', 'choisir-son-caftan')->first();
    expect($post)->status->toBe('published')->tags->toBe(['conseils', 'caftan'])->seo_title->toBe('Comment choisir son caftan')->author_id->toBe($user->id)
        ->and($post->published_at->format('Y-m-d H:i'))->toBe('2026-12-01 09:30')
        ->and(BlogPost::where('slug', 'ancien')->first())->title->toBe('Ancien')->status->toBe('draft')->seo_title->toBeNull()->seo_description->toBe('Nouvelle description')
        ->and(BlogPost::where('slug', 'sans-titre')->exists())->toBeFalse()
        ->and(BackgroundTask::where('type', 'blog.import')->sole()->result)->toMatchArray(['created' => 1, 'updated' => 1, 'errors' => 1]);
});

test('llms.txt presents the store to AI assistants, and AI training can be blocked in robots.txt', function () {
    Setting::put('store', [...Setting::group('store'), 'name' => 'Dar Artisan', 'email' => 'contact@dar.ma']);
    Product::factory()->withVariant(45000)->create(['title' => 'Caftan brodé', 'slug' => 'caftan-brode', 'seo_description' => 'Soie et fil d\'or.']);
    Product::factory()->draft()->withVariant()->create(['title' => 'Secret']);
    Collection::create(['title' => 'Mariage', 'slug' => 'mariage', 'is_published' => true]);
    Page::factory()->create(['title' => 'Livraison', 'slug' => 'livraison']);

    Livewire::actingAs(owner())->test(Google::class)
        ->assertSee(route('seo.llms'))
        ->set('llmsSummary', 'Artisanat marocain fait main.')
        ->set('blockAiTraining', true)
        ->call('save');

    $text = $this->get('/llms.txt')->assertOk()->assertHeader('Content-Type', 'text/markdown; charset=UTF-8')->getContent();
    expect($text)->toStartWith("# Dar Artisan\n\n> Artisanat marocain fait main.")
        ->toContain('- E-mail : contact@dar.ma')
        ->toContain('- [Mariage]('.route('collections.show', 'mariage').')')
        ->toContain('- [Caftan brodé]('.route('products.show', 'caftan-brode').') : 450,00')
        ->toContain('Soie et fil d\'or.')
        ->toContain('- [Livraison]('.route('pages.show', 'livraison').')')
        ->not->toContain('Secret');

    $robots = $this->get('/robots.txt')->getContent();
    expect($robots)->toContain("User-agent: GPTBot\nDisallow: /")->toContain("User-agent: ClaudeBot\nDisallow: /")
        ->toContain("User-agent: *\nDisallow: /admin");

    Livewire::actingAs(owner())->test(Google::class)->set('llmsEnabled', false)->call('save');
    $this->get('/llms.txt')->assertNotFound();
});

test('copy buttons go through the $copy helper that also works without HTTPS', function () {
    $views = collect(['livewire/admin/files/index', 'livewire/admin/gift-cards/form', 'livewire/admin/orders/show', 'livewire/admin/settings/payments/edit',
        'livewire/admin/theme/index', 'livewire/settings/security', 'livewire/admin/settings/google'])
        ->map(fn ($v) => file_get_contents(resource_path("views/{$v}.blade.php")));

    expect($views->filter(fn ($html) => str_contains($html, 'navigator.clipboard')))->toBeEmpty()
        ->and($views->every(fn ($html) => str_contains($html, '$copy(')))->toBeTrue()
        ->and(file_get_contents(resource_path('js/app.js')))->toContain("magic('copy'")->toContain("execCommand('copy')");
});
