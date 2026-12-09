<?php

namespace App\Livewire\Admin\Settings\Users;

use App\Enums\Permission;
use App\Models\ActivityLog;
use App\Models\User;
use App\Notifications\TeamInvitation;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Utilisateur')]
class Form extends Component
{
    #[Locked]
    public ?int $userId = null;

    public string $name = '';

    public string $email = '';

    /** @var list<string> */
    public array $permissions = [];

    #[Locked]
    public bool $isOwner = false;

    #[Locked]
    public bool $isActive = true;

    public function mount(?User $user = null): void
    {
        $this->authorize('settings');

        if ($user?->exists) {
            $this->userId = $user->id;
            $this->name = $user->name;
            $this->email = $user->email;
            $this->permissions = $user->permissions ?? [];
            $this->isOwner = $user->is_owner;
            $this->isActive = $user->is_active;
        }
    }

    public function save(): void
    {
        $this->authorize('settings');
        $user = $this->userId ? User::findOrFail($this->userId) : null;

        if ($user?->is_owner) {
            abort(403);
        }

        $data = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->userId)],
            'permissions' => ['array', 'max:7'],
            'permissions.*' => ['string', Rule::in(Permission::values())],
        ]);
        $data['email'] = Str::lower($data['email']);
        $data['permissions'] = array_values(array_unique($data['permissions']));

        if ($user) {
            $before = $user->only(['name', 'email', 'permissions']);
            $user->update($data);
            ActivityLog::record('user.updated', $user, ['before' => $before, 'after' => $user->only(['name', 'email', 'permissions'])]);
            $this->dispatch('toast', message: 'Utilisateur enregistré');

            return;
        }

        $user = new User($data + ['password' => Str::password(40)]);
        $user->forceFill(['email_verified_at' => now()])->save();
        $user->notify(new TeamInvitation(Password::broker()->createToken($user)));

        ActivityLog::record('user.invited', $user, ['permissions' => $data['permissions']]);
        session()->flash('toast', 'Invitation envoyée');

        $this->redirectRoute('admin.settings.users.edit', $user, navigate: true);
    }

    public function toggleActive(): void
    {
        $this->authorize('settings');
        $user = User::findOrFail($this->userId);

        if ($user->is_owner || $user->is($this->currentUser())) {
            abort(403);
        }

        $user->forceFill(['is_active' => ! $user->is_active])->save();
        $this->isActive = $user->is_active;
        ActivityLog::record($user->is_active ? 'user.enabled' : 'user.disabled', $user);

        $this->dispatch('toast', message: $user->is_active ? 'Compte réactivé' : 'Compte désactivé');
    }

    public function delete(): void
    {
        $this->authorize('settings');
        $user = User::findOrFail($this->userId);

        if ($user->is_owner || $user->is($this->currentUser())) {
            abort(403);
        }

        ActivityLog::record('user.deleted', $user, $user->only(['name', 'email', 'permissions']));
        $user->delete();

        session()->flash('toast', 'Utilisateur supprimé');
        $this->redirectRoute('admin.settings.users.index', navigate: true);
    }

    public function toggleAll(): void
    {
        $this->permissions = count($this->permissions) === count(Permission::cases()) ? [] : Permission::values();
    }

    private function currentUser(): User
    {
        return auth()->user();
    }

    public function render(): View
    {
        return view('livewire.admin.settings.users.form', [
            'allPermissions' => Permission::cases(),
        ]);
    }
}
