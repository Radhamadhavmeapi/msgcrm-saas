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

    /** @return list<string|class-string> */
    public function via(object $notifiable): array
    {
        $kind = str_starts_with($this->template, 'plan_') ? 'plan_expiry' : 'payment';

        return $notifiable->notificationChannels($kind);
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        $t = MailTemplates::render($this->template, ['name' => $notifiable->name, ...$this->vars]);

        return ['kind' => $this->template, 'title' => $t['subject'], 'body' => mb_substr(strip_tags(str_replace(['**', '*'], '', $t['body'])), 0, 300), 'url' => '/billing'];
    }

    public function toWhatsApp(object $notifiable): string
    {
        return $this->toArray($notifiable)['title'].' — '.url('/billing');
    }

    public function toMail(object $notifiable): MailMessage
    {
        return MailTemplates::message($this->template, ['name' => $notifiable->name, 'action_url' => url('/billing'), ...$this->vars]);
    }
}
