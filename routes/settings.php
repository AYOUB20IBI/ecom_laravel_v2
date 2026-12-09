<?php

use App\Http\Middleware\EnsureUserIsActive;
use App\Livewire\Settings\Profile;
use App\Livewire\Settings\Security;
use Illuminate\Support\Facades\Route;

/* Profile of the signed-in team member (menu avatar). */
Route::middleware(['auth', EnsureUserIsActive::class])->prefix('admin/profil')->group(function () {
    Route::livewire('/', Profile::class)->name('profile.edit');
});

Route::middleware(['auth', EnsureUserIsActive::class, 'verified'])->prefix('admin/profil')->group(function () {
    // Polaris admin is light only: old « Apparence » links land on the profile.
    Route::redirect('apparence', '/admin/profil')->name('appearance.edit');

    Route::livewire('securite', Security::class)
        /* @chisel-password-confirmation */
        ->middleware([
            'password.confirm',
        ])
        /* @end-chisel-password-confirmation */
        ->name('security.edit');
});

/* @chisel-passkeys */
Route::get('.well-known/passkey-endpoints', function () {
    return response()->json([
        'enroll' => route('security.edit'),
        'manage' => route('security.edit'),
    ]);
})->name('well-known.passkeys');
/* @end-chisel-passkeys */
