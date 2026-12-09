<?php

namespace App\Notifications;

use App\Models\Order;
use App\Support\EmailTemplates;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OrderRefunded extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Order $order, public int $amount) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return EmailTemplates::mail('refund', EmailTemplates::orderVariables($this->order, ['montant' => Money::format($this->amount)]));
    }
}
