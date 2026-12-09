<?php

namespace App\Notifications;

use App\Support\EmailTemplates;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Any e-mail of the catalogue (App\Support\EmailTemplates), built from its template when sent (queue). */
class TemplatedMail extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param  array<string, string>  $vars */
    public function __construct(public string $key, public array $vars, public ?string $actionUrl = null) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return EmailTemplates::mail($this->key, $this->vars, $this->actionUrl);
    }
}
