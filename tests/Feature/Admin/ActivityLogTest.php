<?php

use App\Livewire\Admin\Settings\ActivityLogs;
use App\Models\ActivityLog;
use App\Models\Product;
use Livewire\Livewire;

test('the activity log lists who did what, in French, with a link', function () {
    $owner = owner();
    $product = Product::factory()->withVariant()->create(['title' => 'Caftan brodé']);
    $variant = $product->variants()->first();
    $this->actingAs($owner);
    ActivityLog::record('variant.price_changed', $variant, ['before' => ['price' => 64000], 'after' => ['price' => 59000]]);
    ActivityLog::record('product.bulk_deleted', null, ['ids' => [1, 2, 3]]);
    ActivityLog::record('settings.taxes_updated');

    Livewire::actingAs($owner)->test(ActivityLogs::class)
        ->assertSee($owner->name)
        ->assertSee('a changé le prix de la variante')
        ->assertSee('Caftan brodé')
        ->assertSee(route('admin.products.edit', $product))
        ->assertSee('Prix : 640,00')
        ->assertSee('a supprimé des produits')
        ->assertSee('a modifié les taxes')
        ->set('section', 'settings')
        ->assertSee('a modifié les taxes')
        ->assertDontSee('a supprimé des produits');
});

test('the activity log needs the settings permission', function () {
    $this->actingAs(staff(['orders']))->get(route('admin.settings.activity'))->assertForbidden();
    $this->actingAs(staff(['settings']))->get(route('admin.settings.activity'))->assertOk();
});
