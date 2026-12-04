<?php

namespace App\Notifications\Channels;

use App\Models\WaNumber;
use App\Services\WhatsAppEngine;
use App\Support\Inbox\Inbox;
use App\Support\Phone;
use App\Support\Settings\Settings;
use Illuminate\Notifications\Notification;
use Throwable;

/**
 * Optional WhatsApp copy of a notification, sent from the platform notification number
 * (Admin → Settings → Payments → "WhatsApp number ID for reminders") to the user's own phone.
 */
class WhatsAppChannel
{
    public function __construct(private WhatsAppEngine $engine) {}

    public function send(object $notifiable, Notification $notification): void
    {
        $id = Settings::get('billing.reminder_number_id');
        $to = Phone::normalize($notifiable->phone ?? null);
        if (! $id || ! $to || ! method_exists($notification, 'toWhatsApp')) {
            return;
        }
        $number = WaNumber::withoutGlobalScopes()->find($id);
        if ($number?->status !== 'connected') {
            return;
        }
        try {
            $payload = ['type' => 'text', 'text' => $notification->toWhatsApp($notifiable)];
            $waId = $this->engine->send($number, $to, $payload);
            Inbox::record($number, $to, $payload, $waId, 'notification');
        } catch (Throwable $e) {
            report($e);
        }
    }
}
