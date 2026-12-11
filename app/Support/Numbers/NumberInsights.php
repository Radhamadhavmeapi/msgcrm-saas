<?php

namespace App\Support\Numbers;

use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Flow;
use App\Models\Message;
use App\Models\WaChannel;
use App\Models\WaGroup;
use App\Models\WaNumber;
use App\Models\WaNumberEvent;
use App\Models\Warmup;
use App\Services\Campaigns\CampaignRunner;
use App\Support\NumberHealth;
use App\Support\Platform\DeployWindows;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Everything the number detail page shows, computed only from data we really record:
 * connection events (wa_number_events), messages, campaigns, conversations, groups, channels,
 * flows, warm-ups and audit entries. Nothing is estimated or invented; a value we cannot know is null.
 * Must run inside the number's workspace (tenant scope).
 */
class NumberInsights
{
    /** Reasons that are part of linking, not a dropped connection. */
    private const LINKING_REASONS = ['qr_timeout', 'pairing_timeout'];

    public function __construct(private readonly WaNumber $number, private readonly string $timezone = 'Asia/Kolkata') {}

    /** @return array<string, mixed> */
    public function all(): array
    {
        return [
            'identity' => $this->identity(),
            'connection' => $this->connection(),
            'health' => $this->health(),
            'capacity' => $this->capacity(),
            'daily' => $this->daily(),
            'bestHours' => $this->bestHours(),
            'activity' => $this->activity(),
            'risks' => $this->risks(),
        ];
    }

    /** @return array<string, mixed> */
    public function identity(): array
    {
        $p = $this->number->wa_profile ?? [];

        return [
            'profile_name' => $p['name'] ?? null,
            'about' => $p['about'] ?? null,
            'business' => $p['business'] ?? null,
            'category' => $p['category'] ?? null,
            'profile_fetched_at' => $p['fetched_at'] ?? null,
            'linked_since' => ($this->number->first_linked_at ?? $this->number->connected_at)?->toIso8601String(),
            'added_at' => $this->number->created_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public function connection(): array
    {
        $n = $this->number;
        $week = now()->subDays(7);
        $events = WaNumberEvent::where('wa_number_id', $n->id)->latest('id')->limit(40)->get();
        $weekEvents = WaNumberEvent::where('wa_number_id', $n->id)->where('created_at', '>=', $week)->get();
        // Planned engine restarts during deploys are not drops.
        $drops = $weekEvents->filter(fn (WaNumberEvent $e) => in_array($e->type, WaNumberEvent::DOWN, true) && ! in_array($e->reason, self::LINKING_REASONS, true) && ! DeployWindows::covers($e->created_at));
        $lastDown = DeployWindows::outside(WaNumberEvent::where('wa_number_id', $n->id)->whereIn('type', WaNumberEvent::DOWN)
            ->where(fn ($q) => $q->whereNull('reason')->orWhereNotIn('reason', self::LINKING_REASONS)))->latest('id')->first();

        return [
            'timeline' => $events->map(fn (WaNumberEvent $e) => ['type' => $e->type, 'reason' => $e->reason, 'at' => $e->created_at->toIso8601String()])->all(),
            'uptime_24h' => $this->uptime(now()->subDay()),
            'uptime_7d' => $this->uptime($week),
            'disconnects_week' => $drops->count(),
            'lost_week' => $drops->whereIn('type', ['disconnected', 'logged_out'])->count(),
            'last_disconnect' => $lastDown ? ['reason' => $lastDown->reason, 'at' => $lastDown->created_at->toIso8601String(), 'type' => $lastDown->type] : null,
            'session_started_at' => $n->isConnected() ? $n->connected_at?->toIso8601String() : null,
            'last_seen_at' => $n->last_seen_at?->toIso8601String(),
        ];
    }

    /**
     * Minimum downtime of one unplanned drop. A socket that "reconnects in 3 s" was usually not delivering for a while
     * before WhatsApp closed it, and messages in flight are late: a few seconds per drop would show 99.9% for a number
     * that dropped 25 times a day.
     */
    public const MIN_DROP_SECONDS = 120;

    /**
     * Share of time connected since $since, from recorded events. Time before the first thing we
     * know about is left out (tracked_from says where knowledge starts); null when we know nothing.
     *
     * @return array{pct: float, tracked_from: string, partial: bool}|null
     */
    public function uptime(CarbonInterface $since): ?array
    {
        $n = $this->number;
        $now = now();
        $before = WaNumberEvent::where('wa_number_id', $n->id)->where('created_at', '<', $since)->whereNotIn('type', ['paused', 'resumed'])->latest('id')->first();
        $events = WaNumberEvent::where('wa_number_id', $n->id)->where('created_at', '>=', $since)->whereNotIn('type', ['paused', 'resumed'])->orderBy('id')->get()
            // A drop during a planned deploy restart is not downtime: the number counts as up through it.
            ->reject(fn (WaNumberEvent $e) => in_array($e->type, WaNumberEvent::DOWN, true) && DeployWindows::covers($e->created_at))->values();
        if ($before && in_array($before->type, WaNumberEvent::DOWN, true) && DeployWindows::covers($before->created_at)) {
            $before->type = 'connected';
        }

        if ($before) {
            $from = Carbon::instance($since);
            $up = $before->type === 'connected';
        } elseif ($events->isNotEmpty()) {
            $from = Carbon::instance($events->first()->created_at);
            $up = false; // replaced by the first event below
        } elseif ($n->isConnected() && $n->connected_at) {
            $from = Carbon::instance($n->connected_at->greaterThan($since) ? $n->connected_at : $since);
            $up = true;
        } else {
            return null;
        }

        $upSeconds = 0;
        $shortfall = 0; // a drop counts as at least MIN_DROP_SECONDS down, however fast the socket came back
        $cursor = $from->copy();
        $downSince = $before && ! $up ? $from->copy() : null; // the first event replaces an unknown state: not a drop
        foreach ($events as $e) {
            if ($up) {
                $upSeconds += max(0, $cursor->diffInSeconds($e->created_at, false));
            }
            if (! $up && $e->type === 'connected' && $downSince) {
                $shortfall += max(0, self::MIN_DROP_SECONDS - $downSince->diffInSeconds($e->created_at, false));
            }
            $cursor = $e->created_at->copy();
            $wasUp = $up;
            $up = $e->type === 'connected';
            if ($wasUp && ! $up) {
                $downSince = $e->created_at->copy();
            }
        }
        if ($up) {
            $upSeconds += max(0, $cursor->diffInSeconds($now, false));
        }
        $upSeconds = max(0, $upSeconds - $shortfall);

        $total = max(1, $from->diffInSeconds($now, false));

        return ['pct' => round(min(100, 100 * $upSeconds / $total), 1), 'tracked_from' => $from->toIso8601String(), 'partial' => $from->greaterThan(Carbon::instance($since)->addMinute())];
    }

    /** @return array<string, mixed> */
    public function health(): array
    {
        $n = $this->number;
        $week = now()->subDays(7);
        $s = Message::where('wa_number_id', $n->id)->where('created_at', '>=', $week)->where('source', '!=', 'warmup')
            ->selectRaw("sum(direction = 'out') as sent, sum(direction = 'out' and status = 'failed') as failed, sum(direction = 'in') as received")->first();
        $drops = DeployWindows::outside(AuditLog::where('action', 'number.disconnected')->where('subject_type', 'WaNumber')->where('subject_id', $n->id)->where('created_at', '>=', $week))->count();

        return NumberHealth::factors($n->status, $drops, (int) ($s->sent ?? 0), (int) ($s->failed ?? 0), (int) ($s->received ?? 0));
    }

    /** @return array<string, mixed> */
    public function capacity(): array
    {
        $n = $this->number;
        $out = fn ($since) => Message::where('wa_number_id', $n->id)->where('direction', 'out')->where('created_at', '>=', $since)->count();
        $hour = $out(now()->subHour());
        $today = $out(now()->startOfDay());

        $campaignIds = $this->campaignsUsing()->whereIn('status', ['running', 'scheduled', 'paused'])->pluck('id');
        $queued = $campaignIds->isEmpty() ? 0 : CampaignRecipient::whereIn('campaign_id', $campaignIds)->whereIn('status', ['pending', 'waiting'])
            ->where(fn ($q) => $q->whereNull('wa_number_id')->orWhere('wa_number_id', $n->id))->count();

        $next = null;
        $nextReason = null;
        if ($n->sendingPaused()) {
            $nextReason = 'paused';
        } elseif (! $n->isConnected()) {
            $nextReason = 'not_connected';
        } elseif ($n->daily_cap && $today >= $n->daily_cap) {
            $next = now()->addDay()->startOfDay();
            $nextReason = 'daily_cap';
        } elseif ($n->hourly_cap && $hour >= $n->hourly_cap) {
            $oldest = Message::where('wa_number_id', $n->id)->where('direction', 'out')->where('created_at', '>=', now()->subHour())->min('created_at');
            $next = $oldest ? Carbon::parse($oldest)->addHour() : now()->addMinutes(5);
            $nextReason = 'hourly_cap';
        } else {
            $ready = (int) Cache::get(CampaignRunner::numberKey($n->id), 0);
            $next = $ready > now()->getTimestamp() ? Carbon::createFromTimestamp($ready) : now();
            $nextReason = $ready > now()->getTimestamp() ? 'gap' : 'ready';
        }

        $warm = Warmup::whereIn('status', ['active', 'paused'])->get()->first(fn (Warmup $w) => in_array($n->id, array_map('intval', $w->number_ids ?? []), true));

        return [
            'hour' => ['used' => $hour, 'cap' => $n->hourly_cap],
            'day' => ['used' => $today, 'cap' => $n->daily_cap],
            'queued' => $queued,
            'next_slot' => $next?->toIso8601String(),
            'next_reason' => $nextReason,
            'paused_at' => $n->sending_paused_at?->toIso8601String(),
            'warmup' => $warm ? ['id' => $warm->id, 'status' => $warm->status, 'day' => $warm->day(), 'days' => $warm->days, 'target' => $warm->targetPerNumber() * max(1, count($warm->number_ids ?? [])), 'sent_today' => $warm->sent_today, 'sent_total' => $warm->sent_total] : null,
        ];
    }

    /**
     * Last 7 days in the workspace time zone: sent, delivered %, read %, replies, failed.
     * Warm-up traffic is left out.
     *
     * @return list<array{date: string, sent: int, delivered_pct: ?float, read_pct: ?float, replies: int, failed: int}>
     */
    public function daily(): array
    {
        $tz = $this->timezone;
        $start = CarbonImmutable::now($tz)->startOfDay()->subDays(6);
        $rows = Message::where('wa_number_id', $this->number->id)->where('created_at', '>=', $start->utc())->where('source', '!=', 'warmup')
            ->selectRaw(self::local('created_at', 'day', $start->utcOffset()).' as d')
            ->selectRaw("sum(direction = 'out') as sent, sum(direction = 'out' and status in ('delivered','read')) as delivered, sum(direction = 'out' and status = 'read') as `read`, sum(direction = 'out' and status = 'failed') as failed, sum(direction = 'in') as replies")
            ->groupBy('d')->get()->keyBy('d');

        $out = [];
        for ($i = 0; $i < 7; $i++) {
            $d = $start->addDays($i)->toDateString();
            $r = $rows[$d] ?? null;
            $sent = (int) ($r->sent ?? 0);
            $ok = $sent - (int) ($r->failed ?? 0);
            $out[] = [
                'date' => $d,
                'sent' => $sent,
                'delivered_pct' => $ok > 0 ? round(100 * (int) $r->delivered / $ok, 1) : null,
                'read_pct' => $ok > 0 ? round(100 * (int) $r->read / $ok, 1) : null,
                'replies' => (int) ($r->replies ?? 0),
                'failed' => (int) ($r->failed ?? 0),
            ];
        }

        return $out;
    }

    /**
     * Hours of the day (workspace time zone) when people replied most, last 30 days.
     *
     * @return array{hours: list<int>, top: list<int>, total: int}
     */
    public function bestHours(): array
    {
        $rows = Message::where('wa_number_id', $this->number->id)->where('direction', 'in')->where('source', '!=', 'warmup')
            ->where('created_at', '>=', now()->subDays(30))
            ->selectRaw(self::local('created_at', 'hour', CarbonImmutable::now($this->timezone)->utcOffset()).' as h, count(*) as c')->groupBy('h')->pluck('c', 'h')
            ->mapWithKeys(fn ($c, $h) => [(int) $h => $c]);

        $hours = [];
        for ($h = 0; $h < 24; $h++) {
            $hours[] = (int) ($rows[$h] ?? 0);
        }
        $total = array_sum($hours);
        $top = $total >= 5 ? collect($hours)->filter()->sortDesc()->keys()->take(3)->sort()->values()->all() : [];

        return ['hours' => $hours, 'top' => $top, 'total' => $total];
    }

    /** @return array<string, mixed> */
    public function activity(): array
    {
        $n = $this->number;
        $campaigns = $this->campaignsUsing()->whereIn('status', ['running', 'scheduled', 'paused'])->latest('id')->limit(5)->get(['id', 'name', 'status', 'sent', 'total']);

        return [
            'campaigns' => $campaigns->map(fn (Campaign $c) => $c->only(['id', 'name', 'status', 'sent', 'total']))->all(),
            'campaigns_active' => $this->campaignsUsing()->whereIn('status', ['running', 'scheduled', 'paused'])->count(),
            'open_chats' => Conversation::where('wa_number_id', $n->id)->whereNull('resolved_at')->count(),
            'unread_chats' => Conversation::where('wa_number_id', $n->id)->where('unread_count', '>', 0)->count(),
            'groups' => WaGroup::where('wa_number_id', $n->id)->count(),
            'groups_admin' => WaGroup::where('wa_number_id', $n->id)->where('is_admin', true)->count(),
            'channels' => WaChannel::where('wa_number_id', $n->id)->count(),
            'flows' => Flow::where('status', 'active')->whereNotNull('published_graph')->get(['id', 'trigger'])
                ->filter(fn (Flow $f) => empty($f->trigger['number_ids']) || in_array($n->id, array_map('intval', $f->trigger['number_ids']), true))->count(),
        ];
    }

    /**
     * Warning signs, each from real counts. Thresholds match the platform's abuse flags where they overlap.
     *
     * @return list<array{key: string, level: string, value: int|float, detail: array<string, int|float>}>
     */
    public function risks(): array
    {
        $n = $this->number;
        $risks = [];
        $msgs = fn () => Message::where('wa_number_id', $n->id)->where('direction', 'out')->where('source', '!=', 'warmup');

        $today = $msgs()->where('created_at', '>=', now()->startOfDay())->count();
        $prior = $msgs()->whereBetween('created_at', [now()->startOfDay()->subDays(7), now()->startOfDay()])->count();
        $avg = $prior / 7;
        if ($today >= 50 && $today > 3 * max(1, $avg)) {
            $risks[] = ['key' => 'volume_spike', 'level' => $today > 5 * max(1, $avg) ? 'high' : 'medium', 'value' => $today, 'detail' => ['today' => $today, 'avg' => round($avg, 1)]];
        }

        // Opt-outs from people whose chat is on this number, last 7 days.
        $optOuts = Contact::whereNotNull('opted_out_at')->where('opted_out_at', '>=', now()->subDays(7))
            ->whereIn('id', Conversation::where('wa_number_id', $n->id)->whereNotNull('contact_id')->select('contact_id'))->count();
        $sentWeek = $msgs()->where('created_at', '>=', now()->subDays(7))->count();
        if ($optOuts >= 3 || ($sentWeek > 0 && $optOuts / $sentWeek >= 0.02 && $optOuts > 0)) {
            $risks[] = ['key' => 'opt_outs', 'level' => $optOuts >= 10 ? 'high' : 'medium', 'value' => $optOuts, 'detail' => ['sent' => $sentWeek]];
        }

        $blocks = AuditLog::where('action', 'number.blocked')->where('subject_type', 'WaNumber')->where('subject_id', $n->id)->where('created_at', '>=', now()->subDays(7))->count();
        if ($blocks > 0) {
            $risks[] = ['key' => 'blocks', 'level' => $blocks >= 5 ? 'high' : 'low', 'value' => $blocks, 'detail' => []];
        }

        $hour = $msgs()->where('created_at', '>=', now()->subHour())->count();
        if (($n->daily_cap && $today >= $n->daily_cap) || ($n->hourly_cap && $hour >= $n->hourly_cap)) {
            $risks[] = ['key' => 'cap_reached', 'level' => 'low', 'value' => $n->daily_cap && $today >= $n->daily_cap ? $today : $hour, 'detail' => ['daily' => (int) ($n->daily_cap && $today >= $n->daily_cap)]];
        }

        $failed = $msgs()->where('created_at', '>=', now()->subDays(7))->where('status', 'failed')->count();
        if ($sentWeek >= 20 && $failed / $sentWeek >= 0.1) {
            $risks[] = ['key' => 'failures', 'level' => $failed / $sentWeek >= 0.2 ? 'high' : 'medium', 'value' => round(100 * $failed / $sentWeek, 1), 'detail' => ['failed' => $failed]];
        }

        $drops = DeployWindows::outside(WaNumberEvent::where('wa_number_id', $n->id)->where('created_at', '>=', now()->subDays(7))->whereIn('type', ['disconnected', 'logged_out'])
            ->where(fn ($q) => $q->whereNull('reason')->orWhereNotIn('reason', [...self::LINKING_REASONS, 'admin_disconnect', 'user_logout'])))->count();
        if ($drops >= 2) {
            $risks[] = ['key' => 'disconnects', 'level' => $drops >= 4 ? 'high' : 'medium', 'value' => $drops, 'detail' => []];
        }

        return $risks;
    }

    /** Campaigns whose number list contains this number. */
    private function campaignsUsing(): Builder
    {
        return Campaign::query()->whereJsonContains('number_ids', $this->number->id);
    }

    /** SQL for the local day or hour of a UTC column, with a fixed offset in minutes (portable: MySQL + SQLite tests). */
    private static function local(string $col, string $part, int $minutes): string
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            return $part === 'day' ? "DATE({$col}, '{$minutes} minutes')" : "CAST(strftime('%H', {$col}, '{$minutes} minutes') AS INTEGER)";
        }

        return $part === 'day' ? "DATE(DATE_ADD({$col}, INTERVAL {$minutes} MINUTE))" : "HOUR(DATE_ADD({$col}, INTERVAL {$minutes} MINUTE))";
    }

    /**
     * Compact per-card figures for the numbers list (one query per kind for all numbers).
     *
     * @param  Collection<int, WaNumber>  $numbers
     * @return array<int, array{uptime_7d: ?float, disconnects_week: int, sent_hour: int}>
     */
    public static function forCards(Collection $numbers, string $timezone): array
    {
        $ids = $numbers->pluck('id')->all();
        if ($ids === []) {
            return [];
        }
        $drops = DeployWindows::outside(WaNumberEvent::whereIn('wa_number_id', $ids)->where('created_at', '>=', now()->subDays(7))->whereIn('type', WaNumberEvent::DOWN)
            ->where(fn ($q) => $q->whereNull('reason')->orWhereNotIn('reason', self::LINKING_REASONS)))
            ->selectRaw('wa_number_id, count(*) as c')->groupBy('wa_number_id')->pluck('c', 'wa_number_id');
        $hour = Message::whereIn('wa_number_id', $ids)->where('direction', 'out')->where('created_at', '>=', now()->subHour())
            ->selectRaw('wa_number_id, count(*) as c')->groupBy('wa_number_id')->pluck('c', 'wa_number_id');

        $out = [];
        foreach ($numbers as $n) {
            $out[$n->id] = [
                'uptime_7d' => (new self($n, $timezone))->uptime(now()->subDays(7))['pct'] ?? null,
                'disconnects_week' => (int) ($drops[$n->id] ?? 0),
                'sent_hour' => (int) ($hour[$n->id] ?? 0),
            ];
        }

        return $out;
    }
}
