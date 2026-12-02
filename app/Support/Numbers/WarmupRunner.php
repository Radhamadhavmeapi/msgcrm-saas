<?php

namespace App\Support\Numbers;

use App\Models\Message;
use App\Models\WaNumber;
use App\Models\Warmup;
use App\Services\EngineException;
use App\Services\WhatsAppEngine;
use Illuminate\Support\Arr;

/**
 * One warm-up step (called every minute): during 9:00-21:00 IST, one of the warm-up's own
 * connected numbers sends a casual message to another of them, until today's target is met.
 * Only the workspace's own numbers are ever messaged.
 */
class WarmupRunner
{
    public const LINES = [
        'Good morning! ☀️', 'Hi, how are you?', 'Did you see the new stock?', 'Call me when free 🙂', 'Thanks!', 'Okay, noted 👍',
        'Namaste 🙏', 'Kaise ho?', 'Lunch ho gaya?', 'Aaj ka plan kya hai?', 'Sure, will check and revert.', 'Have a great day!',
        'Meeting at 4?', 'Sending the details shortly.', 'Haan theek hai', 'Perfect 👌', 'Can you share the photo?', 'Reached?',
    ];

    public function __construct(private readonly WhatsAppEngine $engine) {}

    public function step(Warmup $w): void
    {
        $now = now('Asia/Kolkata');

        if ($w->day() > $w->days) {
            $w->forceFill(['status' => 'completed'])->save();

            return;
        }
        if ($w->last_day?->toDateString() !== $now->toDateString()) {
            $w->forceFill(['last_day' => $now->toDateString(), 'sent_today' => 0])->save();
        }
        if ((int) $now->format('G') < 9 || (int) $now->format('G') >= 21 || ($w->next_at && $w->next_at->isFuture())) {
            return;
        }

        $numbers = WaNumber::whereIn('id', $w->number_ids)->where('status', 'connected')->whereNull('sending_paused_at')->whereNotNull('phone')->get();
        if ($numbers->count() < 2 || $w->sent_today >= $w->targetPerNumber() * $numbers->count()) {
            return;
        }

        [$from, $to] = Arr::random($numbers->all(), 2);

        try {
            $id = $this->engine->sendText($from, $to->phone, Arr::random(self::LINES));
            Message::create(['wa_number_id' => $from->id, 'direction' => 'out', 'type' => 'text', 'body' => '[warm-up]', 'wa_message_id' => $id, 'remote_phone' => $to->phone, 'status' => 'sent', 'source' => 'warmup', 'sent_at' => now()]);
            $w->forceFill(['sent_today' => $w->sent_today + 1, 'sent_total' => $w->sent_total + 1])->save();
        } catch (EngineException) {
            // Try again next round.
        }

        // Spread today's remaining sends over the hours left, with jitter.
        $left = max(1, $w->targetPerNumber() * $numbers->count() - $w->sent_today);
        $minutesLeft = max(10, (21 - (int) $now->format('G')) * 60 - (int) $now->format('i'));
        $w->forceFill(['next_at' => now()->addSeconds((int) (60 * $minutesLeft / $left * (0.6 + mt_rand() / mt_getrandmax() * 0.8)))])->save();
    }
}
