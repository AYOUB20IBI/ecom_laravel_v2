<?php

use App\Livewire\Admin\Files\Index;
use App\Models\Media;
use App\Models\Product;
use App\Models\ProductImage;
use App\Support\MediaLibrary;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('public');
    Cache::forget(MediaLibrary::CACHE_KEY);
});

test('files lists every image of the store, not only uploads', function () {
    $product = Product::factory()->withVariant(1000)->create(['title' => 'Babouche']);
    Storage::disk('public')->put('products/a.webp', UploadedFile::fake()->image('a.jpg', 20, 20)->getContent());
    ProductImage::create(['product_id' => $product->id, 'path' => 'products/a.webp', 'alt' => 'Babouche cuir', 'position' => 0]);
    Storage::disk('public')->put('blog/b.webp', 'x');
    Storage::disk('public')->put('products/notes.txt', 'ignored');

    Livewire::actingAs(staff(['content']))->test(Index::class)
        ->assertSee('Babouche.webp')
        ->assertSee('Utilisé :')
        ->assertSee('Non utilisé')
        ->set('source', 'blog')
        ->assertDontSee('Babouche.webp');

    $media = Media::where('path', 'products/a.webp')->firstOrFail();
    expect(Media::count())->toBe(2)
        ->and($media->alt)->toBe('Babouche cuir')
        ->and($media->width)->toBe(20);
});

test('sync drops rows whose file is gone and keeps uploads in sync', function () {
    Storage::disk('public')->put('files/x.pdf', '%PDF');
    expect(MediaLibrary::sync())->toBe([1, 0]);

    Storage::disk('public')->delete('files/x.pdf');
    expect(MediaLibrary::sync())->toBe([0, 1])->and(Media::count())->toBe(0);
});

test('a file used by a product cannot be deleted', function () {
    $product = Product::factory()->withVariant(1000)->create();
    Storage::disk('public')->put('products/used.webp', 'x');
    ProductImage::create(['product_id' => $product->id, 'path' => 'products/used.webp', 'position' => 0]);
    MediaLibrary::sync();
    $media = Media::firstOrFail();

    Livewire::actingAs(staff(['content']))->test(Index::class)
        ->call('delete', $media->id)
        ->assertDispatched('toast', tone: 'critical');

    expect(Media::count())->toBe(1);
    Storage::disk('public')->assertExists('products/used.webp');
});

test('files requires the content permission', function () {
    Livewire::actingAs(staff(['products']))->test(Index::class)->assertForbidden();
});
