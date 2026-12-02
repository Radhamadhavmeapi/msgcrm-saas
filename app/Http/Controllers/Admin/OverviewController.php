<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Message;
use App\Models\Payment;
use App\Models\Reseller;
use App\Models\User;
use App\Models\WaNumber;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Platform KPIs, 14-day charts and alerts for super admins. */
class OverviewController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $today = CarbonImmutable::today();
        $from = $today->subDays(13);
        $messages = Message::withoutGlobalScopes();
        $numbers = WaNumber::withoutGlobalScopes()->whereNull('deleted_at');

        // MRR = active paid workspaces' plan price normalised to a month.
        $mrr = (float) Workspace::query()
            ->join('plans', 'plans.id', '=', 'workspaces.plan_id')
            ->where('workspaces.status', Workspace::STATUS_ACTIVE)
            ->where(fn ($q) => $q->whereNull('workspaces.plan_expires_at')->orWhere('workspaces.plan_expires_at', '>', now()))
            ->selectRaw("sum(case plans.interval when 'year' then plans.price / 12 when 'month' then plans.price else 0 end) as mrr")
            ->value('mrr');

        $daily = fn ($query, string $col = 'created_at') => collect(range(0, 13))->map(function ($i) use ($from, $query, $col) {
            $d = $from->addDays($i);

            return ['date' => $d->toDateString(), 'value' => (clone $query)->whereBetween($col, [$d, $d->endOfDay()])->count()];
        })->all();

        $disk = self::disk();
        $failed = rescue(fn () => DB::table('failed_jobs')->count(), 0, false);
        $lastFailed = $failed ? rescue(fn () => DB::table('failed_jobs')->latest('failed_at')->first(['payload', 'exception']), null, false) : null;
        $failedDetail = $lastFailed ? class_basename(json_decode($lastFailed->payload, true)['displayName'] ?? 'Job').': '.\Illuminate\Support\Str::limit(strtok((string) $lastFailed->exception, "\n"), 160) : null;
        $disconnected = (clone $numbers)->where('status', 'disconnected')->count();

        return Inertia::render('admin/overview', [
            'kpis' => [
                'mrr' => round($mrr, 2),
                'active_workspaces' => Workspace::where('status', Workspace::STATUS_ACTIVE)->count(),
                'connected_numbers' => (clone $numbers)->where('status', 'connected')->count(),
                'numbers_total' => (clone $numbers)->count(),
                'messages_today' => (clone $messages)->where('created_at', '>=', $today)->count(),
                'messages_month' => (clone $messages)->where('created_at', '>=', $today->startOfMonth())->count(),
                'signups_7d' => User::where('created_at', '>=', $today->subDays(6))->count(),
                'users' => User::count(),
                'resellers' => Reseller::count(),
                'pending_payments' => Payment::withoutGlobalScopes()->where('status', 'review')->count(), // awaiting review (UPI/bank proofs)
            ],
            'charts' => [
                'messages' => $daily(clone $messages),
                'signups' => $daily(User::query()),
            ],
            'alerts' => array_values(array_filter([
                $disconnected > 0 ? ['level' => 'warning', 'text' => trans_choice(':count number is disconnected.|:count numbers are disconnected.', $disconnected, ['count' => $disconnected]), 'href' => '/admin/numbers?status=disconnected'] : null,
                $failed > 0 ? ['level' => 'danger', 'text' => trans_choice(':count queued job failed.|:count queued jobs failed.', $failed, ['count' => $failed]), 'detail' => $failedDetail, 'action' => __('Review and retry'), 'href' => '/admin/system#failed-jobs'] : null,
                $disk && $disk['free'] / $disk['total'] < 0.1 ? ['level' => 'danger', 'text' => __('Low disk space: :gb GB free.', ['gb' => round($disk['free'] / 1024 ** 3, 1)]), 'href' => '/admin/system'] : null,
                $request->user()->two_factor_confirmed_at === null ? ['level' => 'warning', 'text' => __('Your admin account has no two-factor authentication.'), 'action' => __('Enable 2FA'), 'href' => '/settings/security?setup=2fa#two-factor'] : null,
            ])),
            'recentAudit' => AuditLog::with(['actor:id,name,email', 'impersonator:id,name,email'])->latest('id')->limit(8)->get()
                ->map(fn (AuditLog $l) => AuditLogController::present($l)),
        ]);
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
