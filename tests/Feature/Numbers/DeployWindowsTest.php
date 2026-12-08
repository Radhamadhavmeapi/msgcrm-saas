<?php

use App\Models\User;
use App\Models\WaNumber;
use App\Models\WaNumberEvent;
use App\Support\Billing\Expiry;
use App\Support\Numbers\NumberInsights;
use App\Support\Platform\DeployWindows;
use App\Support\Tenancy\CurrentWorkspace;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

test('a planned engine restart during a deploy is not a drop and does not lower uptime', function () {
    $this->travelTo(Carbon::parse('2026-12-08 08:00:00', 'UTC'));
    $owner = User::factory()->withWorkspace()->create();
    $ws = $owner->fresh()->currentWorkspace;
    $n = app(CurrentWorkspace::class)->runAs($ws, fn () => WaNumber::factory()->connected()->create(['workspace_id' => $ws->id, 'first_linked_at' => now()->subDays(3), 'connected_at' => now()->subDays(3)]));
    $event = fn (string $type, CarbonInterface $at, ?string $reason = null) => app(CurrentWorkspace::class)->runAs($ws, fn () => WaNumberEvent::create(['workspace_id' => $ws->id, 'wa_number_id' => $n->id, 'type' => $type, 'reason' => $reason])->forceFill(['created_at' => $at])->save());
    $event('connected', now()->subDays(2));

    // deploy.sh: start before the restart, end after the health check
    $this->travelTo(Carbon::parse('2026-12-08 03:00:00', 'UTC'));
    DeployWindows::start('abc1234');
    $event('reconnecting', now()->addSeconds(30), 'closed_500');
    $event('connected', now()->addSeconds(90));
    $this->travel(2)->minutes();
    DeployWindows::end();
    $this->travelTo(Carbon::parse('2026-12-08 08:00:00', 'UTC'));

    $c = app(CurrentWorkspace::class)->runAs($ws, fn () => (new NumberInsights($n->fresh()))->connection());
    expect($c['disconnects_week'])->toBe(0)->and($c['uptime_7d']['pct'])->toBe(100.0);

    // A real drop outside any deploy window still counts.
    $event('reconnecting', now()->subHour(), 'closed_500');
    $event('connected', now()->subMinutes(30));
    DeployWindows::flush();
    $c = app(CurrentWorkspace::class)->runAs($ws, fn () => (new NumberInsights($n->fresh()))->connection());
    expect($c['disconnects_week'])->toBe(1)->and($c['uptime_7d']['pct'])->toBeLessThan(100.0);

    $this->actingAs($owner)->get('/dashboard')->assertInertia(fn (Assert $p) => $p->has('workspace.billing.days_left'));
});

test('days left: amber at 7, red at 3, counted in India time', function () {
    $this->travelTo(Carbon::parse('2026-12-08 20:00:00', 'UTC')); // 9 Dec 01:30 IST
    expect(Expiry::daysLeft(Carbon::parse('2027-01-09 12:00:00', 'UTC')))->toBe(31)
        ->and(Expiry::tone(7))->toBe('amber')->and(Expiry::tone(3))->toBe('red')->and(Expiry::tone(-1))->toBe('expired');
});
