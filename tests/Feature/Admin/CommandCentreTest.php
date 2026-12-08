<?php

use App\Models\Contact;
use App\Models\Message;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\User;
use App\Models\WaNumber;
use App\Models\Workspace;
use App\Support\Admin\AbuseSignals;
use App\Support\Admin\PlatformStats;
use App\Support\Admin\ServerMetrics;
use Inertia\Inertia;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->admin = User::factory()->superAdmin()->create());

function paid(Workspace $ws, float $total, string $interval = 'month', ?string $at = null, string $method = 'upi', string $purpose = 'plan'): Payment
{
    return Payment::withoutGlobalScopes()->forceCreate(['workspace_id' => $ws->id, 'purpose' => $purpose, 'interval' => $interval, 'subtotal' => $total, 'tax' => 0, 'total' => $total,
        'method' => $method, 'status' => 'approved', 'reviewed_at' => $at ?? now(), 'created_at' => $at ?? now()]);
}

test('MRR comes from approved plan payments over the period they cover; ARR = 12 × MRR', function () {
    $plan = Plan::create(['name' => 'Pro', 'price' => 1000, 'interval' => 'month']);
    $a = Workspace::factory()->create(['plan_id' => $plan->id, 'plan_expires_at' => now()->addMonth()]);
    $b = Workspace::factory()->create(['plan_id' => $plan->id, 'plan_expires_at' => now()->addYear()]);
    $old = Workspace::factory()->create(['plan_id' => $plan->id, 'plan_expires_at' => now()->subMonth()]);
    paid($a, 1000, 'month', now()->subDays(5));
    paid($b, 12000, 'year', now()->subMonths(2));
    paid($old, 1000, 'month', now()->subMonths(3)); // expired: not in MRR
    paid($a, 500, 'month', now()->subDay(), 'upi', 'wallet'); // wallet top-up: revenue, not MRR

    expect(PlatformStats::mrrAt(now()))->toBe(2000.0);
    $this->actingAs($this->admin)->get('/admin')->assertOk()->assertInertia(fn (Assert $p) => $p
        ->component('admin/overview')
        ->where('kpis.0.key', 'mrr')->where('kpis.0.value', 2000)
        ->where('kpis.1.value', 24000)
        ->where('kpis.2.value', 1500) // revenue in the last 30 days: 1000 + 500 top-up
        ->where('kpis.3.value', 2)    // paying
        ->has('charts.mrr', 12)->has('charts.messagesBySource', 30)->has('charts.funnel', 4));
});

test('revenue by method excludes wallet-paid payments; trials and churn', function () {
    $ws = Workspace::factory()->create(['plan_expires_at' => now()->addDays(2)]); // trial (never paid), ends within 3 days
    $churn = Workspace::factory()->create(['plan_expires_at' => now()->subDays(3)]);
    paid($churn, 999, 'month', now()->subDays(33), 'bank');
    paid($churn, 300, 'month', now()->subDays(2), 'wallet');

    $r = PlatformStats::range(null, null);
    expect($r->revenueByMethod())->toBe([])->and($r->churned())->toBe(1);
    expect(PlatformStats::trialQuery()->pluck('id')->all())->toBe([$ws->id]);
    $this->actingAs($this->admin)->get('/admin?from='.now()->subDays(40)->toDateString())->assertInertia(fn (Assert $p) => $p
        ->where('charts.revenueByMethod', ['bank' => 999])->where('kpis.4.hint', 1));
});

test('change vs previous period and the date range', function () {
    expect(PlatformStats::change(150, 100))->toBe(50.0)->and(PlatformStats::change(0, 0))->toBe(0.0)->and(PlatformStats::change(5, 0))->toBeNull();
    $r = PlatformStats::range('2026-11-01', '2026-11-10');
    expect($r->days())->toHaveCount(10)->and($r->previous()->from->toDateString())->toBe('2026-10-22');
});

test('deferred live panels and lists load; server metrics come from the scheduler cache', function () {
    ServerMetrics::collect();
    $this->actingAs($this->admin)->get('/admin')->assertInertia(fn (Assert $p) => $p->missing('live')->missing('lists'));
    $this->actingAs($this->admin)->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Partial-Component' => 'admin/overview', 'X-Inertia-Partial-Data' => 'live,lists', 'X-Inertia-Version' => Inertia::getVersion()])
        ->get('/admin')->assertOk()->assertJsonPath('props.live.queue.horizon', fn ($v) => is_string($v))
        ->assertJsonPath('props.live.deploy.version', config('msgsaas.version'))
        ->assertJsonStructure(['props' => ['live' => ['server' => ['latest' => ['cpu_pct']]], 'lists' => ['topMessages', 'expiringTrials', 'toReview', 'signups']]]);
});

test('abuse signals flag failures, opt-outs and spikes; reviewed workspaces are hidden', function () {
    $ws = Workspace::factory()->create();
    $n = WaNumber::factory()->create(['workspace_id' => $ws->id, 'status' => 'connected']);
    $rows = collect(range(1, 60))->map(fn ($i) => ['workspace_id' => $ws->id, 'wa_number_id' => $n->id, 'direction' => 'out', 'type' => 'text', 'body' => 'x', 'status' => $i <= 20 ? 'failed' : 'sent', 'source' => 'campaign', 'created_at' => now()->subHour(), 'updated_at' => now()]);
    Message::withoutGlobalScopes()->insert($rows->all());
    foreach (range(1, 10) as $i) {
        Contact::withoutGlobalScopes()->forceCreate(['workspace_id' => $ws->id, 'phone' => '9198000000'.str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'opted_out_at' => now()]);
    }

    $f = AbuseSignals::flagged();
    expect($f)->toHaveCount(1)->and($f[0]['signals'])->toBe(['failures', 'optouts'])->and($f[0]['failure_rate'])->toBe(33.3);
    $this->actingAs($this->admin)->get('/admin')->assertInertia(fn (Assert $p) => $p->where('alerts', fn ($a) => ! collect($a)->contains('href', '/admin/abuse'))); // reviewed on Admin → Abuse, no banner

    $ws->forceFill(['abuse_reviewed_until' => now()->addDay()])->save();
    expect(AbuseSignals::flagged())->toBe([]);
});

test('pending proofs KPI', function () {
    $ws = Workspace::factory()->create();
    Payment::withoutGlobalScopes()->forceCreate(['workspace_id' => $ws->id, 'purpose' => 'plan', 'subtotal' => 100, 'tax' => 18, 'total' => 118, 'method' => 'upi', 'status' => 'review']);
    $this->actingAs($this->admin)->get('/admin')->assertInertia(fn (Assert $p) => $p->where('kpis.10.key', 'proofs')->where('kpis.10.value', 1));
});
