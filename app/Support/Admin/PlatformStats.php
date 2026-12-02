<?php

namespace App\Support\Admin;

use App\Models\Campaign;
use App\Models\Message;
use App\Models\Payment;
use App\Models\User;
use App\Models\WaNumber;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Numbers for the admin command centre. Revenue = cash collected (approved payments, excluding
 * those paid from the wallet, which were counted when the wallet was topped up). MRR = approved
 * plan payments spread over the month / year they cover, so the 12-month trend needs no snapshots.
 */
class PlatformStats
{
    public function __construct(public readonly CarbonImmutable $from, public readonly CarbonImmutable $to) {}

    public static function range(?string $from, ?string $to): self
    {
        $to = $to ? CarbonImmutable::parse($to)->endOfDay() : CarbonImmutable::now()->endOfDay();
        $from = $from ? CarbonImmutable::parse($from)->startOfDay() : $to->subDays(29)->startOfDay();
        if ($from->gt($to)) {
            [$from, $to] = [$to->startOfDay(), $from->endOfDay()];
        }

        return new self($from, $to->min(CarbonImmutable::now()->endOfDay()));
    }

    public function previous(): self
    {
        $days = (int) $this->from->diffInDays($this->to) + 1;

        return new self($this->from->subDays($days), $this->from->subSecond());
    }

    /** @return list<string> Y-m-d */
    public function days(): array
    {
        $out = [];
        for ($d = $this->from; $d->lte($this->to); $d = $d->addDay()) {
            $out[] = $d->toDateString();
        }

        return $out;
    }

    public static function paidAt(): string
    {
        return 'COALESCE(payments.reviewed_at, payments.created_at)';
    }

    private function cash(): \Illuminate\Database\Eloquent\Builder
    {
        return Payment::withoutGlobalScopes()->where('status', 'approved')->where('method', '!=', 'wallet');
    }

    public function revenue(): float
    {
        return (float) $this->cash()->whereRaw(self::paidAt().' between ? and ?', [$this->from, $this->to])->sum('total');
    }

    /** @return array<string, float> method => total */
    public function revenueByMethod(): array
    {
        return $this->cash()->whereRaw(self::paidAt().' between ? and ?', [$this->from, $this->to])
            ->selectRaw('method, sum(total) as t')->groupBy('method')->pluck('t', 'method')->map(fn ($v) => round((float) $v, 2))->all();
    }

    /** @return list<float> per day */
    public function revenueSeries(): array
    {
        $rows = $this->cash()->whereRaw(self::paidAt().' between ? and ?', [$this->from, $this->to])
            ->selectRaw('DATE('.self::paidAt().') as d, sum(total) as t')->groupBy('d')->pluck('t', 'd');

        return array_map(fn ($d) => round((float) ($rows[$d] ?? 0), 2), $this->days());
    }

    /** MRR on a given day: plan payments whose period covers it, normalised per month. */
    public static function mrrAt(CarbonInterface $at, ?Collection $payments = null): float
    {
        $payments ??= self::planPayments();
        $sum = 0.0;
        foreach ($payments as $p) {
            $start = CarbonImmutable::parse($p->paid_at);
            $months = $p->interval === 'year' ? 12 : 1;
            if ($start->lte($at) && $start->addMonths($months)->gt($at)) {
                $sum += (float) $p->total / $months;
            }
        }

        return round($sum, 2);
    }

    /** @return Collection<int, object> */
    private static function planPayments(): Collection
    {
        return DB::table('payments')->where('status', 'approved')->where('purpose', 'plan')->where('total', '>', 0)
            ->selectRaw(self::paidAt().' as paid_at, total, `interval`, workspace_id, reseller_id, plan_id')->get();
    }

    /** @return list<array{month: string, mrr: float}> last 12 months (month-end values; current month = today) */
    public static function mrrTrend(): array
    {
        $payments = self::planPayments();
        $out = [];
        for ($i = 11; $i >= 0; $i--) {
            $m = CarbonImmutable::now()->startOfMonth()->subMonths($i);
            $at = $i === 0 ? CarbonImmutable::now() : $m->endOfMonth();
            $out[] = ['month' => $m->format('Y-m'), 'mrr' => self::mrrAt($at, $payments)];
        }

        return $out;
    }

    /** Workspaces on a paid plan right now (not expired, at least one approved plan payment). */
    public static function payingQuery(): \Illuminate\Database\Eloquent\Builder
    {
        return Workspace::query()->where('status', Workspace::STATUS_ACTIVE)
            ->where('plan_expires_at', '>', now())
            ->whereIn('id', Payment::withoutGlobalScopes()->select('workspace_id')->where('status', 'approved')->where('purpose', 'plan')->where('total', '>', 0));
    }

    /** On a plan that has not been paid for yet (trial or complimentary). */
    public static function trialQuery(): \Illuminate\Database\Eloquent\Builder
    {
        return Workspace::query()->where('status', Workspace::STATUS_ACTIVE)->whereNotNull('plan_expires_at')->where('plan_expires_at', '>', now())
            ->whereNotIn('id', Payment::withoutGlobalScopes()->select('workspace_id')->where('status', 'approved')->where('purpose', 'plan')->where('total', '>', 0));
    }

    /** Paid before, plan ended in the window and not renewed. */
    public function churned(): int
    {
        return Workspace::query()->whereBetween('plan_expires_at', [$this->from, $this->to])->where('plan_expires_at', '<', now())
            ->whereIn('id', Payment::withoutGlobalScopes()->select('workspace_id')->where('status', 'approved')->where('purpose', 'plan')->where('total', '>', 0))->count();
    }

    public function messages(): int
    {
        return Message::withoutGlobalScopes()->where('direction', 'out')->whereBetween('created_at', [$this->from, $this->to])->count();
    }

    /** @return list<int> */
    public function messageSeries(): array
    {
        $rows = Message::withoutGlobalScopes()->where('direction', 'out')->whereBetween('created_at', [$this->from, $this->to])
            ->selectRaw('DATE(created_at) as d, count(*) as c')->groupBy('d')->pluck('c', 'd');

        return array_map(fn ($d) => (int) ($rows[$d] ?? 0), $this->days());
    }

    /** @return list<array<string, int|string>> per day: {date, campaign: n, inbox: n, …} (outgoing) */
    public function messagesBySource(): array
    {
        $rows = Message::withoutGlobalScopes()->where('direction', 'out')->whereBetween('created_at', [$this->from, $this->to])
            ->selectRaw('DATE(created_at) as d, source, count(*) as c')->groupBy('d', 'source')->get();
        $by = [];
        foreach ($rows as $r) {
            $by[$r->d][self::sourceGroup((string) $r->source)] = ($by[$r->d][self::sourceGroup((string) $r->source)] ?? 0) + (int) $r->c;
        }

        return array_map(fn ($d) => ['date' => $d, ...($by[$d] ?? [])], $this->days());
    }

    public static function sourceGroup(string $source): string
    {
        return match (true) {
            $source === 'campaign' => 'campaigns',
            in_array($source, ['inbox', 'manual', 'quick_send'], true) => 'team',
            in_array($source, ['automation', 'keyword', 'flow', 'ai', 'welcome', 'away'], true) => 'automation',
            $source === 'api' => 'api',
            in_array($source, ['group', 'channel'], true) => 'groups',
            default => 'other',
        };
    }

    public function signups(): int
    {
        return User::whereBetween('created_at', [$this->from, $this->to])->count();
    }

    /** @return list<int> */
    public function signupSeries(): array
    {
        $rows = User::whereBetween('created_at', [$this->from, $this->to])->selectRaw('DATE(created_at) as d, count(*) as c')->groupBy('d')->pluck('c', 'd');

        return array_map(fn ($d) => (int) ($rows[$d] ?? 0), $this->days());
    }

    /** Sign-up → connected a number → first campaign → paid, for workspaces created in the window. */
    public function funnel(): array
    {
        $ws = Workspace::query()->whereBetween('created_at', [$this->from, $this->to])->pluck('id');
        $connected = WaNumber::withoutGlobalScopes()->withTrashed()->whereIn('workspace_id', $ws)->whereNotNull('connected_at')->distinct()->count('workspace_id');
        $campaign = Campaign::withoutGlobalScopes()->whereIn('workspace_id', $ws)->whereNotNull('started_at')->distinct()->count('workspace_id');
        $paid = Payment::withoutGlobalScopes()->whereIn('workspace_id', $ws)->where('status', 'approved')->where('total', '>', 0)->distinct()->count('workspace_id');

        return [
            ['step' => 'Signed up', 'value' => $ws->count()],
            ['step' => 'Connected a number', 'value' => $connected],
            ['step' => 'First campaign', 'value' => $campaign],
            ['step' => 'Paid', 'value' => $paid],
        ];
    }

    /** Of workspaces that started on a trial in the window, how many have paid since. */
    public function trialConversion(): array
    {
        $ws = Workspace::query()->whereBetween('created_at', [$this->from, $this->to])->whereNotNull('plan_expires_at')->pluck('id');
        $paid = Payment::withoutGlobalScopes()->whereIn('workspace_id', $ws)->where('status', 'approved')->where('purpose', 'plan')->where('total', '>', 0)->distinct()->count('workspace_id');

        return ['trials' => $ws->count(), 'paid' => $paid, 'rate' => $ws->count() ? round($paid / $ws->count() * 100, 1) : null];
    }

    /** @return list<array{plan: string, workspaces: int}> active workspaces per plan */
    public static function planMix(): array
    {
        return Workspace::query()->where('workspaces.status', Workspace::STATUS_ACTIVE)
            ->where(fn ($q) => $q->whereNull('plan_expires_at')->orWhere('plan_expires_at', '>', now()))
            ->leftJoin('plans', 'plans.id', '=', 'workspaces.plan_id')
            ->selectRaw("COALESCE(plans.name, 'No plan') as plan, count(*) as c")->groupBy('plan')->orderByDesc('c')->get()
            ->map(fn ($r) => ['plan' => (string) $r->plan, 'workspaces' => (int) $r->c])->all();
    }

    /** % change vs the previous value (null when there is nothing to compare). */
    public static function change(float|int $now, float|int $before): ?float
    {
        if ($before == 0) {
            return $now == 0 ? 0.0 : null;
        }

        return round(($now - $before) / abs($before) * 100, 1);
    }
}
