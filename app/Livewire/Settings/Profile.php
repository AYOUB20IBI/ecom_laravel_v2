<?php

namespace App\Livewire\Settings;

use App\Concerns\ProfileValidationRules;
use App\Enums\Permission;
use App\Models\ActivityLog;
use App\Support\ImageUploader;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Title('Profil')]
class Profile extends Component
{
    use ProfileValidationRules, WithFileUploads;

    public string $name = '';

    public string $email = '';

    /** Required only when the e-mail address changes (account takeover protection). */
    public string $currentPassword = '';

    /** Newly chosen profile photo (saved as soon as it is picked). */
    public $avatar = null;

    public function mount(): void
    {
        $this->name = Auth::user()->name;
        $this->email = Auth::user()->email;
    }

    public function updateProfileInformation(): void
    {
        $user = Auth::user();

        if (config('fortify.lowercase_usernames')) {
            $this->email = Str::lower(trim($this->email));
        }

        $validated = $this->validate($this->profileRules($user->id));

        if ($validated['email'] !== $user->email) {
            $key = 'profile-email:'.$user->id;
            if (RateLimiter::tooManyAttempts($key, 5)) {
                throw ValidationException::withMessages(['currentPassword' => 'Trop de tentatives. Réessayez dans une minute.']);
            }
            if (! Hash::check($this->currentPassword, $user->password)) {
                RateLimiter::hit($key);
                $this->reset('currentPassword');
                throw ValidationException::withMessages(['currentPassword' => 'Saisissez votre mot de passe actuel pour changer d\'adresse e-mail.']);
            }
        }

        $user->fill($validated);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
            ActivityLog::record('user.email_changed', $user, ['email' => $user->email]);
        }

        $user->save();
        $this->reset('currentPassword');

        $this->dispatch('toast', message: 'Profil enregistré');
    }

    public function updatedAvatar(): void
    {
        $this->validate(['avatar' => ['required', ...ImageUploader::rules(2048)]]);

        $user = Auth::user()->fresh();
        $old = $user->avatar_path;

        $user->avatar_path = ImageUploader::store($this->avatar, 'avatars', 256)['path'];
        $user->save();
        $this->avatar = null;

        if ($old) {
            Storage::disk('public')->delete($old);
        }

        $this->dispatch('toast', message: 'Photo de profil mise à jour');
        $this->redirectRoute('profile.edit', navigate: true);
    }

    public function removeAvatar(): void
    {
        $user = Auth::user()->fresh();

        if ($user->avatar_path) {
            Storage::disk('public')->delete($user->avatar_path);
            $user->avatar_path = null;
            $user->save();
        }

        $this->redirectRoute('profile.edit', navigate: true);
    }

    public function resendVerificationNotification(): void
    {
        $user = Auth::user();

        if ($user->hasVerifiedEmail()) {
            $this->redirectIntended(default: route('admin.home', absolute: false));

            return;
        }

        $key = 'verify-resend:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, 3)) {
            $this->dispatch('toast', message: 'Patientez avant de renvoyer un e-mail.', tone: 'critical');

            return;
        }
        RateLimiter::hit($key, 300);

        $user->sendEmailVerificationNotification();

        $this->dispatch('toast', message: 'Un nouveau lien de vérification a été envoyé.');
    }

    #[Computed]
    public function hasUnverifiedEmail(): bool
    {
        $user = Auth::user();

        return $user instanceof MustVerifyEmail && ! $user->hasVerifiedEmail();
    }

    public function render(): View
    {
        $user = Auth::user();

        return view('livewire.settings.profile', [
            'user' => $user->fresh(),
            'permissions' => $user->is_owner
                ? Permission::cases()
                : array_values(array_filter(Permission::cases(), fn (Permission $p) => $user->hasPermission($p->value))),
        ]);
    }
}
