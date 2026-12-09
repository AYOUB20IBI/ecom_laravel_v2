<?php

use App\Enums\Permission;
use App\Livewire\Admin\Settings\General;
use App\Livewire\Admin\Settings\Users\Form;
use App\Models\ActivityLog;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\TeamInvitation;
use Illuminate\Support\Facades\Notification;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

test('guests are redirected to the admin login', function () {
    $this->get('/admin')->assertRedirect(route('login'));
});

test('team members can open the admin home', function () {
    $this->actingAs(staff())->get('/admin')->assertOk()->assertSee('Accueil');
});

test('owner has every permission', function () {
    $owner = owner();

    foreach (Permission::values() as $permission) {
        expect($owner->can($permission))->toBeTrue();
    }
});

test('staff only has granted permissions', function () {
    $user = staff(['orders']);

    expect($user->can('orders'))->toBeTrue()
        ->and($user->can('settings'))->toBeFalse();
});

test('disabled users lose every permission and are signed out', function () {
    $user = User::factory()->owner()->create(['is_active' => false]);

    expect($user->can('orders'))->toBeFalse();
    $this->actingAs($user)->get('/admin')->assertRedirect(route('login'));
    $this->assertGuest();
});

test('disabled users cannot sign in', function () {
    $user = User::factory()->create(['is_active' => false]);

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

    $this->assertGuest();
});

test('settings pages are forbidden without the settings permission', function () {
    $this->actingAs(staff(['orders']))->get(route('admin.settings.general'))->assertForbidden();
    $this->actingAs(staff(['orders']))->get(route('admin.settings.users.index'))->assertForbidden();
});

test('settings actions are authorized on the component too', function () {
    $user = staff(['orders']);

    Livewire::actingAs($user)->test(General::class)->assertForbidden();
});

test('sidebar hides sections the user cannot access', function () {
    $this->actingAs(staff(['orders']))->get('/admin')
        ->assertSee('Commandes')
        ->assertDontSee('Paramètres');
});

test('owner can invite a team member with permissions', function () {
    Notification::fake();
    $owner = owner();

    Livewire::actingAs($owner)->test(Form::class)
        ->set('name', 'Sara')
        ->set('email', 'SARA@example.com')
        ->set('permissions', ['orders', 'products'])
        ->call('save')
        ->assertHasNoErrors();

    $user = User::where('email', 'sara@example.com')->firstOrFail();
    expect($user->permissions)->toBe(['orders', 'products'])
        ->and($user->is_owner)->toBeFalse();

    Notification::assertSentTo($user, TeamInvitation::class);
    expect(ActivityLog::where('action', 'user.invited')->exists())->toBeTrue();
});

test('unknown permissions are rejected', function () {
    Livewire::actingAs(owner())->test(Form::class)
        ->set('name', 'X')->set('email', 'x@example.com')
        ->set('permissions', ['root'])
        ->call('save')
        ->assertHasErrors('permissions.0');
});

test('the owner cannot be edited, disabled or deleted', function () {
    $owner = owner();
    $admin = staff(['settings']);

    Livewire::actingAs($admin)->test(Form::class, ['user' => $owner])->call('save')->assertForbidden();
    Livewire::actingAs($admin)->test(Form::class, ['user' => $owner])->call('delete')->assertForbidden();
    Livewire::actingAs($admin)->test(Form::class, ['user' => $owner])->call('toggleActive')->assertForbidden();

    expect($owner->fresh()->is_active)->toBeTrue();
});

test('a staff member can be disabled and it is logged', function () {
    $member = staff();

    Livewire::actingAs(owner())->test(Form::class, ['user' => $member])->call('toggleActive');

    expect($member->fresh()->is_active)->toBeFalse()
        ->and(ActivityLog::where('action', 'user.disabled')->exists())->toBeTrue();
});

test('user id is locked on the form', function () {
    $member = staff();

    Livewire::actingAs(owner())->test(Form::class, ['user' => $member])
        ->set('userId', 999);
})->throws(CannotUpdateLockedPropertyException::class);

test('admin:create makes an owner', function () {
    $this->artisan('admin:create', ['--name' => 'Owner', '--email' => 'boss@example.com', '--password' => 'secret123'])
        ->assertSuccessful();

    expect(User::where('email', 'boss@example.com')->value('is_owner'))->toBeTrue();
});

test('store settings are saved and cached values refreshed', function () {
    Livewire::actingAs(owner())->test(General::class)
        ->set('name', 'Ma Boutique')
        ->call('save')
        ->assertHasNoErrors();

    expect(Setting::get('store.name'))->toBe('Ma Boutique');
});
