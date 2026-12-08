<?php

namespace App\Notifications;

use App\Models\WaNumber;
use App\Support\Settings\MailTemplates;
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
        return method_exists($notifiable, 'notificationChannels') ? $notifiable->notificationChannels('number_disconnected') : ['mail'];
    }

    private function label(): string
    {
        return $this->number->name ?: ($this->number->phone ? '+'.$this->number->phone : '#'.$this->number->id);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return MailTemplates::message('number_disconnected', [
            'number' => $this->label(),
            'workspace' => $this->number->workspace?->name,
            'reason' => $this->reason,
            'action_url' => url('/numbers/'.$this->number->id),
        ]);
    }

    public function toWhatsApp(object $notifiable): string
    {
        return __('Number :number disconnected', ['number' => $this->label()]).' — '.url('/numbers/'.$this->number->id);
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
