<?php

namespace App\Notifications;

use App\Models\WaNumber;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class NumberDisconnectedNotification extends Notification
{
    public function __construct(
        public WaNumber $number,
        public string $reason,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    private function label(): string
    {
        return $this->number->name ?: ($this->number->phone ? '+'.$this->number->phone : '#'.$this->number->id);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('WhatsApp number :number disconnected', ['number' => $this->label()]))
            ->line(__('We could not keep :number connected and stopped retrying.', ['number' => $this->label()]))
            ->line(__('Open Numbers and reconnect it. Campaigns using it are paused until then.'))
            ->action(__('Open Numbers'), url('/numbers/'.$this->number->id));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => __('Number :number disconnected', ['number' => $this->label()]),
            'body' => __('Reconnect it from the Numbers page.'),
            'url' => '/numbers/'.$this->number->id,
            'reason' => $this->reason,
        ];
    }
}
