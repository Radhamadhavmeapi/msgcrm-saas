<?php

namespace App\Notifications\Channels;

use App\Models\WaNumber;
use App\Services\WhatsAppEngine;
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
            $this->engine->send($number, $to, ['type' => 'text', 'text' => $notification->toWhatsApp($notifiable)]);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
