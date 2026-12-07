<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Message;
use App\Models\Payment;
use App\Models\PlatformAlert;
use App\Models\RemoteBackupRun;
use App\Models\SupportTicket;
use App\Models\User;
use App\Models\WaNumber;
use App\Models\Workspace;
use App\Services\WhatsAppEngine;
use App\Support\Admin\AbuseSignals;
use App\Support\Admin\DeployInfo;
use App\Support\Admin\PlatformStats;
use App\Support\Admin\ServerMetrics;
use App\Support\Backups\RemoteBackup;
use App\Support\Followups\Followups;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use App\Support\Time;

/**
 * The admin command centre: KPIs with sparklines and change vs the previous period, revenue and
 * growth charts, live platform health and the lists that need action. One date range for the page.
 */
class OverviewController extends Controller
{
    public function __invoke(Request $request, WhatsAppEngine $engine): Response
    {
        $r = PlatformStats::range($request->query('from'), $request->query('to'));
        $p = $r->previous();
        $today = CarbonImmutable::today();
        $numbers = WaNumber::withoutGlobalScopes()->whereNull('deleted_at');
        $messages = Message::withoutGlobalScopes()->where('direction', 'out');
        $mrr = PlatformStats::mrrAt(now());
        $mrrPrev = PlatformStats::mrrAt($p->to);
        $trend = PlatformStats::mrrTrend();
        $revenue = $r->revenue();
        $revenuePrev = $p->revenue();
        $paying = PlatformStats::payingQuery()->count();
        $trials = PlatformStats::trialQuery()->count();
        $churned = $r->churned();
        $msgs = $r->messages();
        $signups = $r->signups();

        $kpi = fn (string $key, float|int $value, float|int|null $before, array $spark = [], array $extra = []) => [
            'key' => $key, 'value' => $value, 'change' => $before === null ? null : PlatformStats::change($value, $before), 'spark' => $spark, ...$extra,
        ];

        return Inertia::render('admin/overview', [
            'range' => ['from' => $r->from->toDateString(), 'to' => $r->to->toDateString(), 'days' => count($r->days())],
            'kpis' => [
                $kpi('mrr', $mrr, $mrrPrev, array_column($trend, 'mrr')),
                $kpi('arr', round($mrr * 12, 2), round($mrrPrev * 12, 2), array_map(fn ($m) => $m['mrr'] * 12, $trend)),
                $kpi('revenue', $revenue, $revenuePrev, $r->revenueSeries()),
                $kpi('paying', $paying, null, [], ['hint' => Workspace::where('status', Workspace::STATUS_ACTIVE)->count()]),
                $kpi('trials', $trials, null, [], ['hint' => PlatformStats::trialQuery()->where('plan_expires_at', '<=', now()->addDays(3))->count()]),
                $kpi('churned', $churned, $p->churned()),
                $kpi('numbers', (clone $numbers)->where('status', 'connected')->count(), null, [], ['hint' => (clone $numbers)->count()]),
                $kpi('messages_today', (clone $messages)->where('created_at', '>=', $today)->count(), (clone $messages)->whereBetween('created_at', [$today->subDay(), $today->subSecond()])->count(), [], ['hint' => (clone $messages)->where('created_at', '>=', $today->startOfMonth())->count()]),
                $kpi('messages', $msgs, $p->messages(), $r->messageSeries()),
                $kpi('signups', $signups, $p->signups(), $r->signupSeries()),
                $kpi('proofs', Payment::withoutGlobalScopes()->where('status', 'review')->count(), null),
            ],
            'charts' => [
                'mrr' => $trend,
                'revenueByMethod' => $r->revenueByMethod(),
                'planMix' => PlatformStats::planMix(),
                'messagesBySource' => $r->messagesBySource(),
                'funnel' => $r->funnel(),
                'trialConversion' => $r->trialConversion(),
            ],
            'live' => Inertia::defer(fn () => $this->live($engine), 'live'),
            'lists' => Inertia::defer(fn () => $this->lists($r), 'lists'),
            'alerts' => $this->alerts($request),
            'followups' => rescue(fn () => Followups::attention(), null, false),
        ]);
    }

    /** Engine, numbers, queues, server, deploy. */
    private function live(WhatsAppEngine $engine): array
    {
        $numbers = WaNumber::withoutGlobalScopes()->whereNull('deleted_at')->with('workspace:id,name')
            ->orderByRaw("case status when 'disconnected' then 0 when 'connecting' then 1 when 'qr' then 1 when 'pairing' then 1 else 2 end")->orderByDesc('last_seen_at')->limit(12)
            ->get(['id', 'workspace_id', 'name', 'phone', 'status', 'last_seen_at', 'last_error', 'health_score']);
        $failed = rescue(fn () => DB::table('failed_jobs')->count(), null, false);

        return [
            'engine' => rescue(fn () => $engine->health(), null, false),
            'numbers' => $numbers->map(fn (WaNumber $n) => [...$n->only(['id', 'name', 'phone', 'status', 'last_error', 'health_score']), 'last_seen_at' => $n->last_seen_at?->toIso8601String(), 'workspace' => $n->workspace?->only(['id', 'name'])]),
            'numberCounts' => WaNumber::withoutGlobalScopes()->whereNull('deleted_at')->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status'),
            'queue' => ['size' => rescue(fn () => Queue::size('default'), null, false), 'failed' => $failed, 'horizon' => rescue(function () {
                $masters = app(MasterSupervisorRepository::class)->all();

                return $masters === [] ? 'inactive' : (collect($masters)->every(fn ($m) => $m->status === 'paused') ? 'paused' : 'running');
            }, 'unknown', false)],
            'server' => ServerMetrics::read(),
            'disk' => self::disk(),
            'deploy' => DeployInfo::read(),
            'remoteBackup' => [
                'configured' => RemoteBackup::configured(),
                'last_success' => RemoteBackupRun::lastSuccess()?->finished_at?->toIso8601String(),
                'last_failed' => RemoteBackupRun::where('status', 'failed')->latest('id')->value('finished_at'),
            ],
        ];
    }

    private function lists(PlatformStats $r): array
    {
        $byMessages = Message::withoutGlobalScopes()->where('direction', 'out')->whereBetween('created_at', [$r->from, $r->to])
            ->selectRaw('workspace_id, count(*) as c')->groupBy('workspace_id')->orderByDesc('c')->limit(8)->pluck('c', 'workspace_id');
        $byRevenue = Payment::withoutGlobalScopes()->where('status', 'approved')->where('method', '!=', 'wallet')->whereRaw(PlatformStats::paidAt().' between ? and ?', [$r->from, $r->to])
            ->selectRaw('workspace_id, sum(total) as t')->groupBy('workspace_id')->orderByDesc('t')->limit(8)->pluck('t', 'workspace_id');
        $names = Workspace::whereIn('id', $byMessages->keys()->merge($byRevenue->keys()))->pluck('name', 'id');

        return [
            'topMessages' => $byMessages->map(fn ($c, $id) => ['id' => $id, 'name' => $names[$id] ?? '#'.$id, 'value' => (int) $c])->values(),
            'topRevenue' => $byRevenue->map(fn ($t, $id) => ['id' => $id, 'name' => $names[$id] ?? '#'.$id, 'value' => round((float) $t, 2)])->values(),
            'expiringTrials' => PlatformStats::trialQuery()->where('plan_expires_at', '<=', now()->addDays(3))->with('owner:id,name,email', 'plan:id,name')->orderBy('plan_expires_at')->limit(10)->get()
                ->map(fn (Workspace $w) => ['id' => $w->id, 'name' => $w->name, 'owner' => $w->owner?->email, 'plan' => $w->plan?->name, 'expires_at' => $w->plan_expires_at?->toIso8601String()]),
            'toReview' => Payment::withoutGlobalScopes()->whereIn('status', ['review'])->with('workspace:id,name')->latest('id')->limit(8)->get()
                ->map(fn (Payment $p) => ['id' => $p->id, 'workspace' => $p->workspace?->name, 'total' => (float) $p->total, 'method' => $p->method, 'created_at' => $p->created_at?->toIso8601String()]),
            'signups' => User::latest('id')->limit(8)->get(['id', 'name', 'email', 'created_at', 'email_verified_at'])
                ->map(fn (User $u) => [...$u->only(['id', 'name', 'email']), 'created_at' => $u->created_at?->toIso8601String(), 'verified' => $u->email_verified_at !== null]),
            'recentAudit' => AuditLog::with(['actor:id,name,email', 'impersonator:id,name,email'])->latest('id')->limit(8)->get()->map(fn (AuditLog $l) => AuditLogController::present($l)),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function alerts(Request $request): array
    {
        $disk = self::disk();
        $failed = rescue(fn () => DB::table('failed_jobs')->count(), 0, false);
        $lastFailed = $failed ? rescue(fn () => DB::table('failed_jobs')->latest('failed_at')->first(['payload', 'exception']), null, false) : null;
        $failedDetail = $lastFailed ? class_basename(json_decode($lastFailed->payload, true)['displayName'] ?? 'Job').': '.Str::limit(strtok((string) $lastFailed->exception, "\n"), 160) : null;
        $disconnected = WaNumber::withoutGlobalScopes()->whereNull('deleted_at')->where('status', 'disconnected')->count();
        $abuse = count(AbuseSignals::flagged());
        $overdue = SupportTicket::query()->whereIn('status', ['open'])->whereNull('reseller_id')->where('sla_due_at', '<', now())->count();
        $metrics = ServerMetrics::read()['latest'];
        $remoteOk = RemoteBackupRun::lastSuccess()?->finished_at;
        $remoteStale = RemoteBackup::configured() && (! $remoteOk || $remoteOk->lt(now()->subHours(26)));

        $watchdog = PlatformAlert::where('status', 'active')->latest('id')->limit(5)->get()
            ->map(fn ($a) => ['level' => $a->level === 'critical' ? 'danger' : 'warning', 'text' => $a->title, 'detail' => $a->detail, 'href' => '/admin/settings/alerts'])->all();

        return array_values(array_filter([
            ...$watchdog,
            $disconnected > 0 ? ['level' => 'warning', 'text' => trans_choice(':count number is disconnected.|:count numbers are disconnected.', $disconnected, ['count' => $disconnected]), 'href' => '/admin/numbers?status=disconnected'] : null,
            $failed > 0 ? ['level' => 'danger', 'text' => trans_choice(':count queued job failed.|:count queued jobs failed.', $failed, ['count' => $failed]), 'detail' => $failedDetail, 'action' => __('Review and retry'), 'href' => '/admin/system#failed-jobs'] : null,
            $abuse > 0 ? ['level' => 'danger', 'text' => trans_choice(':count workspace shows abuse signals.|:count workspaces show abuse signals.', $abuse, ['count' => $abuse]), 'action' => __('Review'), 'href' => '/admin/abuse'] : null,
            $overdue > 0 ? ['level' => 'warning', 'text' => trans_choice(':count support ticket is past its SLA.|:count support tickets are past their SLA.', $overdue, ['count' => $overdue]), 'href' => '/admin/tickets?view=overdue'] : null,
            $disk && $disk['free'] / $disk['total'] < 0.1 ? ['level' => 'danger', 'text' => __('Low disk space: :gb GB free.', ['gb' => round($disk['free'] / 1024 ** 3, 1)]), 'href' => '/admin/system'] : null,
            $metrics && ($metrics['mem_pct'] ?? 0) >= 90 ? ['level' => 'warning', 'text' => __('Memory use is high (:pct%).', ['pct' => $metrics['mem_pct']]), 'href' => '/admin/system'] : null,
            $remoteStale && $request->user()->is_super_admin ? ['level' => 'danger', 'text' => $remoteOk ? __('No successful off-server backup since :when.', ['when' => Time::admin($remoteOk, true)]) : __('No successful off-server backup yet.'), 'action' => __('Open backups'), 'href' => '/admin/backups'] : null,
            ! RemoteBackup::configured() && $request->user()->is_super_admin ? ['level' => 'warning', 'text' => __('Off-server backups are not set up yet.'), 'action' => __('Set up'), 'href' => '/admin/backups'] : null,
            $request->user()->two_factor_confirmed_at === null ? ['level' => 'warning', 'text' => __('Your admin account has no two-factor authentication.'), 'action' => __('Enable 2FA'), 'href' => '/settings/security?setup=2fa#two-factor'] : null,
        ]));
    }

    /**
     * Free/total bytes of the filesystem holding the app. Measured on the app directory, not "/":
     * PHP-FPM's open_basedir only allows the app's own paths, where disk_free_space("/") returns
     * false (which used to show as "0 GB free"). Null when it cannot be measured: no alert then.
     *
     * @return array{free: float, total: float}|null
     */
    public static function disk(?string $path = null): ?array
    {
        $path ??= base_path();
        $free = @disk_free_space($path);
        $total = @disk_total_space($path);

        return $free === false || $total === false || $total <= 0 ? null : ['free' => (float) $free, 'total' => (float) $total];
    }
}
