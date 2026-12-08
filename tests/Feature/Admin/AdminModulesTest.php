<?php

use App\Http\Controllers\Admin\OverviewController;
use App\Models\Announcement;
use App\Models\AuditLog;
use App\Models\Plan;
use App\Models\User;
use App\Models\WaNumber;
use App\Models\Workspace;
use App\Notifications\AnnouncementNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->admin = User::factory()->superAdmin()->create());

test('plans CRUD with limits and feature toggles; plans in use cannot be deleted', function () {
    $this->actingAs($this->admin)->post('/admin/plans', [
        'name' => 'Growth', 'price' => 1499, 'interval' => 'month', 'max_numbers' => 5, 'max_campaigns_month' => 50,
        'max_flows' => 10, 'max_api_calls_month' => 100000, 'features' => ['api', 'ai'], 'is_public' => true, 'is_active' => true,
    ])->assertRedirect();

    $plan = Plan::first();
    expect($plan->hasFeature('ai'))->toBeTrue()->and($plan->hasFeature('white_label'))->toBeFalse()->and($plan->max_flows)->toBe(10);

    $this->actingAs($this->admin)->post('/admin/plans', ['name' => 'X', 'price' => 0, 'interval' => 'month', 'features' => ['teleport']])->assertSessionHasErrors('features.0');

    Workspace::factory()->create(['plan_id' => $plan->id]);
    $this->actingAs($this->admin)->delete("/admin/plans/{$plan->id}")->assertSessionHasErrors('plan');
    expect(AuditLog::where('action', 'admin.plan_created')->exists())->toBeTrue();
});

test('announcements show only to targeted plans and can notify once', function () {
    Notification::fake();
    $plan = Plan::create(['name' => 'Gold', 'price' => 0, 'interval' => 'month']);
    $gold = User::factory()->withWorkspace()->create();
    $gold->currentWorkspace->update(['plan_id' => $plan->id]);
    $free = User::factory()->withWorkspace()->create();

    $this->actingAs($this->admin)->post('/admin/announcements', ['title' => 'Gold news', 'level' => 'info', 'plan_ids' => [$plan->id], 'show_banner' => true, 'is_active' => true, 'notify' => true])->assertRedirect();

    $this->actingAs($gold->fresh())->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('announcements.0.title', 'Gold news'));
    $this->actingAs($free->fresh())->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('announcements', []));

    Notification::assertSentTo($gold, AnnouncementNotification::class);
    Notification::assertNotSentTo($free, AnnouncementNotification::class);
    expect(Announcement::first()->notified_at)->not->toBeNull();
});

test('force disconnect a number keeps the session and is audited', function () {
    Http::fake(['engine.test/*' => Http::response(['status' => 'disconnected'], 200)]);
    $ws = Workspace::factory()->create();
    $n = WaNumber::withoutGlobalScopes()->create(['workspace_id' => $ws->id, 'connect_method' => 'qr', 'status' => 'connected', 'phone' => '919800000000']);

    $this->actingAs($this->admin)->post("/admin/numbers/{$n->id}/disconnect")->assertRedirect();

    expect($n->fresh())->status->toBe('disconnected')->last_error->toBe('admin_disconnect');
    Http::assertSent(fn ($r) => str_ends_with($r->url(), "/numbers/{$n->id}/disconnect"));
    expect(AuditLog::where('action', 'admin.number_disconnected')->exists())->toBeTrue();
});

test('failed jobs can be retried or removed from System', function () {
    DB::table('failed_jobs')->insert(['uuid' => 'u-1', 'connection' => 'sync', 'queue' => 'default', 'payload' => json_encode(['displayName' => 'X', 'job' => 'x', 'data' => []]), 'exception' => "Boom\nstack", 'failed_at' => now()]);

    $this->actingAs($this->admin)->get('/admin/system')->assertInertia(fn (Assert $p) => $p->where('failedJobs', 1)->where('failedList.0.error', 'Boom'));
    $this->actingAs($this->admin)->delete('/admin/system/failed-jobs/u-1')->assertRedirect();
    expect(DB::table('failed_jobs')->count())->toBe(0);
});

test('dev-seed refuses outside the local environment', function () {
    $this->artisan('msgsaas:dev-seed')->assertFailed();
    expect(User::count())->toBe(1);
});

test('disk space is measured on the app path and an unreadable disk raises no alert', function () {
    $d = OverviewController::disk();
    expect($d)->not->toBeNull()->and($d['free'])->toBeGreaterThan(0)->and($d['total'])->toBeGreaterThanOrEqual($d['free']);
    expect(OverviewController::disk('/definitely/not/a/path'))->toBeNull();

    $this->actingAs($this->admin)->get('/admin')->assertInertia(fn (Assert $p) => $p->where('alerts', fn ($alerts) => collect($alerts)->every(fn ($a) => ! str_contains($a['text'], '0 GB free'))));
});

test('failed jobs and the 2FA reminder are not Command centre banners; failed jobs can still be cleared', function () {
    DB::table('failed_jobs')->insert(['uuid' => 'u-9', 'connection' => 'redis', 'queue' => 'default', 'payload' => json_encode(['displayName' => 'App\\Jobs\\SendChatPush', 'job' => 'x', 'data' => []]), 'exception' => "TypeError: bad client\nstack", 'failed_at' => now()]);

    $this->actingAs($this->admin)->get('/admin')->assertInertia(fn (Assert $p) => $p
        // Failed jobs (Admin → System) and the 2FA reminder are no longer Command centre banners: only what needs the master admin.
        ->where('alerts', fn ($alerts) => ! collect($alerts)->contains(fn ($a) => in_array($a['href'], ['/admin/system#failed-jobs', '/settings/security?setup=2fa#two-factor'], true))));

    DB::table('failed_jobs')->insert(['uuid' => 'u-10', 'connection' => 'redis', 'queue' => 'default', 'payload' => json_encode(['displayName' => 'X']), 'exception' => 'E', 'failed_at' => now()]);
    $this->actingAs($this->admin)->delete('/admin/system/failed-jobs')->assertRedirect();
    expect(DB::table('failed_jobs')->count())->toBe(0);
});
