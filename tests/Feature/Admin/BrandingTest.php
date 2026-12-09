<?php

use App\Livewire\Admin\Settings\General;
use App\Livewire\Settings\Profile;
use App\Models\Setting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(fn () => Storage::fake('public'));

test('the admin icon is saved as webp and shown in the sidebar', function () {
    $owner = owner();

    Livewire::actingAs($owner)->test(General::class)
        ->set('icon', UploadedFile::fake()->image('icon.png', 300, 300))
        ->call('save')
        ->assertHasNoErrors();

    $path = Setting::get('store.icon');
    expect($path)->toStartWith('logos/')->toEndWith('.webp');
    Storage::disk('public')->assertExists($path);

    $this->actingAs($owner)->get(route('admin.home'))->assertOk()->assertSee(Storage::disk('public')->url($path), false);

    Livewire::actingAs($owner)->test(General::class)->call('removeIcon');
    expect(Setting::get('store.icon'))->toBeNull();
    Storage::disk('public')->assertMissing($path);
});

test('saving general settings keeps the admin icon', function () {
    Setting::put('store', array_replace(Setting::group('store'), ['icon' => 'logos/i.webp']));

    Livewire::actingAs(owner())->test(General::class)->set('name', 'Atlas')->call('save')->assertHasNoErrors();

    expect(Setting::get('store.icon'))->toBe('logos/i.webp');
});

test('the admin icon rejects non images and needs the settings permission', function () {
    Livewire::actingAs(owner())->test(General::class)
        ->set('icon', UploadedFile::fake()->create('icon.pdf', 10, 'application/pdf'))
        ->call('save')
        ->assertHasErrors('icon');

    Livewire::actingAs(staff(['orders']))->test(General::class)->assertForbidden();
});

test('a user can upload and remove a profile photo', function () {
    $user = staff(['orders']);

    Livewire::actingAs($user)->test(Profile::class)
        ->set('avatar', UploadedFile::fake()->image('me.jpg', 400, 400))
        ->assertHasNoErrors();

    $path = $user->fresh()->avatar_path;
    expect($path)->toStartWith('avatars/')->toEndWith('.webp');
    Storage::disk('public')->assertExists($path);

    $this->actingAs($user->fresh())->get(route('admin.home'))->assertSee(Storage::disk('public')->url($path), false);

    Livewire::actingAs($user)->test(Profile::class)->call('removeAvatar');
    expect($user->fresh()->avatar_path)->toBeNull();
    Storage::disk('public')->assertMissing($path);
});

test('a profile photo must be an image', function () {
    $user = staff();

    Livewire::actingAs($user)->test(Profile::class)
        ->set('avatar', UploadedFile::fake()->create('me.txt', 5, 'text/plain'))
        ->assertHasErrors('avatar');

    expect($user->fresh()->avatar_path)->toBeNull();
});
