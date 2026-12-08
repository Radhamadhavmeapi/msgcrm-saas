<?php

namespace App\Notifications\Channels;

use App\Services\WhatsAppEngine;
use App\Support\Inbox\Inbox;
use App\Support\Phone;
use App\Support\Platform\PlatformWhatsApp;
use Illuminate\Notifications\Notification;
use Throwable;

/**
 * Optional WhatsApp copy of a notification, sent from the Platform WhatsApp number
 * (Admin → System → Admin alerts → Senders; its fallback while it is down) to the user's own phone.
 */
class WhatsAppChannel
{
    public function __construct(private WhatsAppEngine $engine) {}

    public function send(object $notifiable, Notification $notification): void
    {
        $to = Phone::normalize($notifiable->phone ?? null);
        $number = PlatformWhatsApp::active(); // the Platform WhatsApp number or its fallback; none = in-app/e-mail only
        if (! $to || ! $number || ! method_exists($notification, 'toWhatsApp') || PlatformWhatsApp::isSenderPhone($to)) {
            return;
        }
        if (method_exists($notifiable, 'whatsappAllowance') && ! $notifiable->whatsappAllowance()) {
            return; // max 3 a day per user: the rest goes in-app + e-mail (User::notificationChannels)
        }
        try {
            $payload = ['type' => 'text', 'text' => $notification->toWhatsApp($notifiable)];
            $waId = $this->engine->send($number, $to, $payload);
            Inbox::record($number, $to, $payload, $waId, 'notification');
            if (method_exists($notifiable, 'countWhatsappNotice')) {
                $notifiable->countWhatsappNotice();
            }
        } catch (Throwable $e) {
            report($e);
        }
    }
}
