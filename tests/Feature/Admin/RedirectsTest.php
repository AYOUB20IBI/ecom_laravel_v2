<?php

use App\Livewire\Admin\Redirects\Index;
use App\Models\Product;
use App\Models\Redirect;
use Livewire\Livewire;

test('an old link of a missing page redirects (301) and counts visits', function () {
    Redirect::create(['from_path' => '/shop/robe-ete', 'to_path' => '/collections/ete']);

    $this->get('/Shop/Robe-Ete/?utm_source=ig')->assertRedirect('/collections/ete?utm_source=ig')->assertStatus(301);
    expect(Redirect::first()->hits)->toBe(1);

    $this->get('/introuvable')->assertNotFound();
});

test('an existing page is never hidden by a redirect', function () {
    $product = Product::factory()->withVariant()->create(['status' => 'active', 'published_at' => now(), 'slug' => 'caftan']);
    Redirect::create(['from_path' => '/produits/caftan', 'to_path' => '/']);

    $this->get('/produits/caftan')->assertOk();
});

test('renaming a product slug redirects the old link, without chains', function () {
    $product = Product::factory()->withVariant()->create(['status' => 'active', 'published_at' => now(), 'slug' => 'robe-a']);

    $product->update(['slug' => 'robe-b']);
    $product->update(['slug' => 'robe-c']);

    $this->get('/produits/robe-a')->assertRedirect('/produits/robe-c');
    $this->get('/produits/robe-b')->assertRedirect('/produits/robe-c');
    $this->get('/produits/robe-c')->assertOk();

    $product->update(['slug' => 'robe-a']); // back to the first name: its redirect goes away
    expect(Redirect::where('from_path', '/produits/robe-a')->exists())->toBeFalse();
    $this->get('/produits/robe-a')->assertOk();
});

test('redirects are managed in the admin with validation', function () {
    $user = staff(['content']);

    Livewire::actingAs($user)->test(Index::class)
        ->call('create')
        ->set('from', 'https://ancien-site.ma/produit/caftan-rouge/?x=1')
        ->set('to', '/produits/caftan')
        ->call('save')
        ->assertHasNoErrors();
    expect(Redirect::sole()->only('from_path', 'to_path'))->toBe(['from_path' => '/produit/caftan-rouge', 'to_path' => '/produits/caftan']);

    Livewire::actingAs($user)->test(Index::class)
        ->set('from', '/produit/caftan-rouge')->set('to', '/x')->call('save')->assertHasErrors('from')
        ->set('from', '/admin/orders')->set('to', '/x')->call('save')->assertHasErrors('from')
        ->set('from', '/a')->set('to', 'javascript:alert(1)')->call('save')->assertHasErrors('to')
        ->set('from', '/a')->set('to', '//evil.com')->call('save')->assertHasErrors('to')
        ->set('from', '/a')->set('to', '/A')->call('save')->assertHasErrors('to');

    $this->actingAs(staff(['orders']))->get(route('admin.redirects.index'))->assertForbidden();
});
