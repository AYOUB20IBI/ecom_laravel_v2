<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/** A line in the admin bell: « Nouvelle commande #1045 – 640,00 MAD ». Stored in `notifications`. */
class AdminAlert extends Notification
{
    use Queueable;

    /** @param  array{kind: string, title: string, body?: string|null, url?: string|null}  $data */
    public function __construct(public array $data) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return $this->data;
    }
}
