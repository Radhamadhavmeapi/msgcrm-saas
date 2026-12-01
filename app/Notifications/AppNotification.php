<?php

namespace App\Notifications;

use App\Notifications\Channels\WhatsAppChannel;
use App\Support\Branding\Brand;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * In-app (always) + email / WhatsApp (per user preference) notification for an event kind:
 * campaign_completed, import_finished, … Title/body are already translated for the recipient.
 */
class AppNotification extends Notification
{
    use Queueable;

    public function __construct(public string $kind, public string $title, public string $body, public ?string $url = null) {}

    /** @return list<string|class-string> */
    public function via(object $notifiable): array
    {
        return array_values(array_filter([
            'database',
            method_exists($notifiable, 'wantsNotification') && $notifiable->wantsNotification($this->kind, 'email') ? 'mail' : null,
            method_exists($notifiable, 'wantsNotification') && $notifiable->wantsNotification($this->kind, 'whatsapp') ? WhatsAppChannel::class : null,
        ]));
    }

    public function toMail(object $notifiable): MailMessage
    {
        $m = (new MailMessage)->subject($this->title)->greeting($this->title)->line($this->body);

        return $this->url ? $m->action(__('Open'), url($this->url)) : $m;
    }

    public function toWhatsApp(object $notifiable): string
    {
        return '*'.app(Brand::class)->appName.'*: '.$this->title."\n".$this->body.($this->url ? "\n".url($this->url) : '');
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return ['kind' => $this->kind, 'title' => $this->title, 'body' => $this->body, 'url' => $this->url];
    }
}
