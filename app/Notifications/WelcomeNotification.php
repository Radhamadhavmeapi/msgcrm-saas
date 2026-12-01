<?php

namespace App\Notifications;

use App\Support\Settings\MailTemplates;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class WelcomeNotification extends Notification
{
    public function __construct(public string $workspaceName) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return MailTemplates::message('welcome', [
            'name' => $notifiable->name,
            'email' => $notifiable->email,
            'workspace' => $this->workspaceName,
            'action_url' => url('/dashboard'),
        ]);
    }
}
