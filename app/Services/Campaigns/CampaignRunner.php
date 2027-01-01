<?php

namespace App\Services\Campaigns;

use App\Events\CampaignUpdated;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\Contact;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\WaNumber;
use App\Services\EngineException;
use App\Services\WhatsAppEngine;
use App\Support\Inbox\Inbox;
use App\Support\Messaging\AttachmentError;
use App\Support\Messaging\OutboundPayload;
use App\Support\Notify;
use App\Support\Numbers\NumberSafety;
use App\Support\Time;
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
 * Safety (work order §0.9 + Number Safety Shield): opted-out contacts are skipped right before
 * sending; each recipient belongs to ONE number (sticky, set when the audience is built) and is
 * never moved to another; numbers keep random gaps (never faster than the admin's floor), warm-up
 * daily limits and hourly/daily caps; breaks after every batch; the admin's send window in the
 * workspace's time zone; the plan's monthly limit. A number that disconnects or breaks a safety
 * limit pauses the whole campaign.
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
            $c->forceFill(['status' => 'paused', 'status_reason' => match ($c->workspace->sendingBlock()) {
                'admin' => 'sending_suspended', 'unverified' => 'account_not_verified', default => 'plan_expired'
            }, 'tick_token' => null])->save();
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

        // Any number with a pause signal pauses the whole campaign: its load never moves to the others.
        $all = WaNumber::whereIn('id', $c->number_ids ?? [])->get();
        foreach ($all as $number) {
            if ($number->safety_paused_at || NumberSafety::check($number)) {
                return $this->safetyPause($c, $number, 'number_safety');
            }
            if (in_array($number->status, ['disconnected', 'logged_out'], true)) {
                return $this->safetyPause($c, $number, 'number_disconnected');
            }
        }

        $numbers = $all->filter(fn (WaNumber $n) => $n->status === 'connected' && ! $n->sending_paused_at);
        if ($numbers->isEmpty()) {
            $this->reason($c, 'waiting_for_number');

            return 60;
        }

        $waits = [];
        $limited = 0;
        $windowed = 0;
        foreach ($numbers as $number) {
            $readyAt = (int) Cache::get(self::numberKey($number->id), 0);
            if ($readyAt > now()->getTimestamp()) {
                $waits[] = $readyAt - now()->getTimestamp();

                continue;
            }
            // A number with its own sending hours waits outside them (the others carry on with their own recipients).
            $own = NumberSafety::numberOverrides($number);
            if (isset($own['window_start'], $own['window_end']) && ($w = self::waitFor($own['window_start'], $own['window_end'], Time::zone($c->workspace))) !== null) {
                $waits[] = $w;
                $windowed++;

                continue;
            }
            if (NumberSafety::remainingToday($number) <= 0) {
                $limited++;
                $waits[] = NumberSafety::secondsToTomorrow($number); // the rest waits for the next day

                continue;
            }
            if (($capWait = $this->capWait($c, $number)) !== null) {
                $waits[] = $capWait;

                continue;
            }

            // Skipped (opted out) or failed recipients do not use up the number's turn.
            $sentOne = false;
            for ($tries = 0; $tries < 25 && ! $sentOne; $tries++) {
                $recipient = $this->claim($c, $number);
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

            $p = self::pacing($c, $number);
            $gap = random_int($p['min_gap'], $p['max_gap']);
            Cache::put(self::numberKey($number->id), now()->getTimestamp() + $gap, 86400);
            $waits[] = $gap;

            $c->refresh();
            if ($p['batch'] > 0 && $c->sent_since_pause >= $p['batch'] && $p['break_max'] > 0) {
                $seconds = random_int($p['break_min'] * 60, $p['break_max'] * 60);
                $c->forceFill(['paused_until' => now()->addSeconds($seconds), 'sent_since_pause' => 0])->save();
                $this->broadcast($c, force: true);

                return $seconds;
            }
        }
        $this->reason($c, match (true) {
            $limited > 0 && $limited === $numbers->count() => 'daily_limit',
            $windowed > 0 && $limited + $windowed === $numbers->count() => 'outside_window',
            default => null,
        });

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

    /**
     * Pacing for one number in this campaign: the number's sending-safety settings (recommended,
     * or what the owner chose), and the campaign's own settings when they are slower.
     *
     * @return array{min_gap: int, max_gap: int, batch: int, break_min: int, break_max: int}
     */
    public static function pacing(Campaign $c, ?WaNumber $number = null): array
    {
        $e = $number ? NumberSafety::effective($number) : [...NumberSafety::recommended(), ...NumberSafety::workspaceOverrides($c->workspace)];
        $min = max((int) $e['gap_min'], (int) $c->setting('min_delay'));
        $max = max($min, (int) $e['gap_max'], (int) $c->setting('max_delay'));
        $safe = (int) $e['batch_size'];
        $own = (int) $c->setting('batch_size');
        $batch = $safe > 0 && $own > 0 ? min($safe, $own) : max($safe, $own);
        $breakMin = max((int) $e['break_min'], (int) $c->setting('batch_pause'));
        $breakMax = max($breakMin, (int) $e['break_max']);

        return ['min_gap' => $min, 'max_gap' => $max, 'batch' => $batch, 'break_min' => $breakMin, 'break_max' => $breakMax];
    }

    /** Pause the whole campaign because one of its numbers must stop; tell the customer once. */
    private function safetyPause(Campaign $c, WaNumber $number, string $reason): ?int
    {
        app(CampaignLifecycle::class)->pause($c, $reason);
        if ($reason === 'number_disconnected') {
            Notify::managers($c->workspace, 'campaign_paused', fn () => [
                __('Campaign paused: :name', ['name' => $c->name]),
                __(':number disconnected. Reconnect it, then press Resume. Its messages are not moved to other numbers.', ['number' => $number->name ?: $number->phone]),
            ], '/campaigns/'.$c->id);
        }

        return null;
    }

    /** Atomically take the next due recipient for this number (sticky: never another number's). */
    private function claim(Campaign $c, WaNumber $number): ?CampaignRecipient
    {
        for ($i = 0; $i < 5; $i++) {
            $r = CampaignRecipient::where('campaign_id', $c->id)->whereIn('status', ['pending', 'waiting'])
                // Campaigns started before sticky assignment have unassigned rows: the first number to take one keeps it.
                ->where(fn ($q) => $q->where('wa_number_id', $number->id)->orWhereNull('wa_number_id'))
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
        // Known not to be on WhatsApp (number check): skip, and count it against the list's quality.
        if ($contact?->on_whatsapp === false) {
            $remaining = $c->kind === 'drip' ? $this->stepsLeft($c, $r) : 1;
            $r->forceFill(['status' => 'skipped', 'error' => 'not_on_whatsapp', 'wa_number_id' => $number->id])->save();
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
        } catch (AttachmentError $e) {
            $this->fail($c, $r, $e->getMessage()); // never the text alone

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
            'media_id' => OutboundPayload::mediaId($payload),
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

        $media = OutboundPayload::required(! empty($c->content['media_id']) ? (int) $c->content['media_id'] : null);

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

    /**
     * The send window in the workspace's time zone: the workspace's sending hours (recommended
     * 09:00-20:00 unless the owner changed them), narrowed by the campaign's own window when it
     * fits inside. Equal start and end = any time.
     *
     * @return array{0: ?string, 1: ?string, 2: string}
     */
    public static function window(Campaign $c): array
    {
        $tz = Time::zone($c->workspace);
        $e = [...NumberSafety::recommended(), ...NumberSafety::workspaceOverrides($c->workspace)];
        [$start, $end] = [(string) $e['window_start'], (string) $e['window_end']];
        [$own0, $own1] = [$c->setting('window_start'), $c->setting('window_end')];
        if ($start === $end || ! $start || ! $end) {
            return [$own0, $own1, $tz];
        }
        if ($own0 && $own1 && $own0 < $own1 && max($start, $own0) < min($end, $own1)) {
            return [max($start, $own0), min($end, $own1), $tz];
        }

        return [$start, $end, $tz];
    }

    /**
     * Why a campaign is held and when it continues, for the campaign page banner (null = sending normally).
     *
     * @return array{reason: string, resume_at: ?string, action: ?string}|null
     */
    public static function hold(Campaign $c): ?array
    {
        if (! in_array($c->status, ['running', 'scheduled', 'paused'], true)) {
            return null;
        }
        if ($c->status === 'scheduled') {
            return ['reason' => 'scheduled', 'resume_at' => $c->scheduled_at?->toIso8601String(), 'action' => null];
        }
        if ($c->status === 'paused') {
            return ['reason' => $c->status_reason ?? 'paused_by_user', 'resume_at' => null, 'action' => match ($c->status_reason) {
                'number_safety' => 'resume', 'number_disconnected' => 'reconnect', 'plan_limit', 'plan_expired' => 'billing', default => 'resume',
            }];
        }
        if ($c->paused_until?->isFuture()) {
            return ['reason' => 'batch_pause', 'resume_at' => $c->paused_until->toIso8601String(), 'action' => null];
        }
        $at = fn (?int $s) => $s !== null ? now()->addSeconds($s)->toIso8601String() : null;

        return match ($c->status_reason) {
            'outside_window' => ['reason' => 'outside_window', 'resume_at' => $at(self::nextWindowWait($c)), 'action' => null],
            'daily_limit' => ['reason' => 'daily_limit', 'resume_at' => $at(self::nextWindowWait($c, tomorrow: true)), 'action' => null],
            'waiting_for_number' => ['reason' => 'waiting_for_number', 'resume_at' => null, 'action' => 'reconnect'],
            'throttled' => ['reason' => 'throttled', 'resume_at' => now()->addHour()->startOfHour()->toIso8601String(), 'action' => null],
            default => null,
        };
    }

    /** Seconds until sending can start: the window's next opening (from tomorrow for a daily limit). */
    private static function nextWindowWait(Campaign $c, bool $tomorrow = false): ?int
    {
        [$start, $end, $tz] = self::window($c);
        if (! $tomorrow) {
            return self::waitFor($start, $end, $tz);
        }
        $next = CarbonImmutable::now($tz)->addDay()->startOfDay();
        if ($start && $end && $start !== $end) {
            $next = $next->setTimeFromTimeString($start);
        }

        return (int) now()->diffInSeconds($next);
    }

    /** Seconds until the send window opens, or null when inside it (or no window). */
    private function windowWait(Campaign $c): ?int
    {
        [$start, $end, $tz] = self::window($c);

        return self::waitFor($start, $end, $tz);
    }

    /** Seconds until a start-end window (in the zone) opens; null inside it or for "any time". */
    public static function waitFor(?string $start, ?string $end, string $tz): ?int
    {
        if (! $start || ! $end || $start === $end) {
            return null;
        }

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
