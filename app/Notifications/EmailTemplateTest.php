<?php

namespace App\Notifications;

use App\Support\EmailTemplates;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Test e-mail of a template (example values), sent to the team member who asked for it. */
class EmailTemplateTest extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param  array{subject: string, body: string, button_label: ?string}  $template */
    public function __construct(public string $key, public array $template) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = EmailTemplates::mail($this->key, EmailTemplates::sample(), url('/'), $this->template);

        return $mail->subject('[Test] '.$mail->subject);
    }
}
