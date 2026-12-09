<?php

use App\Livewire\Admin\Metafields\Editor;
use App\Livewire\Admin\Metaobjects\DefinitionForm;
use App\Livewire\Admin\Metaobjects\EntryForm;
use App\Models\ActivityLog;
use App\Models\Metafield;
use App\Models\MetafieldDefinition;
use App\Models\Metaobject;
use App\Models\MetaobjectDefinition;
use App\Models\Product;
use Livewire\Livewire;

function sizeGuide(): MetaobjectDefinition
{
    return MetaobjectDefinition::create([
        'name' => 'Guide des tailles',
        'type' => 'guide_des_tailles',
        'fields' => [
            ['key' => 'titre', 'name' => 'Titre', 'type' => 'single_line_text', 'required' => true, 'description' => null, 'validations' => []],
            ['key' => 'tour_poitrine', 'name' => 'Tour de poitrine', 'type' => 'integer', 'required' => false, 'description' => null, 'validations' => ['min' => 50, 'max' => 200]],
            ['key' => 'couleur', 'name' => 'Couleur', 'type' => 'color', 'required' => false, 'description' => null, 'validations' => []],
        ],
        'display_field' => 'titre',
    ]);
}

test('a métaobjet definition is built with its fields', function () {
    Livewire::actingAs(staff(['settings', 'content']))->test(DefinitionForm::class)
        ->set('name', 'Ingrédients')
        ->assertSet('type', 'ingredients')
        ->call('addField')
        ->set('fName', 'Nom de l’ingrédient')
        ->assertSet('fKey', 'nom_de_lingredient')
        ->set('fKey', 'nom')
        ->set('fRequired', true)
        ->call('saveField')
        ->call('addField')->set('fName', 'Origine')->set('fType', 'single_line_text')->set('fChoices', "Maroc\nFrance")->call('saveField')
        ->call('addField')->set('fName', 'Doublon')->set('fKey', 'nom')->call('saveField')->assertHasErrors('fKey')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('admin.metaobjects.entries', 'ingredients'));

    $definition = MetaobjectDefinition::where('type', 'ingredients')->firstOrFail();
    expect(array_column($definition->fieldList(), 'key'))->toBe(['nom', 'origine'])
        ->and($definition->displayFieldKey())->toBe('nom')
        ->and($definition->field('origine')['validations']['choices'])->toBe(['Maroc', 'France']);
});

test('a definition needs at least one field and settings permission', function () {
    Livewire::actingAs(staff(['settings']))->test(DefinitionForm::class)->set('name', 'Vide')->call('save')->assertHasErrors('fields');
    Livewire::actingAs(staff(['content']))->test(DefinitionForm::class)->assertForbidden();
});

test('stored field types cannot be changed', function () {
    $definition = sizeGuide();

    Livewire::actingAs(staff(['settings']))->test(DefinitionForm::class, ['definition' => $definition])
        ->call('editField', 1)->set('fType', 'url')->set('fKey', 'autre')->set('fName', 'Poitrine')->call('saveField')
        ->call('save')->assertHasNoErrors();

    $field = $definition->fresh()->field('tour_poitrine');
    expect($field['type'])->toBe('integer')->and($field['name'])->toBe('Poitrine');
});

test('entries are validated, get a handle and a display name', function () {
    $definition = sizeGuide();

    Livewire::actingAs(staff(['content']))->test(EntryForm::class, ['definition' => $definition])
        ->set('values.tour_poitrine', '300')
        ->call('save')
        ->assertHasErrors(['values.titre', 'values.tour_poitrine'])
        ->set('values.titre', 'Taille M')
        ->set('values.tour_poitrine', '96')
        ->set('values.couleur', '#aabbcc')
        ->call('save')
        ->assertHasNoErrors();

    $entry = Metaobject::firstOrFail();
    expect($entry->handle)->toBe('taille-m')
        ->and($entry->displayName())->toBe('Taille M')
        ->and($entry->values)->toBe(['titre' => 'Taille M', 'tour_poitrine' => '96', 'couleur' => '#AABBCC'])
        ->and(ActivityLog::where('action', 'metaobject.created')->exists())->toBeTrue();

    // Same title → unique handle
    Livewire::actingAs(staff(['content']))->test(EntryForm::class, ['definition' => $definition])
        ->set('values.titre', 'Taille M')->call('save')->assertHasNoErrors();
    expect(Metaobject::latest('id')->value('handle'))->toBe('taille-m-2');

    $this->actingAs(staff(['content']))->get(route('admin.metaobjects.entries', $definition))->assertOk()->assertSee('Taille M');
    $this->actingAs(staff(['content']))->get(route('admin.metaobjects.entries.edit', [$definition, $entry]))->assertOk();
});

test('an entry of another definition is not reachable from this one', function () {
    $guide = sizeGuide();
    $other = MetaobjectDefinition::create(['name' => 'FAQ', 'type' => 'faq', 'fields' => [['key' => 'q', 'name' => 'Question', 'type' => 'single_line_text']]]);
    $entry = Metaobject::create(['definition_id' => $other->id, 'handle' => 'x', 'values' => ['q' => 'x']]);

    $this->actingAs(staff(['content']))->get('/admin/metaobjets/'.$guide->type.'/'.$entry->id)->assertNotFound();
});

test('a product champ méta can reference a métaobjet entry', function () {
    $guide = sizeGuide();
    $entry = Metaobject::create(['definition_id' => $guide->id, 'handle' => 'taille-m', 'display_name' => 'Taille M', 'values' => ['titre' => 'Taille M']]);
    $foreign = Metaobject::create(['definition_id' => MetaobjectDefinition::create(['name' => 'FAQ', 'type' => 'faq', 'fields' => []])->id, 'handle' => 'q', 'values' => []]);
    $mf = MetafieldDefinition::create(['owner_type' => 'product', 'name' => 'Guide', 'namespace' => 'custom', 'key' => 'guide', 'type' => 'metaobject', 'validations' => ['metaobject_definition_id' => $guide->id]]);
    $product = Product::factory()->withVariant(1000)->create();

    Livewire::actingAs(staff(['products']))->test(Editor::class, ['ownerType' => 'product', 'ownerId' => $product->id])
        ->assertSee('Taille M')
        ->set("values.{$mf->id}", (string) $foreign->id)->call('save')->assertHasErrors("values.{$mf->id}")
        ->set("values.{$mf->id}", (string) $entry->id)->call('save')->assertHasNoErrors();

    expect($product->metafield('custom.guide'))->toBe((string) $entry->id);

    // Deleting the entry empties the reference
    Livewire::actingAs(staff(['content']))->test(EntryForm::class, ['definition' => $guide, 'metaobject' => $entry])->call('delete');
    expect(Metafield::count())->toBe(0);
});
