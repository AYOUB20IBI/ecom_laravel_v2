<?php

use App\Actions\Feeds\ApplyFeed;
use App\Jobs\ImportProducts;
use App\Jobs\RunScheduledImport;
use App\Livewire\Admin\Products\Index as ProductsIndex;
use App\Livewire\Admin\ScheduledImports\Form;
use App\Livewire\Admin\ScheduledImports\Index;
use App\Models\ActivityLog;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ScheduledImport;
use App\Models\Setting;
use App\Notifications\AdminAlert;
use App\Notifications\TemplatedMail;
use App\Support\Feeds\FeedException;
use App\Support\Feeds\FeedFetcher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

/** Product with one variant of this SKU (price in cents). */
function feedProduct(string $sku, int $price = 10000, int $stock = 10, array $attributes = []): ProductVariant
{
    $variant = Product::factory()->withVariant($price, $stock)->create($attributes)->variants()->first();
    $variant->update(['sku' => $sku]);

    return $variant->fresh();
}

/** A file on disk with these lines; returned path. */
function feedFile(string $content): string
{
    $path = storage_path('app/private/feeds-test-'.uniqid().'.csv');
    @mkdir(dirname($path), 0777, true);
    file_put_contents($path, $content);

    return $path;
}

function feed(array $attributes = []): ScheduledImport
{
    return ScheduledImport::create([
        'name' => 'Stock fournisseur', 'source' => 'sftp', 'host' => 'sftp.fournisseur.ma', 'username' => 'shop', 'password' => 'secret',
        'remote_path' => '/export/stock.csv', 'match_by' => 'sku', 'columns' => [], 'update_fields' => ['stock', 'price', 'position'],
        'frequency' => 'daily', 'daily_at' => '06:00', ...$attributes,
    ]);
}

/** The fetcher returns a copy of this file instead of connecting to a server. */
function fakeFetcher(?string $content, ?string $error = null): void
{
    app()->instance(FeedFetcher::class, new class($content, $error) extends FeedFetcher
    {
        public function __construct(private ?string $content, private ?string $error) {}

        public function fetch(ScheduledImport $feed): string
        {
            if ($this->error) {
                throw new FeedException($this->error);
            }

            return feedFile($this->content);
        }
    });
}

test('products are ranked by position in the admin list and the store', function () {
    $last = Product::factory()->withVariant()->create(['title' => 'Sans position', 'status' => 'active', 'published_at' => now()]);
    $second = Product::factory()->withVariant()->create(['title' => 'Deuxième', 'status' => 'active', 'published_at' => now(), 'position' => 2]);
    $first = Product::factory()->withVariant()->create(['title' => 'Premier', 'status' => 'active', 'published_at' => now(), 'position' => 1]);

    expect(Product::query()->byPosition()->pluck('id')->all())->toBe([$first->id, $second->id, $last->id]);
    Livewire::actingAs(staff(['products']))->test(ProductsIndex::class)->assertSeeInOrder(['Premier', 'Deuxième', 'Sans position']);
    $this->get('/collections/all')->assertOk()->assertSeeInOrder(['Premier', 'Deuxième', 'Sans position']);

    // Typed in the list.
    Livewire::actingAs(staff(['products']))->test(ProductsIndex::class)
        ->call('setPosition', $last->id, '3')
        ->call('setPosition', $first->id, 'abc');
    expect($last->fresh()->position)->toBe(3)
        ->and($first->fresh()->position)->toBe(1)
        ->and(ActivityLog::where('action', 'product.position_changed')->count())->toBe(1);

    // CSV import: empty keeps, 0 removes.
    expect(ImportProducts::position('', 4))->toBe(4)->and(ImportProducts::position('0', 4))->toBeNull()->and(ImportProducts::position('7', null))->toBe(7);
});

test('a supplier file updates stock, prices and positions, and skips what it cannot apply', function () {
    $a = feedProduct('CAF-M', 64000, 5);
    $b = feedProduct('BAB-40', 22000, 3);
    $c = feedProduct('SAC-1', 50000, 2);
    $path = feedFile("SKU;Stock;Price;Position\nCAF-M;12;1 299,90;1\nBAB-40;3;220.00;\nSAC-1;abc;450;\nINCONNU;4;10;\n;5;5;\n");

    $result = app(ApplyFeed::class)->handle(feed(), $path);

    expect($result)->toMatchArray(['rows' => 5, 'updated' => 1, 'unchanged' => 1, 'not_found' => 1, 'invalid' => 2])
        ->and($a->fresh()->stock)->toBe(12)
        ->and($a->fresh()->price)->toBe(129990)
        ->and($a->product->fresh()->position)->toBe(1)
        ->and($b->fresh()->only(['stock', 'price']))->toBe(['stock' => 3, 'price' => 22000])
        ->and($c->fresh()->stock)->toBe(2) // invalid row: nothing applied
        ->and(InventoryMovement::where('reason', 'sync')->sum('change'))->toEqual(7)
        ->and($result['details']['not_found'])->toBe(['INCONNU'])
        ->and($result['details']['prices'][0])->toBe(['sku' => 'CAF-M', 'from' => 64000, 'to' => 129990]);

    // Missing key column: clear error.
    expect(fn () => app(ApplyFeed::class)->handle(feed(), feedFile("ref;stock\nX;1\n")))->toThrow(FeedException::class, 'Colonne « sku » introuvable');

    // Custom columns, only the checked fields.
    $result = app(ApplyFeed::class)->handle(feed(['columns' => ['key' => 'Référence', 'stock' => 'Qté'], 'update_fields' => ['stock']]),
        feedFile("référence,qté,price\nBAB-40,9,1\n"));
    expect($result['updated'])->toBe(1)->and($b->fresh()->stock)->toBe(9)->and($b->fresh()->price)->toBe(22000);

    expect(ApplyFeed::cents('1,299.90'))->toBe(129990)->and(ApplyFeed::cents('129.9 MAD'))->toBe(12990)
        ->and(ApplyFeed::cents('12.345'))->toBe(1235)->and(ApplyFeed::cents('-5'))->toBeNull();
});

test('a run downloads the file, keeps its history, and alerts the team when it fails', function () {
    Notification::fake();
    $variant = feedProduct('CAF-M', 64000, 5);
    $feed = feed();
    fakeFetcher("sku,stock\nCAF-M,8\n");

    RunScheduledImport::dispatchSync($feed->id, 'manual', owner()->id);

    $run = $feed->runs()->sole();
    expect($run->status)->toBe('success')->and($run->updated)->toBe(1)
        ->and($variant->fresh()->stock)->toBe(8)
        ->and($feed->fresh()->last_status)->toBe('success')
        ->and(ActivityLog::where('action', 'scheduled_import.ran')->exists())->toBeTrue();

    Setting::put('notifications', [...Setting::group('notifications'), 'recipients' => ['staff_feed_failed' => ['stock@exemple.ma']]]);
    $staff = staff(['products']);
    fakeFetcher(null, 'Identifiant ou mot de passe refusé par le serveur.');
    RunScheduledImport::dispatchSync($feed->id);

    expect($feed->runs()->first()->only(['status', 'message']))->toBe(['status' => 'failed', 'message' => 'Identifiant ou mot de passe refusé par le serveur.'])
        ->and($feed->fresh()->last_status)->toBe('failed');
    Notification::assertSentTo($staff, AdminAlert::class, fn ($n) => $n->data['title'] === 'Échec : Stock fournisseur');
    Notification::assertSentOnDemand(TemplatedMail::class, fn ($n, $c, $notifiable) => $n->key === 'staff_feed_failed' && $notifiable->routes['mail'] === 'stock@exemple.ma');

    $this->actingAs($staff)->get(route('admin.scheduled-imports.edit', $feed))->assertOk()
        ->assertSee('Identifiant ou mot de passe refusé')->assertSee('1 ligne(s) · 1 mise(s) à jour')->assertDontSee('secret');
    $this->get(route('admin.scheduled-imports.index'))->assertOk()->assertSee('Échouée');
});

test('the scheduler queues the tasks that are due and computes the next run', function () {
    Queue::fake();
    $due = feed(['next_run_at' => now()->subMinute()]);
    $later = feed(['next_run_at' => now()->addHour()]);
    $paused = feed(['next_run_at' => now()->subMinute(), 'is_active' => false]);

    $this->artisan('imports:run-due')->assertSuccessful();

    Queue::assertPushed(RunScheduledImport::class, 1);
    Queue::assertPushed(RunScheduledImport::class, fn ($job) => $job->scheduledImportId === $due->id);
    expect($due->fresh()->next_run_at->isFuture())->toBeTrue();

    $this->travelTo(now()->setTime(7, 0));
    expect($due->nextRunAfter(now())->format('Y-m-d H:i'))->toBe(now()->addDay()->format('Y-m-d').' 06:00')
        ->and(feed(['frequency' => '30'])->nextRunAfter(now())->format('H:i'))->toBe('07:30');
});

test('the form saves the task with an encrypted password, tests the file and needs the products permission', function () {
    $user = staff(['products']);

    Livewire::actingAs($user)->test(Form::class)
        ->set('name', 'Stock')->set('source', 'sftp')->set('host', 'sftp.fournisseur.ma')->set('username', 'shop')
        ->set('remotePath', 'stock.csv')->set('updateFields', ['stock'])
        ->call('save')
        ->assertHasErrors('password')
        ->set('password', 'tres-secret')
        ->call('save')
        ->assertHasNoErrors();

    $feed = ScheduledImport::sole();
    expect($feed->password)->toBe('tres-secret')
        ->and(DB::table('scheduled_imports')->value('password'))->not->toContain('tres-secret')
        ->and($feed->next_run_at)->not->toBeNull();

    // Empty password keeps the saved one; the test shows the columns and the missing ones.
    fakeFetcher("sku;quantite\nCAF-M;3\n");
    Livewire::actingAs($user)->test(Form::class, ['scheduledImport' => $feed])
        ->assertSet('password', '')
        ->set('frequency', '60')
        ->call('save')
        ->assertHasNoErrors()
        ->call('testConnection')
        ->assertSet('preview.columns', ['sku', 'quantite'])
        ->assertSet('preview.missing', ['stock'])
        ->assertSee('Colonnes attendues absentes');
    expect($feed->fresh()->password)->toBe('tres-secret')->and($feed->fresh()->frequency)->toBe('60');

    Livewire::actingAs($user)->test(Index::class)->assertSee('Stock')->assertSee('Toutes les heures')->call('toggle', $feed->id);
    expect($feed->fresh()->is_active)->toBeFalse()->and($feed->fresh()->next_run_at)->toBeNull();

    Livewire::actingAs(staff(['orders']))->test(Index::class)->assertForbidden();
    Livewire::actingAs(staff(['orders']))->test(Form::class)->assertForbidden();
});

test('links are recognised and private addresses are refused', function () {
    expect(FeedFetcher::googleDownloadUrl('https://docs.google.com/spreadsheets/d/1AbCdEfGhIjKlMnOp/edit#gid=0'))
        ->toBe('https://docs.google.com/spreadsheets/d/1AbCdEfGhIjKlMnOp/export?format=xlsx')
        ->and(FeedFetcher::googleDownloadUrl('https://drive.google.com/file/d/1AbCdEfGhIjKlMnOp/view?usp=sharing'))
        ->toBe('https://drive.usercontent.google.com/download?id=1AbCdEfGhIjKlMnOp&export=download&confirm=t')
        ->and(FeedFetcher::googleDownloadUrl('https://exemple.com/file'))->toBeNull();

    expect(fn () => app(FeedFetcher::class)->fetch(feed(['source' => 'url', 'url' => 'https://127.0.0.1/stock.csv'])))
        ->toThrow(FeedException::class, 'n\'est pas autorisée');
    expect(fn () => app(FeedFetcher::class)->fetch(feed(['host' => '10.0.0.5'])))
        ->toThrow(FeedException::class, 'n\'est pas autorisée');
});
