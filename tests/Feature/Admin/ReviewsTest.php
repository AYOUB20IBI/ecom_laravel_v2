<?php

use App\Livewire\Admin\Reviews\Index;
use App\Models\ActivityLog;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\Setting;
use Livewire\Livewire;

function review(array $attributes = []): ProductReview
{
    $product = Product::factory()->withVariant()->create(['title' => 'Babouches cuir']);

    return ProductReview::create(array_merge([
        'product_id' => $product->id, 'author_name' => 'Nadia', 'rating' => 4, 'body' => 'Très belles babouches.',
    ], $attributes));
}

test('reviews need the products permission', function () {
    $this->actingAs(staff(['orders']))->get(route('admin.reviews.index'))->assertForbidden();
    $this->actingAs(staff(['products']))->get(route('admin.reviews.index'))->assertOk();
});

test('pending reviews are listed and can be published, hidden and deleted', function () {
    $review = review();

    Livewire::actingAs(staff(['products']))->test(Index::class)
        ->assertSee('Très belles babouches.')
        ->assertSee('Babouches cuir')
        ->call('setStatus', $review->id, 'published');
    expect($review->fresh()->status)->toBe('published');

    Livewire::actingAs(staff(['products']))->test(Index::class)
        ->set('tab', 'published')
        ->call('setStatus', $review->id, 'hidden');
    expect($review->fresh()->status)->toBe('hidden');

    Livewire::actingAs(staff(['products']))->test(Index::class)->call('delete', $review->id);
    expect(ProductReview::count())->toBe(0)
        ->and(ActivityLog::where('action', 'review.deleted')->exists())->toBeTrue();
});

test('an unknown status is refused', function () {
    $review = review();

    Livewire::actingAs(staff(['products']))->test(Index::class)
        ->call('setStatus', $review->id, 'deleted')
        ->assertStatus(422);
});

test('bulk actions publish the selected reviews', function () {
    $a = review();
    $b = review(['author_name' => 'Omar']);

    Livewire::actingAs(staff(['products']))->test(Index::class)
        ->set('selected', [(string) $a->id, (string) $b->id])
        ->call('bulkStatus', 'published');

    expect(ProductReview::where('status', 'published')->count())->toBe(2);
});

test('the team can reply and the reply is stored as plain text', function () {
    $review = review();

    Livewire::actingAs(staff(['products']))->test(Index::class)
        ->call('editReply', $review->id)
        ->set('reply', '<b>Merci</b> Nadia !')
        ->call('saveReply')
        ->assertHasNoErrors();

    expect($review->fresh()->reply)->toBe('Merci Nadia !')->and($review->fresh()->replied_at)->not->toBeNull();
});

test('a review can be added manually and auto publish is saved', function () {
    $product = Product::factory()->withVariant()->create();

    Livewire::actingAs(staff(['products']))->test(Index::class)
        ->call('createReview')
        ->assertHasErrors(['newProductId', 'newAuthor', 'newBody'])
        ->call('chooseProduct', $product->id)
        ->set('newAuthor', 'Youssef')
        ->set('newRating', 5)
        ->set('newBody', 'Livraison rapide.')
        ->call('createReview')
        ->assertHasNoErrors()
        ->set('autoPublish', true);

    expect(ProductReview::sole()->status)->toBe('published')
        ->and(ProductReview::sole()->product_id)->toBe($product->id)
        ->and(Setting::get('reviews.auto_publish'))->toBeTrue();
});
