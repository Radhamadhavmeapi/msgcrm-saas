<?php

namespace App\Notifications;

use App\Support\Branding\Brand;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** "New login" / "Password changed": e-mail always (it cannot be turned off), in-app and WhatsApp by choice. */
class SecurityNotification extends Notification
{
    public function __construct(public string $title, public string $body) {}

    /** @return list<string|class-string> */
    public function via(object $notifiable): array
    {
        return method_exists($notifiable, 'notificationChannels') ? $notifiable->notificationChannels('security') : ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject($this->title)->greeting($this->title)->line($this->body)
            ->line(__('Not you? Change your password now and turn on two-factor authentication.'))
            ->action(__('Open security settings'), url('/settings/security'));
    }

    public function toWhatsApp(object $notifiable): string
    {
        return '*'.app(Brand::class)->appName.'*: '.$this->title."\n".$this->body."\n".url('/settings/security');
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return ['kind' => 'security', 'title' => $this->title, 'body' => $this->body, 'url' => '/settings/security'];
    }
}
