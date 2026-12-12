<?php

namespace App\Support\Alerts;

use App\Models\PlatformAlert;
use App\Models\RemoteBackupRun;
use App\Models\WaNumber;
use App\Models\WaNumberEvent;
use App\Services\WhatsAppEngine;
use App\Support\Admin\AbuseSignals;
use App\Support\Admin\Backups;
use App\Support\AdminAlerts\AdminAlerts;
use App\Support\Backups\RemoteBackup;
use App\Support\Branding\SslChecker;
use App\Support\Platform\DeployWindows;
use App\Support\Platform\EngineRestarts;
use App\Support\Platform\PlatformWhatsApp;
use App\Support\Settings\Settings;
use App\Support\Time;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Throwable;

/**
 * Platform checks run every minute by `platform:watchdog`. Each check returns the problems it sees
 * right now as [key => [level, title, detail]]; AlertDispatcher turns changes into notifications
 * (first time, reminders, resolved). A check that cannot run reports nothing rather than guessing.
 *
 * It cannot report its own server being down (no cron, no mail): docs/MONITORING.md sets up a free
 * external monitor for that.
 */
class Watchdog
{
    /** Reasons that end a connection on purpose (not an outage). */
    public const INTENTIONAL = ['qr_timeout', 'pairing_timeout', 'admin_disconnect', 'user_logout'];

    /** Checks needing two failing runs in a row before anyone is told (avoid alerting on a blip). */
    public const CONFIRM_TWICE = ['site_down', 'engine_down', 'queue_stuck', 'memory', 'reverb_down'];

    /** The only problems that reach the master admin (Command centre banners, WhatsApp / e-mail); the Platform sender's number_down too. */
    public const FOR_ADMIN = ['site_down', 'engine_down', 'queue_stuck', 'reverb_down', 'numbers_mass_drop', 'engine_restart', 'disk', 'memory', 'deploy_failed',
        'backup_local', 'backup_remote_failed', 'backup_remote_stale', 'ssl', 'failed_jobs', 'abuse', 'number_silent'];

    /** Alerts sent only if the problem is still there this long after it was first seen (shorter incidents are only logged). */
    public const SETTLE_MINUTES = 5;

    /** Problems that wait SETTLE_MINUTES before anyone is told, send no reminders, and must be gone that long before "✅". */
    public const SETTLE = ['number_silent'];

    /** SSL: alert this many days before a certificate expires (or the setting, if larger). */
    public const SSL_DAYS = 14;

    /** Failed jobs: more than this many in the last hour. */
    public const FAILED_JOBS_HOUR = 20;

    /** Many numbers: alert only when this many are still disconnected ... */
    public const MASS_DROP_NUMBERS = 3;

    /** ... this many minutes after they dropped (a WhatsApp-side blip that reconnects in seconds is only logged). */
    public const MASS_DROP_MINUTES = 5;

    /** @var array<string, mixed>|false|null engine /health of this run (false = failed) */
    private array|false|null $health = null;

    public function __construct(private readonly WhatsAppEngine $engine) {}

    /** One /health call per run, shared by engine() and engineRestart(). */
    private function health(): array
    {
        if ($this->health === null) {
            try {
                $this->health = (array) $this->engine->health();
            } catch (Throwable $e) {
                $this->health = false;

                throw $e;
            }
        }
        if ($this->health === false) {
            throw new \RuntimeException('engine health unavailable');
        }

        return $this->health;
    }

    /** @return array<string, array{level: string, title: string, detail: ?string}> */
    public function run(): array
    {
        $problems = [];
        foreach (['sites', 'engine', 'queue', 'reverb', 'deployFailed', 'abuse', 'failedJobs', 'disk', 'memory', 'numbers', 'senderHealth', 'massDrop', 'engineRestart', 'backups', 'ssl'] as $check) {
            try {
                $problems += $this->{$check}();
            } catch (Throwable $e) {
                report($e); // a broken check must never stop the others
            }
        }

        return $problems;
    }

    /** Our own sites, through nginx on this server (like deploy.sh) so DNS hiccups elsewhere don't count. */
    public function sites(): array
    {
        $out = [];
        foreach (array_filter([config('msgsaas.platform_host'), config('msgsaas.api_host')]) as $host) {
            $error = null;
            try {
                $r = Http::timeout(10)->withOptions(['curl' => [CURLOPT_RESOLVE => ["{$host}:443:127.0.0.1"]]])->get("https://{$host}/up");
                if (! $r->successful()) {
                    $error = 'HTTP '.$r->status();
                }
            } catch (Throwable $e) {
                $error = mb_substr($e->getMessage(), 0, 160);
            }
            if ($error) {
                $out["site_down:{$host}"] = ['level' => 'critical', 'title' => "{$host} is down", 'detail' => "https://{$host}/up failed: {$error}"];
            }
        }

        return $out;
    }

    public function engine(): array
    {
        if (EngineRestarts::deployInProgress()) {
            return []; // planned restart: the engine is briefly down on purpose
        }
        try {
            $h = $this->health();
            if (! empty($h['ok'])) {
                return [];
            }
            $why = 'unhealthy response';
        } catch (Throwable $e) {
            $why = mb_substr($e->getMessage(), 0, 160);
        }

        return ['engine_down' => ['level' => 'critical', 'title' => 'WhatsApp engine is down', 'detail' => "Engine health check failed ({$why}). No messages are sent or received until it is back."]];
    }

    /** Abuse / spam signals on a workspace: a Command centre banner (the WhatsApp / e-mail alert is PlatformEvents' "abuse"). */
    public function abuse(): array
    {
        $out = [];
        foreach (AbuseSignals::flagged() as $r) {
            $out['abuse:'.$r['workspace']['id']] = ['level' => 'critical', 'title' => 'Abuse / spam signals: '.$r['workspace']['name'],
                'detail' => sprintf('%s · %d sent, %s%% failed, %d opt-outs in 24 h. Review in Admin → Abuse.', implode(', ', $r['signals']), $r['sent'], $r['failure_rate'], $r['optouts'])];
        }

        return $out;
    }

    /** Reverb (live updates) accepts connections on its port. */
    public function reverb(): array
    {
        $port = (int) config('reverb.servers.reverb.port', 8080);
        $s = @fsockopen('127.0.0.1', $port, $errno, $err, 3);
        if ($s) {
            fclose($s);

            return [];
        }

        return ['reverb_down' => ['level' => 'critical', 'title' => 'Reverb (live updates) is down', 'detail' => "Nothing answers on port {$port} ({$err}). Inbox and campaign pages stop updating live. Check: pm2 status."]];
    }

    /** The last deploy failed (deploy.sh writes storage/app/deploy-failed.json; a successful deploy removes it). */
    public function deployFailed(?string $file = null): array
    {
        $file ??= storage_path('app/deploy-failed.json');
        if (! is_file($file)) {
            return [];
        }
        $d = json_decode((string) file_get_contents($file), true) ?: [];

        return ['deploy_failed' => ['level' => 'critical', 'title' => 'Deploy failed', 'detail' => mb_substr((string) ($d['reason'] ?? 'see ~/logs'), 0, 300).(isset($d['at']) ? ' ('.Time::admin(CarbonImmutable::parse($d['at']), true).')' : '').'. The live site still runs the previous version.']];
    }

    /** Jobs waiting longer than 10 minutes (Horizon stamps pushedAt on every job). */
    public function queue(): array
    {
        $limit = max(1, (int) Settings::get('alerts.queue_stuck_jobs'));
        $cutoff = now()->subMinutes(10)->getTimestamp();
        $old = 0;
        $conn = Redis::connection(config('queue.connections.redis.connection', 'default'));
        foreach ((array) config('horizon.defaults.supervisor-1.queue', ['default']) as $q) {
            foreach ((array) $conn->lrange("queues:{$q}", 0, 999) as $payload) {
                $at = (float) (json_decode((string) $payload, true)['pushedAt'] ?? 0);
                if ($at > 0 && $at < $cutoff) {
                    $old++;
                }
            }
            // Delayed jobs that are due for more than 10 minutes but were never picked up.
            $old += (int) $conn->zcount("queues:{$q}:delayed", '-inf', (string) $cutoff);
        }

        return $old > $limit ? ['queue_stuck' => ['level' => 'critical', 'title' => 'Queue is stuck', 'detail' => "{$old} jobs have waited more than 10 minutes (alert above {$limit}). Check Horizon: Admin → System."]] : [];
    }

    public function failedJobs(): array
    {
        $n = DB::table('failed_jobs')->where('failed_at', '>=', now()->subHour())->count();
        if ($n <= self::FAILED_JOBS_HOUR) {
            return [];
        }
        $last = DB::table('failed_jobs')->latest('failed_at')->first(['payload', 'exception']);
        $what = $last ? class_basename(json_decode($last->payload, true)['displayName'] ?? 'Job').': '.mb_substr(strtok((string) $last->exception, "\n"), 0, 200) : '';

        return ['failed_jobs' => ['level' => 'warning', 'title' => "{$n} jobs failed in the last hour", 'detail' => "Latest: {$what}"]];
    }

    public function disk(): array
    {
        $free = @disk_free_space(base_path());
        $total = @disk_total_space(base_path());
        if (! $free || ! $total) {
            return [];
        }
        $used = (int) round(100 * (1 - $free / $total));
        $limit = (int) Settings::get('alerts.disk_pct');

        return $used > $limit ? ['disk' => ['level' => $used >= 95 ? 'critical' : 'warning', 'title' => "Disk {$used}% full", 'detail' => sprintf('%.1f GB free of %.1f GB (alert above %d%%).', $free / 1024 ** 3, $total / 1024 ** 3, $limit)]] : [];
    }

    /** RAM in use (MemAvailable from /proc/meminfo); must be seen on two runs in a row. */
    public function memory(?string $meminfo = null): array
    {
        $raw = $meminfo ?? @file_get_contents('/proc/meminfo');
        if (! $raw || ! preg_match('/^MemTotal:\s+(\d+)/m', $raw, $t) || ! preg_match('/^MemAvailable:\s+(\d+)/m', $raw, $a) || (int) $t[1] === 0) {
            return [];
        }
        $used = (int) round(100 - (int) $a[1] / (int) $t[1] * 100);
        $limit = (int) Settings::get('alerts.memory_pct');

        return $used > $limit ? ['memory' => ['level' => $used >= 95 ? 'critical' : 'warning', 'title' => "RAM {$used}% used", 'detail' => sprintf('%.1f GB available of %.1f GB (alert above %d%%).', (int) $a[1] / 1024 ** 2, (int) $t[1] / 1024 ** 2, $limit)]] : [];
    }

    /** Numbers that lost their connection (not on purpose) more than N minutes ago and are still down. */
    public function numbers(): array
    {
        $minutes = max(1, (int) Settings::get('alerts.number_down_minutes'));
        $out = [];
        // An open incident stays open while the number is still down, even through a fresh drop (one incident, not many).
        $open = PlatformAlert::where('status', 'active')->where('key', 'like', 'number_down:%')->pluck('key')->flip();
        $down = WaNumber::withoutGlobalScopes()->whereNull('deleted_at')->whereIn('status', ['disconnected', 'connecting', 'logged_out'])->with('workspace:id,name')->get();
        foreach ($down as $n) {
            $last = WaNumberEvent::withoutGlobalScopes()->where('wa_number_id', $n->id)->whereNotIn('type', ['paused', 'resumed'])->latest('id')->first();
            // The admin-alerts sender matters however it went down (even a logout on the phone).
            // Main and fallback Platform numbers (the fallback was missed before).
            $isSender = in_array($n->id, array_filter([PlatformWhatsApp::mainId(), PlatformWhatsApp::fallbackId()]), true);
            // Never linked = nobody scanned the QR yet: not an outage (see numbers:unscanned-alert).
            if (! $isSender && ! $n->first_linked_at) {
                continue;
            }
            if (! $isSender && (! $last || ! in_array($last->type, WaNumberEvent::DOWN, true) || in_array($last->reason, self::INTENTIONAL, true))) {
                continue;
            }
            if ($isSender && ! $last) {
                $title = self::numberLabel($n).' (Platform WhatsApp number) '.($n->status === 'logged_out' ? 'needs a re-link: WhatsApp no longer lists this device' : 'is '.$n->status);
                $out["number_down:{$n->id}"] = ['level' => 'critical', 'title' => $title, 'detail' => 'The Platform WhatsApp number is not connected; platform messages use the fallback number, or e-mail.'];

                continue;
            }
            if ($last->created_at->gt(now()->subMinutes($minutes)) && ! isset($open["number_down:{$n->id}"])) {
                continue;
            }
            $out["number_down:{$n->id}"] = ['level' => 'warning', 'title' => self::numberLabel($n).' disconnected', 'detail' => sprintf('Workspace "%s": down since %s. Reason: %s.', $n->workspace?->name ?? '#'.$n->workspace_id, Time::admin($last->created_at, true), $last->reason ?: 'unknown')];
        }

        return $out;
    }

    /**
     * The Platform WhatsApp numbers (main + fallback): connected, but with EVIDENCE that they do not work, from the engine's
     * `alarms`. Silence alone is never a problem (no customer wrote): the engine probes a number quiet for 30 min silently
     * (still on WhatsApp's device list + a status query to its own JID; nothing is sent to anyone). Evidence:
     *  - probe_failed: the probe failed twice, also after one soft reconnect;
     *  - no_receipts: 3+ messages sent (to 2+ chats) and no delivery receipt at all for 15 min;
     *  - decrypt_errors: 5+ messages that could not be decrypted in 10 min.
     * WhatsApp no longer listing the device ends as "re-link needed" (logged_out): numbers() alerts that.
     * Key number_silent:<id> (Watchdog::SETTLE): nothing is sent for an incident shorter than 5 min.
     */
    public function senderHealth(): array
    {
        $out = [];
        foreach (array_unique(array_filter([PlatformWhatsApp::mainId(), PlatformWhatsApp::fallbackId()])) as $id) {
            $n = WaNumber::withoutGlobalScopes()->whereNull('deleted_at')->find($id);
            if (! $n || $n->status !== 'connected') {
                continue;
            }
            $s = $this->engine->status($n);
            $alarms = array_values(array_filter((array) ($s['alarms'] ?? []), fn ($a) => is_array($a) && isset($a['type'])));
            if (($s['status'] ?? null) !== 'connected' || $alarms === []) {
                continue;
            }
            $what = implode(' + ', array_map(fn ($a) => self::ALARMS[$a['type']] ?? $a['type'], $alarms));
            $title = self::numberLabel($n).' (Platform WhatsApp number) is connected but not working: '.$what;
            $since = min(array_map(fn ($a) => (string) ($a['since'] ?? now()->toIso8601String()), $alarms));
            $detail = implode(' ', array_map(fn ($a) => (string) ($a['detail'] ?? ''), $alarms)).' Since '.Time::admin(CarbonImmutable::parse($since), true).'. If it stays, reconnect the number in Admin → Numbers.';
            $out["number_silent:{$n->id}"] = ['level' => 'critical', 'title' => $title, 'detail' => $detail];
        }

        return $out;
    }

    /** Engine alarm types, as the alert names them. */
    public const ALARMS = ['probe_failed' => 'probe failed twice', 'no_receipts' => 'no delivery receipts', 'decrypt_errors' => 'decrypt errors'];

    /**
     * Many numbers down at once (a server / engine problem, not the customers' phones): only when MASS_DROP_NUMBERS+ numbers
     * that dropped (not on purpose, outside deploys) are STILL not connected MASS_DROP_MINUTES after their drop. Drops that
     * reconnect by themselves (a WhatsApp-side blip) are only logged. Never during the 10 minutes after a deploy starts.
     * Once open, the incident stays open until every one of them is back ("✅ back to normal"): one alert per incident.
     */
    public function massDrop(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        if (EngineRestarts::deployInProgress($now)) {
            return [];
        }
        $events = DeployWindows::outside(WaNumberEvent::withoutGlobalScopes()->whereIn('type', WaNumberEvent::DOWN)->where('created_at', '>=', $now->subMinutes(30))
            ->where(fn ($q) => $q->whereNull('reason')->orWhereNotIn('reason', self::INTENTIONAL)))->get(['wa_number_id', 'created_at']);
        if ($events->isEmpty()) {
            return [];
        }
        $firstDrop = $events->groupBy('wa_number_id')->map(fn ($g) => $g->min('created_at'));
        $still = WaNumber::withoutGlobalScopes()->whereNull('deleted_at')->whereIn('id', $firstDrop->keys())->where('status', '!=', 'connected')->get()
            ->filter(fn (WaNumber $n) => $firstDrop[$n->id]->lte($now->subMinutes(self::MASS_DROP_MINUTES)))->values();
        $open = PlatformAlert::where('key', 'numbers_mass_drop')->whereIn('status', ['pending', 'active'])->value('title');

        if ($still->count() >= self::MASS_DROP_NUMBERS || ($open && $still->isNotEmpty())) {
            $names = $still->take(5)->map(fn (WaNumber $n) => self::numberLabel($n))->implode(', ').($still->count() > 5 ? ' …' : '');

            // The incident keeps its first title (also in "✅ Resolved: …"); the detail shows who is still down now.
            return ['numbers_mass_drop' => ['level' => 'critical', 'title' => $open ?: $still->count().' WhatsApp numbers still disconnected after '.self::MASS_DROP_MINUTES.' minutes',
                'detail' => 'Still down: '.$still->count()." – {$names}. Dropped from ".Time::admin($firstDrop->only($still->pluck('id')->all())->min(), true).'. Many numbers at once usually means a server, engine or WhatsApp-side problem, not the customers\' phones.']];
        }

        $recent = $events->where('created_at', '>=', $now->subMinutes(10))->pluck('wa_number_id')->unique();
        if ($recent->count() >= self::MASS_DROP_NUMBERS && Cache::add('watchdog:mass_drop_logged', 1, 600)) {
            Log::info('watchdog: numbers dropped together and reconnected by themselves (no alert)', ['numbers' => $recent->values()->all(), 'still_down' => $still->pluck('id')->all()]);
        }

        return [];
    }

    /**
     * The engine restarted outside a deploy (PM2: memory limit, crash, manual restart): one alert with the reason, its last
     * memory reading and last error lines; "✅ back to normal" once it has been up INCIDENT_MINUTES and answers /health.
     * Restarts within 10 minutes of a deploy start are recorded as planned and never alert.
     */
    public function engineRestart(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        try {
            $h = $this->health();
            EngineRestarts::detect($h, $now);
        } catch (Throwable) {
            $h = null;
        }
        $out = [];
        foreach (DB::table('engine_restarts')->where('planned', false)->where('started_at', '>=', $now->subHours(6))->get() as $r) {
            $at = CarbonImmutable::parse($r->started_at, 'UTC');
            if ($at->gt($now->subMinutes(EngineRestarts::INCIDENT_MINUTES)) || empty($h['ok'])) {
                if ($at->lt($now->subHour()) && ! PlatformAlert::where('key', "engine_restart:{$r->id}")->whereIn('status', ['pending', 'active'])->exists()) {
                    continue; // old and never alerted: not a new incident
                }
                $title = 'WhatsApp engine '.EngineRestarts::reasonText($r->reason);
                $out["engine_restart:{$r->id}"] = ['level' => 'critical', 'title' => $title,
                    'detail' => 'Restarted at '.Time::admin($at, true).' (not a deploy).'.($r->memory_mb ? " Memory before: {$r->memory_mb} MB." : '').' Numbers reconnect by themselves.'.($r->detail ? "\n".$r->detail : '')];
            }
        }

        return $out;
    }

    /**
     * "Shop (+91 90000 00021)": only this number's own linked phone, never the platform sender or any
     * other number. Never linked: "Shop (not linked yet)".
     */
    public static function numberLabel(WaNumber $n): string
    {
        $phone = $n->first_linked_at ? AdminAlerts::prettyPhone($n->phone) : '';
        $name = trim((string) $n->name) ?: 'Number #'.$n->id;

        return $phone !== '' ? "{$name} ({$phone})" : "{$name} (not linked yet)";
    }

    public function backups(): array
    {
        $out = [];
        // Local nightly backup (scripts/backup.sh); the scan is cached by the scheduler.
        $local = Backups::cached()['items'][0]['at'] ?? null;
        if ($local && Carbon::parse($local)->lt(now()->subHours(26))) {
            $out['backup_local'] = ['level' => 'warning', 'title' => 'No local backup in 26 hours', 'detail' => 'Newest local backup: '.Time::admin(Carbon::parse($local)).'. Check ~/logs/backup.log.'];
        }
        if (RemoteBackup::configured()) {
            $ok = RemoteBackupRun::lastSuccess()?->finished_at;
            $lastRun = RemoteBackupRun::latest('id')->first();
            $configuredLongAgo = $lastRun && $lastRun->started_at->lt(now()->subHours(26));
            if ($lastRun?->status === 'failed') {
                $out['backup_remote_failed'] = ['level' => 'critical', 'title' => 'Off-server backup failed', 'detail' => mb_substr((string) $lastRun->error, 0, 400)];
            }
            if (($ok && $ok->lt(now()->subHours(26))) || (! $ok && $configuredLongAgo)) {
                $out['backup_remote_stale'] = ['level' => 'critical', 'title' => 'No successful off-server backup in 26 hours', 'detail' => $ok ? 'Last success: '.Time::admin($ok).'.' : 'No remote backup has succeeded yet.'];
            }
        }

        return $out;
    }

    /** Certificates of our hosts; probed at most once an hour (the result is cached). */
    public function ssl(): array
    {
        $days = max(self::SSL_DAYS, (int) Settings::get('alerts.ssl_days'));
        $out = [];
        $hosts = array_unique(array_filter([config('msgsaas.platform_host'), config('msgsaas.api_host'), ...array_map('trim', explode(',', (string) Settings::get('alerts.extra_ssl_hosts')))]));
        foreach ($hosts as $host) {
            if (! preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/i', $host)) {
                continue;
            }
            $r = Cache::remember("watchdog:ssl:{$host}", 3600, function () use ($host) {
                $p = SslChecker::probe($host);

                return ['until' => $p['valid_until']?->toIso8601String(), 'error' => $p['error']];
            });
            if ($r['error']) {
                $out["ssl:{$host}"] = ['level' => 'critical', 'title' => "SSL problem on {$host}", 'detail' => $r['error']];
            } elseif ($r['until'] && Carbon::parse($r['until'])->lt(now()->addDays($days))) {
                $left = (int) round(now()->diffInDays(Carbon::parse($r['until']), true));
                $out["ssl:{$host}"] = ['level' => $left <= 3 ? 'critical' : 'warning', 'title' => "SSL certificate for {$host} expires in {$left} days", 'detail' => 'Valid until '.Time::admin(Carbon::parse($r['until'])).'. Check certbot / aaPanel renewal.'];
            }
        }

        return $out;
    }
}
