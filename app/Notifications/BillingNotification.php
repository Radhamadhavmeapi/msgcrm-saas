<?php

namespace App\Notifications;

use App\Support\Settings\MailTemplates;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Billing emails from the editable templates (payment_received/approved/rejected, plan_expiry/expired). */
class BillingNotification extends Notification
{
    /** @param array<string, scalar|null> $vars */
    public function __construct(public string $template, public array $vars) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return MailTemplates::message($this->template, ['name' => $notifiable->name, 'action_url' => url('/billing'), ...$this->vars]);
    }
}
