<?php

namespace App\Notifications;

use App\Models\SupportTicket;
use App\Notifications\Channels\WhatsAppChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Every support reply and status change: in-app, email and WhatsApp (from the Platform number) to the customer. */
class SupportUpdateNotification extends Notification
{
    use Queueable;

    public function __construct(public SupportTicket $ticket, public string $title, public string $body) {}

    public function via(object $notifiable): array
    {
        return array_values(array_filter(['database', $notifiable->email ? 'mail' : null, $notifiable->phone ? WhatsAppChannel::class : null]));
    }

    public function toArray(object $notifiable): array
    {
        return ['kind' => 'support', 'title' => $this->title, 'body' => mb_substr($this->body, 0, 300), 'url' => "/support/{$this->ticket->id}"];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject($this->title.' ['.$this->ticket->reference().']')->greeting($this->title)->line($this->body)->action(__('Open the ticket'), url("/support/{$this->ticket->id}"));
    }

    public function toWhatsApp(object $notifiable): string
    {
        return "*{$this->title}* ({$this->ticket->reference()})\n\n".mb_substr($this->body, 0, 700)."\n\n".__('Open the ticket').': '.url("/support/{$this->ticket->id}");
    }
}
