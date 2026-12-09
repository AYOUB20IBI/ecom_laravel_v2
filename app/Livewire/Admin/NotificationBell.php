<?php

namespace App\Livewire\Admin;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Bell of the admin: latest alerts of the signed-in user (new orders, low stock, reviews…). */
class NotificationBell extends Component
{
    private const SHOWN = 20;

    /** Dark sidebar or light mobile header. */
    #[Locked]
    public bool $dark = true;

    /** Round button of the phone bottom bar; the list opens above it. */
    #[Locked]
    public bool $mobile = false;

    public function visit(string $id): void
    {
        if (! Str::isUuid($id)) {
            return;
        }
        $notification = auth()->user()->notifications()->findOrFail($id);
        $notification->markAsRead();

        $url = (string) ($notification->data['url'] ?? '');
        if (str_starts_with($url, '/') && ! str_starts_with($url, '//')) {
            $this->redirect($url, navigate: true);
        }
    }

    public function markAllRead(): void
    {
        auth()->user()->unreadNotifications()->update(['read_at' => now()]);
    }

    public function render(): View
    {
        $user = auth()->user();

        return view('livewire.admin.notification-bell', [
            'notifications' => $user->notifications()->latest()->limit(self::SHOWN)->get(),
            'unread' => $user->unreadNotifications()->count(),
        ]);
    }
}
