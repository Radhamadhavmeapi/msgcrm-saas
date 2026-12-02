<?php

namespace App\Services\Campaigns;

use App\Events\CampaignUpdated;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\Contact;
use App\Models\Media;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\WaNumber;
use App\Services\EngineException;
use App\Services\WhatsAppEngine;
use App\Support\Inbox\Inbox;
use App\Support\Messaging\OutboundPayload;
use App\Support\Notify;
use App\Support\Usage;
use App\Support\Webhooks\Webhooks;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * One "tick" of a running campaign: every connected campaign number that is ready (its random
 * delay has passed and it is under its caps) sends one message. Returns how many seconds until the
 * next tick, or null when the campaign should stop ticking.
 *
 * Safety (work order §0.9): opted-out contacts are skipped right before sending, numbers keep
 * random gaps between messages (shared across campaigns), hourly/daily caps per number, batch
 * pauses, a send window, and the plan's monthly message limit. A disconnected number simply stops
 * taking messages; the others carry on (failover).
 */
class CampaignRunner
{
    public function __construct(private readonly WhatsAppEngine $engine) {}

    public static function numberKey(int $numberId): string
    {
        return "number-next-send:{$numberId}";
    }

    public function tick(Campaign $c): ?int
    {
        if ($c->status === 'scheduled' && (! $c->scheduled_at || ! $c->scheduled_at->isFuture())) {
            $c->forceFill(['status' => 'running', 'started_at' => $c->started_at ?? now()])->save();
        }

        if ($c->status !== 'running') {
            return null;
        }

        if ($c->paused_until?->isFuture()) {
            return max(1, (int) ceil(now()->diffInSeconds($c->paused_until)));
        }

        if (($wait = $this->windowWait($c)) !== null) {
            $this->reason($c, 'outside_window');

            return $wait;
        }

        if ($c->workspace->sendingPaused()) {
            $c->forceFill(['status' => 'paused', 'status_reason' => $c->workspace->sendingBlock() === 'admin' ? 'sending_suspended' : 'plan_expired', 'tick_token' => null])->save();
            $this->broadcast($c, force: true);

            return null;
        }

        // Platform throttle (abuse protection): wait for the next hour instead of failing.
        if ($c->workspace->throttled()) {
            $this->reason($c, 'throttled');

            return 300;
        }

        $limit = $c->workspace->planLimits()['max_messages_month'] ?? null;
        if ($limit !== null && Usage::for($c->workspace)['messages'] >= $limit) {
            $c->forceFill(['status' => 'paused', 'status_reason' => 'plan_limit', 'tick_token' => null])->save();
            $this->broadcast($c, force: true);

            return null;
        }

        $numbers = WaNumber::whereIn('id', $c->number_ids ?? [])->where('status', 'connected')->whereNull('sending_paused_at')->get();
        if ($numbers->isEmpty()) {
            $this->reason($c, 'waiting_for_number');

            return 60;
        }
        $this->reason($c, null);

        $waits = [];
        foreach ($numbers as $number) {
            $readyAt = (int) Cache::get(self::numberKey($number->id), 0);
            if ($readyAt > now()->getTimestamp()) {
                $waits[] = $readyAt - now()->getTimestamp();

                continue;
            }
            if (($capWait = $this->capWait($c, $number)) !== null) {
                $waits[] = $capWait;

                continue;
            }

            // Skipped (opted out) or failed recipients do not use up the number's turn.
            $sentOne = false;
            for ($tries = 0; $tries < 25 && ! $sentOne; $tries++) {
                $recipient = $this->claim($c);
                if (! $recipient) {
                    break;
                }
                $result = $this->send($c, $number, $recipient);
                if ($result === null) {
                    break; // number unavailable right now
                }
                $sentOne = $result;
            }
            if (! $sentOne) {
                continue;
            }

            $gap = random_int((int) $c->setting('min_delay'), max((int) $c->setting('min_delay'), (int) $c->setting('max_delay')));
            Cache::put(self::numberKey($number->id), now()->getTimestamp() + $gap, 86400);
            $waits[] = $gap;

            $c->refresh();
            $batch = (int) $c->setting('batch_size');
            if ($batch > 0 && $c->sent_since_pause >= $batch && (int) $c->setting('batch_pause') > 0) {
                $c->forceFill(['paused_until' => now()->addMinutes((int) $c->setting('batch_pause')), 'sent_since_pause' => 0])->save();
                $this->broadcast($c, force: true);

                return (int) $c->setting('batch_pause') * 60;
            }
        }

        $this->broadcast($c);

        $open = CampaignRecipient::where('campaign_id', $c->id)->whereIn('status', ['pending', 'sending', 'waiting']);
        if (! (clone $open)->exists()) {
            $c->forceFill(['status' => 'completed', 'completed_at' => now(), 'tick_token' => null, 'status_reason' => null])->save();
            $c->recount();
            $this->broadcast($c, force: true);
            Webhooks::dispatch($c->workspace_id, 'campaign.completed', $c->fresh()->toCard());
            if (in_array($c->kind, ['bulk', 'quick'], true)) {
                Notify::managers($c->workspace, 'campaign_completed', fn () => [
                    __('Campaign finished: :name', ['name' => $c->name]),
                    __(':sent sent, :delivered delivered, :replied replied, :failed failed.', ['sent' => $c->sent, 'delivered' => $c->delivered, 'replied' => $c->replied, 'failed' => $c->failed]),
                ], '/campaigns/'.$c->id);
            }

            return null;
        }

        // Drip: nothing due yet -> wake up when the next follow-up is due.
        if (! (clone $open)->where(fn ($q) => $q->whereNull('next_at')->orWhere('next_at', '<=', now()))->exists()) {
            $due = (clone $open)->min('next_at');

            return $due ? max(1, min(3600, (int) now()->diffInSeconds($due))) : 60;
        }

        return max(1, min($waits ?: [5]));
    }

    /** Atomically take the next due recipient. */
    private function claim(Campaign $c): ?CampaignRecipient
    {
        for ($i = 0; $i < 5; $i++) {
            $r = CampaignRecipient::where('campaign_id', $c->id)->whereIn('status', ['pending', 'waiting'])
                ->where(fn ($q) => $q->whereNull('next_at')->orWhere('next_at', '<=', now()))
                ->orderBy('next_at')->orderBy('id')->first();
            if (! $r) {
                return null;
            }
            if (CampaignRecipient::whereKey($r->id)->where('status', $r->status)->update(['status' => 'sending']) === 1) {
                return $r->fresh();
            }
        }

        return null;
    }

    /** @return bool|null true = sent, false = skipped/failed (try the next recipient), null = number unavailable */
    private function send(Campaign $c, WaNumber $number, CampaignRecipient $r): ?bool
    {
        $contact = $r->contact_id ? Contact::withTrashed()->find($r->contact_id) : Contact::where('phone', $r->phone)->first();

        // Last-moment opt-out check: never message someone who opted out, even mid-campaign.
        if ($contact?->opted_out_at || ($contact === null && Contact::where('phone', $r->phone)->whereNotNull('opted_out_at')->exists())) {
            $remaining = $c->kind === 'drip' ? $this->stepsLeft($c, $r) : 1;
            $r->forceFill(['status' => 'skipped', 'error' => 'opted_out'])->save();
            Campaign::whereKey($c->id)->update(['skipped' => DB::raw('skipped + 1'), 'total' => DB::raw('total - '.($remaining - 1))]);

            return false;
        }

        try {
            $payload = $this->payload($c, $r, $contact, $number);
            $waId = $this->engine->send($number, $r->phone, $payload);
        } catch (EngineException $e) {
            if (in_array($e->getCode(), [409, 503], true)) {
                // Number dropped or engine restarting: hand the message back for another number.
                $r->forceFill(['status' => $r->step > 0 ? 'waiting' : 'pending'])->save();
                Cache::put(self::numberKey($number->id), now()->getTimestamp() + 30, 86400);

                return null;
            }
            $this->fail($c, $r, $e->getMessage());

            return false;
        } catch (Throwable $e) {
            report($e);
            $this->fail($c, $r, 'build_failed');

            return false;
        }

        $message = Message::create([
            'wa_number_id' => $number->id,
            'contact_id' => $contact?->id,
            'campaign_id' => $c->id,
            'direction' => 'out',
            'type' => $payload['type'],
            'body' => mb_substr(OutboundPayload::summary($payload), 0, 4096),
            'wa_message_id' => $waId,
            'remote_phone' => $r->phone,
            'status' => 'sent',
            'source' => $c->kind === 'quick' ? 'quick_send' : 'campaign',
            'sent_at' => now(),
        ]);
        $contact?->forceFill(['last_message_at' => now()])->saveQuietly();
        Inbox::outgoing($message);

        $nextStep = $c->kind === 'drip' ? $c->steps()->where('position', $r->step + 1)->first() : null;
        $r->forceFill([
            'status' => $nextStep ? 'waiting' : 'sent',
            'step' => $nextStep ? $r->step + 1 : $r->step,
            'next_at' => $nextStep ? now()->addMinutes($nextStep->delay_minutes) : null,
            'wa_number_id' => $number->id,
            'message_id' => $message->id,
            'sent_at' => $r->sent_at ?? now(),
            'error' => null,
        ])->save();
        Campaign::whereKey($c->id)->update(['sent' => DB::raw('sent + 1'), 'sent_since_pause' => DB::raw('sent_since_pause + 1')]);

        return true;
    }

    /** @return array<string, mixed> */
    private function payload(Campaign $c, CampaignRecipient $r, ?Contact $contact, ?WaNumber $number = null): array
    {
        // Campaign-level variables ({{coupon_code}}, {{offer_end_date}}) and the sending number.
        $context = ['number' => $number, 'campaign' => array_intersect_key($c->settings ?? [], array_flip(['coupon_code', 'offer_end_date']))];
        $step = $c->kind === 'drip' && $r->step > 0 ? $c->steps()->where('position', $r->step)->first(['template_id', 'text']) : null;
        if ($step && ! $step->template_id && filled($step->text)) {
            return OutboundPayload::text((string) $step->text, $contact, null, $context);
        }
        $templateId = $step
            ? $step->template_id
            : (collect($c->variants ?? [])->firstWhere('key', $r->variant)['template_id'] ?? $c->template_id);

        if ($templateId) {
            return OutboundPayload::fromTemplate(MessageTemplate::withTrashed()->with('media')->findOrFail($templateId), $contact, [], $context);
        }

        $media = ! empty($c->content['media_id']) ? Media::find($c->content['media_id']) : null;

        return OutboundPayload::text((string) ($c->content['text'] ?? ''), $contact, $media, $context);
    }

    private function fail(Campaign $c, CampaignRecipient $r, string $error): void
    {
        $remaining = $c->kind === 'drip' ? $this->stepsLeft($c, $r) : 1;
        $r->forceFill(['status' => 'failed', 'error' => mb_substr($error, 0, 120)])->save();
        Campaign::whereKey($c->id)->update(['failed' => DB::raw('failed + 1'), 'total' => DB::raw('total - '.($remaining - 1))]);
    }

    private function stepsLeft(Campaign $c, CampaignRecipient $r): int
    {
        return max(1, 1 + $c->steps()->count() - $r->step);
    }

    /** Seconds until this number is under its hourly/daily caps again, or null if it may send. */
    private function capWait(Campaign $c, WaNumber $number): ?int
    {
        $hourly = array_filter([$number->hourly_cap, $c->setting('per_number_hourly')]);
        $daily = array_filter([$number->daily_cap, $c->setting('per_number_daily')]);
        $out = fn ($since) => Message::where('wa_number_id', $number->id)->where('direction', 'out')->where('created_at', '>=', $since)->count();

        if ($hourly && $out(now()->subHour()) >= min($hourly)) {
            return 300;
        }
        if ($daily && $out(now()->startOfDay()) >= min($daily)) {
            return (int) now()->diffInSeconds(now()->addDay()->startOfDay()) + 5;
        }

        return null;
    }

    /** Seconds until the send window opens, or null when inside it (or no window). */
    private function windowWait(Campaign $c): ?int
    {
        [$start, $end] = [$c->setting('window_start'), $c->setting('window_end')];
        if (! $start || ! $end) {
            return null;
        }

        $tz = $c->setting('timezone') ?: 'Asia/Kolkata';
        $now = CarbonImmutable::now($tz);
        $open = $now->setTimeFromTimeString($start);
        $close = $now->setTimeFromTimeString($end);

        if ($close <= $open) { // overnight window, e.g. 20:00-02:00
            if ($now >= $open || $now < $close) {
                return null;
            }

            return (int) $now->diffInSeconds($open) + 1;
        }
        if ($now >= $open && $now < $close) {
            return null;
        }

        return (int) $now->diffInSeconds($now < $open ? $open : $open->addDay()) + 1;
    }

    private function reason(Campaign $c, ?string $reason): void
    {
        if ($c->status_reason !== $reason) {
            $c->forceFill(['status_reason' => $reason])->save();
            $this->broadcast($c, force: true);
        }
    }

    public function broadcast(Campaign $c, bool $force = false): void
    {
        if ($force || Cache::add('campaign-broadcast:'.$c->id, 1, 1)) {
            try {
                CampaignUpdated::dispatch($c->fresh());
            } catch (Throwable) {
                // Live updates are best effort (the page also polls).
            }
        }
    }
}
