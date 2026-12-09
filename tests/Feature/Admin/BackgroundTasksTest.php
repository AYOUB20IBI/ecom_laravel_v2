<?php

use App\Jobs\ExportCollections;
use App\Jobs\ExportOrders;
use App\Jobs\ExportProducts;
use App\Jobs\ImportCollections;
use App\Jobs\ImportProducts;
use App\Livewire\Admin\BackgroundTasks;
use App\Livewire\Admin\Collections\Index as CollectionsIndex;
use App\Livewire\Admin\Products\Index as ProductsIndex;
use App\Models\BackgroundTask;
use App\Models\Collection;
use App\Models\Product;
use App\Support\Spreadsheet\SheetReader;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(fn () => Storage::fake('local'));

function csvFile(array $columns, array $rows): UploadedFile
{
    $lines = [implode(',', $columns)];
    foreach ($rows as $row) {
        $lines[] = implode(',', array_map(fn ($v) => str_contains($v, ',') ? '"'.$v.'"' : $v, $row));
    }

    return UploadedFile::fake()->createWithContent('import.csv', implode("\n", $lines));
}

test('product export runs as a task with progress and an owner-only download', function () {
    $user = staff(['products']);
    Product::factory()->withVariant()->count(3)->create();

    Livewire::actingAs($user)->test(ProductsIndex::class)->call('export')->assertDispatched('background-task-started');

    $task = BackgroundTask::where('user_id', $user->id)->sole();
    expect($task->type)->toBe('products.export')
        ->and($task->status)->toBe('done')
        ->and($task->total)->toBe(3)
        ->and($task->processed)->toBe(3)
        ->and($task->percent())->toBe(100)
        ->and($task->result['rows'])->toBe(3);
    Storage::disk('local')->assertExists($task->file_path);

    $this->actingAs($user)->get(route('admin.tasks.download', $task))->assertOk()->assertDownload('produits-'.now()->format('Y-m-d').'.xlsx');
    $this->actingAs(staff(['products']))->get(route('admin.tasks.download', $task))->assertNotFound();
});

test('a user who lost the permission cannot download or see the export', function () {
    $user = staff(['products']);
    $task = ExportProducts::start($user->id);
    $user->update(['permissions' => ['orders']]);

    $this->actingAs($user->fresh())->get(route('admin.tasks.download', $task))->assertForbidden();
    Livewire::actingAs($user->fresh())->test(BackgroundTasks::class)->assertDontSee('Export des produits');
});

test('product import is queued as a task and reports created, updated and skipped items', function () {
    $user = staff(['products']);
    Product::factory()->withVariant()->create(['slug' => 'existant', 'title' => 'Ancien titre']);
    $file = csvFile(ImportProducts::COLUMNS, [
        ['polo', 'Polo', '', 'active', '', '', '', 'Taille', 'S', '', '', '', '', 'POLO-S', '', '99.00', '', '', '4', ''],
        ['polo', '', '', '', '', '', '', 'Taille', 'M', '', '', '', '', 'POLO-M', '', '99.00', '', '', '6', ''],
        ['existant', 'Nouveau titre', '', 'active', '', '', '', '', '', '', '', '', '', '', '', '10.00', '', '', '', ''],
    ]);

    Livewire::actingAs($user)->test(ProductsIndex::class)
        ->set('importFile', $file)
        ->call('import')
        ->assertHasNoErrors()
        ->assertDispatched('background-task-started');

    $task = BackgroundTask::where('type', 'products.import')->sole();
    expect($task->status)->toBe('done')
        ->and($task->total)->toBe(2)
        ->and($task->result)->toMatchArray(['created' => 1, 'updated' => 1, 'errors' => 0]);

    $polo = Product::where('slug', 'polo')->firstOrFail();
    expect($polo->variants()->count())->toBe(2)
        ->and((int) $polo->variants()->sum('stock'))->toBe(10)
        ->and($polo->variants()->where('sku', 'POLO-M')->value('price'))->toBe(9900)
        ->and(Product::where('slug', 'existant')->value('title'))->toBe('Nouveau titre');
    Storage::disk('local')->assertDirectoryEmpty('imports');
});

test('collections export and re-import keep products, conditions and settings', function () {
    $user = staff(['products']);
    $a = Product::factory()->withVariant()->create(['slug' => 'robe-a']);
    $b = Product::factory()->withVariant()->create(['slug' => 'robe-b']);
    $manual = Collection::factory()->create(['slug' => 'ete', 'title' => 'Été', 'is_published' => false]);
    $manual->products()->sync([$b->id => ['position' => 1], $a->id => ['position' => 2]]);
    Collection::factory()->create([
        'slug' => 'petits-prix', 'title' => 'Petits prix', 'type' => 'automatic',
        'rules' => [['field' => 'price', 'operator' => 'less_than', 'value' => 10050]], 'rules_match_all' => false,
    ]);

    Livewire::actingAs($user)->test(CollectionsIndex::class)->call('export', 'xlsx')->assertDispatched('background-task-started');
    $export = BackgroundTask::where('type', 'collections.export')->sole();
    expect($export->status)->toBe('done')->and($export->result['rows'])->toBe(2)->and($export->file_path)->toEndWith('.xlsx');

    $xlsx = Storage::disk('local')->get($export->file_path);
    $rows = iterator_to_array(SheetReader::rows(Storage::disk('local')->path($export->file_path), 10), false);
    expect($rows[0]['products'])->toBe('robe-b, robe-a')
        ->and($rows[1]['conditions'])->toBe('price|less_than|100.50');

    // Re-import the same file into an empty catalogue of collections.
    Collection::query()->delete();
    Livewire::actingAs($user)->test(CollectionsIndex::class)
        ->set('importFile', UploadedFile::fake()->createWithContent('collections.xlsx', $xlsx))
        ->call('import')
        ->assertHasNoErrors();

    $import = BackgroundTask::where('type', 'collections.import')->sole();
    expect($import->result)->toMatchArray(['created' => 2, 'updated' => 0, 'errors' => 0]);

    $ete = Collection::where('slug', 'ete')->firstOrFail();
    expect($ete->is_published)->toBeFalse()
        ->and($ete->products()->pluck('products.id')->all())->toBe([$b->id, $a->id]);

    $auto = Collection::where('slug', 'petits-prix')->firstOrFail();
    expect($auto->isAutomatic())->toBeTrue()
        ->and($auto->rules_match_all)->toBeFalse()
        ->and($auto->rules)->toBe([['field' => 'price', 'operator' => 'less_than', 'value' => 10050]]);
});

test('invalid collection rows are skipped and listed', function () {
    $user = staff(['products']);
    Storage::disk('local')->put('imports/c.csv', implode("\n", [
        implode(',', ImportCollections::COLUMNS),
        'bonne,Bonne,,manual,manual,true,,,all,,',
        'mauvaise,Mauvaise,,automatic,manual,true,,,all,prix|plus|10,',
    ]));

    $task = ImportCollections::start($user->id, 'imports/c.csv');

    expect($task->fresh()->result)->toMatchArray(['created' => 1, 'errors' => 1, 'skipped' => ['mauvaise']])
        ->and(Collection::where('slug', 'mauvaise')->exists())->toBeFalse();
});

test('the progress panel shows running tasks, polls, and tells the page when one finishes', function () {
    Queue::fake();
    $user = staff(['products']);
    $task = ExportCollections::start($user->id);
    $task->start(200);
    $task->forceFill(['processed' => 50])->save();

    $panel = Livewire::actingAs($user)->test(BackgroundTasks::class)
        ->assertSee('Export des collections')
        ->assertSee('50 sur 200')
        ->assertSeeHtml('wire:poll');

    $task->finish(['rows' => 200], 'exports/'.$user->id.'/x.csv');

    $panel->call('$refresh')
        ->assertDispatched('background-task-finished', type: 'collections.export')
        ->assertSee('Télécharger')
        ->assertDontSeeHtml('wire:poll');

    $panel->call('dismiss', $task->id)->assertDontSee('Export des collections');
    expect($task->fresh()->dismissed_at)->not->toBeNull();
});

test('a running task cannot be dismissed and others cannot touch it', function () {
    Queue::fake();
    $user = staff(['products']);
    $task = ExportProducts::start($user->id);

    Livewire::actingAs($user)->test(BackgroundTasks::class)->call('dismiss', $task->id);
    Livewire::actingAs(staff(['products']))->test(BackgroundTasks::class)->assertDontSee('Export des produits');

    expect($task->fresh()->dismissed_at)->toBeNull();
});

test('order export follows the orders permission', function () {
    $user = staff(['orders']);
    $task = ExportOrders::start($user->id);

    expect($task->fresh()->status)->toBe('done');
    $this->actingAs($user)->get(route('admin.tasks.download', $task))->assertOk();
    Livewire::actingAs($user)->test(BackgroundTasks::class)->assertSee('Export des commandes');
});

test('old tasks are pruned with their file', function () {
    $user = staff(['products']);
    $task = ExportProducts::start($user->id);
    $path = $task->fresh()->file_path;
    $task->forceFill(['created_at' => now()->subDays(8)])->save();

    $this->artisan('model:prune', ['--model' => [BackgroundTask::class]])->assertSuccessful();

    expect(BackgroundTask::count())->toBe(0);
    Storage::disk('local')->assertMissing($path);
});
