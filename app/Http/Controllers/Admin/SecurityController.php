<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Audit;
use App\Support\Security\GeoIp;
use App\Support\Security\SecurityExport;
use App\Support\Security\SecurityNotices;
use App\Support\Security\SecurityStats;
use App\Support\Settings\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Admin → System → Security (super admins only): what was tried, what was blocked, who is banned, what needs a human. */
class SecurityController extends Controller
{
    private const JAILS = [
        'msgcrm-auth-abuse' => 'Too many sign-in / reset posts (24 h)',
        'msgcrm-incident' => 'Incident ban (7 days)',
        'sshd' => 'SSH brute force',
    ];

    public function index(Request $request): Response
    {
        $range = $request->query('range') === '7d' ? '7d' : '24h';
        $hours = $range === '7d' ? 168 : 24;
        $from = now()->subHours($hours);
        $export = SecurityExport::read();
        $threshold = max(1, (int) (Settings::get('security.attack_threshold') ?: 50));
        $incident = DB::table('security_incidents')->whereNull('ended_at')->latest('id')->first();
        $recent10 = SecurityStats::blockedSince(now()->subMinutes(10));
        $open = SecurityNotices::open();

        $bans = collect($export['bans'])->map(fn ($b) => [
            'ip' => $b['ip'], 'jail' => $b['jail'], 'reason' => self::JAILS[$b['jail']] ?? $b['jail'],
            'banned_at' => Carbon::createFromTimestampUTC((int) $b['banned_at'])->toIso8601String(),
            'expires_at' => isset($b['expires_at']) ? Carbon::createFromTimestampUTC((int) $b['expires_at'])->toIso8601String() : null,
            'country' => GeoIp::country($b['ip']), 'network' => GeoIp::network($b['ip']),
        ])->sortByDesc('banned_at')->values();
        $ips = $bans->pluck('ip')->merge($export['blocklist'])->unique();
        $top = fn (callable $key) => $ips->map($key)->map(fn ($v) => $v ?? '—')->countBy()->sortDesc()->take(8)->map(fn ($n, $k) => ['name' => $k, 'count' => $n])->values();

        $newUsers = User::where('created_at', '>=', now()->subDays(7))->latest('id')->get();

        return Inertia::render('admin/security', [
            'range' => $range,
            'status' => $open > 0 ? 'attention' : (($incident || $recent10 > $threshold) ? 'attack' : 'quiet'),
            'threshold' => $threshold,
            'blocked10m' => $recent10,
            'incident' => $incident ? ['started_at' => Carbon::parse($incident->started_at)->toIso8601String(), 'peak' => (int) $incident->peak_10m,
                'total' => SecurityStats::blockedSince(Carbon::parse($incident->started_at))] : null,
            'incidents' => DB::table('security_incidents')->latest('id')->limit(10)->get()->map(fn ($i) => [
                'started_at' => Carbon::parse($i->started_at)->toIso8601String(), 'ended_at' => $i->ended_at ? Carbon::parse($i->ended_at)->toIso8601String() : null, 'peak' => (int) $i->peak_10m]),
            'metrics' => SecurityStats::METRICS,
            'totals' => SecurityStats::totals($from),
            'series' => SecurityStats::hourly($hours),
            'bans' => ['count' => $bans->count(), 'blocklist' => count($export['blocklist']), 'rows' => $bans->take(300)->all(),
                'exportedAt' => $export['generated_at'] ? Carbon::createFromTimestampUTC($export['generated_at'])->toIso8601String() : null],
            'topCountries' => $top(fn ($ip) => GeoIp::country($ip)),
            'topNetworks' => $top(fn ($ip) => GeoIp::network($ip)),
            'notices' => DB::table('security_notices')->latest('id')->limit(50)->get(['id', 'kind', 'title', 'detail', 'ip', 'country', 'reviewed_at', 'created_at'])
                ->map(fn ($n) => [...(array) $n, 'created_at' => Carbon::parse($n->created_at)->toIso8601String(), 'reviewed' => $n->reviewed_at !== null]),
            'suspended' => User::whereNotNull('suspended_at')->latest('suspended_at')->limit(30)->get(['id', 'name', 'email', 'suspended_at'])
                ->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'at' => $u->suspended_at?->toIso8601String()]),
            'suspicious' => $newUsers->filter(fn (User $u) => ! $u->isSuspended() && ! $u->isTrusted())->take(30)->map(fn (User $u) => [
                'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'created_at' => $u->created_at->toIso8601String(),
                'why' => $u->email_verified_at === null ? 'email not verified' : 'security check not passed'])->values(),
            'adminLogins' => DB::table('login_events as l')->join('users as u', 'u.id', '=', 'l.user_id')
                ->where(fn ($q) => $q->where('u.is_super_admin', true)->orWhereNotNull('u.admin_role_id'))
                ->where('l.created_at', '>=', $from)->whereNull('l.impersonated_by')->latest('l.id')->limit(50)
                ->get(['l.id', 'u.id as user_id', 'u.name', 'l.ip', 'l.device', 'l.country', 'l.success', 'l.created_at'])
                ->map(fn ($l) => [...(array) $l, 'success' => (bool) $l->success, 'created_at' => Carbon::parse($l->created_at)->toIso8601String()]),
        ]);
    }

    public function review(Request $request, ?int $notice = null): RedirectResponse
    {
        $n = DB::table('security_notices')->whereNull('reviewed_at')->when($notice, fn ($q) => $q->where('id', $notice))
            ->update(['reviewed_at' => now(), 'reviewed_by' => $request->user()->id, 'updated_at' => now()]);
        Audit::log('security.notices_reviewed', null, ['count' => $n]);
        $this->toast(trans_choice(':count notice marked as reviewed.|:count notices marked as reviewed.', $n, ['count' => $n]));

        return back();
    }
}
