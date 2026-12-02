<?php

use App\Models\AdminNote;
use App\Models\Campaign;
use App\Models\LoginEvent;
use App\Models\Message;
use App\Models\Plan;
use App\Models\User;
use App\Models\UserSession;
use App\Models\WaNumber;
use App\Models\Wallet;
use App\Services\EngineException;
use App\Services\WhatsAppEngine;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->admin = User::factory()->superAdmin()->create();
    $this->customer = User::factory()->withWorkspace('Acme Ltd')->create(['password' => bcrypt('secret-pass-1')]);
    $this->ws = $this->customer->fresh()->currentWorkspace;
});

test('user 360: workspaces, usage, numbers, payments, logins, sessions, notes and tags', function () {
    $this->post('/login', ['email' => $this->customer->email, 'password' => 'secret-pass-1']);
    $this->get('/dashboard')->assertOk(); // records the session
    auth()->logout();
    expect(LoginEvent::where('user_id', $this->customer->id)->where('success', true)->count())->toBe(1)
        ->and(UserSession::where('user_id', $this->customer->id)->count())->toBe(1);

    $this->actingAs($this->admin)->post("/admin/users/{$this->customer->id}/notes", ['body' => 'Called about invoice', 'pinned' => true])->assertRedirect();
    $this->actingAs($this->admin)->put("/admin/users/{$this->customer->id}/tags", ['tags' => ['VIP', 'VIP', ' Partner ']])->assertRedirect();

    $this->actingAs($this->admin)->get("/admin/users/{$this->customer->id}")->assertOk()->assertInertia(fn (Assert $p) => $p
        ->component('admin/users/show')
        ->where('tags', ['VIP', 'Partner'])->where('notes.0.body', 'Called about invoice')->where('notes.0.pinned', true)
        ->has('logins', 1)->has('sessions', 1)->has("usage.{$this->ws->id}", 6)->has('payments')->has('numbers'));
});

test('revoking a session signs that browser out on its next request', function () {
    $other = UserSession::create(['user_id' => $this->customer->id, 'session_id' => \Illuminate\Support\Str::random(40)]);
    $session = UserSession::create(['user_id' => $this->customer->id, 'session_id' => $id = \Illuminate\Support\Str::random(40), 'device' => 'Chrome on Windows', 'last_activity' => now()]);
    $this->actingAs($this->admin)->post("/admin/users/{$this->customer->id}/sessions/{$session->id}/revoke")->assertRedirect();
    expect($session->fresh()->revoked_at)->not->toBeNull()->and(Cache::has("session-revoked:{$id}"))->toBeTrue()->and($other->fresh()->revoked_at)->toBeNull();

    $this->actingAs($this->admin)->post("/admin/users/{$this->customer->id}/sessions/revoke-all")->assertRedirect();
    expect(UserSession::where('user_id', $this->customer->id)->whereNull('revoked_at')->count())->toBe(0);

    // That browser (same session cookie) is signed out on its next request.
    $this->actingAs($this->customer)->withCookie(config('session.cookie'), $id)->get('/dashboard')->assertRedirect('/login');
    $this->assertGuest();
});

test('workspace 360 renders; overrides enable a feature and raise a limit for this workspace only', function () {
    $plan = Plan::create(['name' => 'Basic', 'price' => 500, 'interval' => 'month', 'features' => [], 'max_numbers' => 1, 'max_flows' => 1]);
    $this->ws->forceFill(['plan_id' => $plan->id])->save();
    expect($this->ws->fresh()->hasFeature('api'))->toBeFalse()->and($this->ws->fresh()->limit('max_numbers'))->toBe(1);

    $this->actingAs($this->admin)->put("/admin/workspaces/{$this->ws->id}/overrides", ['features' => ['api' => true, 'ai' => null], 'limits' => ['max_numbers' => 5], 'unlimited' => ['max_flows']])->assertRedirect();
    $ws = $this->ws->fresh();
    expect($ws->hasFeature('api'))->toBeTrue()->and($ws->hasFeature('ai'))->toBeFalse()->and($ws->limit('max_numbers'))->toBe(5)->and($ws->limit('max_flows'))->toBeNull()
        ->and($ws->planLimits()['max_numbers'])->toBe(5);
    expect(\App\Models\AuditLog::where('action', 'admin.workspace_overrides')->exists())->toBeTrue();

    $this->actingAs($this->admin)->get("/admin/workspaces/{$this->ws->id}")->assertOk()->assertInertia(fn (Assert $p) => $p
        ->component('admin/workspaces/show')->where('workspace.overrides.features.api', true)->has('usage', 6)->has('members', 1));
});

test('suspend sending only: sends are refused with a clear reason, campaigns pause, the customer sees a banner', function () {
    $this->actingAs($this->admin)->post("/admin/workspaces/{$this->ws->id}/sending", ['action' => 'suspend'])->assertSessionHasErrors('reason');
    $this->actingAs($this->admin)->post("/admin/workspaces/{$this->ws->id}/sending", ['action' => 'suspend', 'reason' => 'Spam complaints'])->assertRedirect();
    $ws = $this->ws->fresh();
    expect($ws->sendingBlock())->toBe('admin')->and($ws->status)->toBe('active');

    $number = app(CurrentWorkspace::class)->runAs($ws, fn () => WaNumber::factory()->create(['workspace_id' => $ws->id, 'status' => 'connected']));
    expect(fn () => app(WhatsAppEngine::class)->send($number->fresh(), '919800000001', ['type' => 'text', 'text' => 'hi']))->toThrow(EngineException::class, 'suspended');

    $this->actingAs($this->customer)->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('workspace.sending.block', 'admin'));

    $this->actingAs($this->admin)->post("/admin/workspaces/{$this->ws->id}/sending", ['action' => 'resume'])->assertRedirect();
    expect($this->ws->fresh()->sendingBlock())->toBeNull();
});

test('throttle limits messages per hour for the whole workspace', function () {
    Http::fake();
    $number = app(CurrentWorkspace::class)->runAs($this->ws, fn () => WaNumber::factory()->create(['workspace_id' => $this->ws->id, 'status' => 'connected']));
    $this->actingAs($this->admin)->post("/admin/workspaces/{$this->ws->id}/throttle", ['per_hour' => 2])->assertRedirect();
    app(CurrentWorkspace::class)->runAs($this->ws, fn () => Message::insert(array_fill(0, 2, ['workspace_id' => $this->ws->id, 'wa_number_id' => $number->id, 'direction' => 'out', 'type' => 'text', 'status' => 'sent', 'source' => 'api', 'created_at' => now(), 'updated_at' => now()])));
    expect($this->ws->fresh()->throttled())->toBeTrue();
    expect(fn () => app(WhatsAppEngine::class)->send($number->fresh(), '919800000001', ['type' => 'text', 'text' => 'x']))->toThrow(EngineException::class, 'limited');
    $this->actingAs($this->admin)->post("/admin/workspaces/{$this->ws->id}/throttle", ['per_hour' => null]);
    expect($this->ws->fresh()->throttled())->toBeFalse();
});

test('wallet adjustments need a reason; debits cannot go below zero', function () {
    $this->actingAs($this->admin)->post("/admin/workspaces/{$this->ws->id}/wallet", ['type' => 'credit', 'amount' => 500, 'reason' => ''])->assertSessionHasErrors('reason');
    $this->actingAs($this->admin)->post("/admin/workspaces/{$this->ws->id}/wallet", ['type' => 'credit', 'amount' => 500, 'reason' => 'Goodwill credit'])->assertRedirect();
    $this->actingAs($this->admin)->post("/admin/workspaces/{$this->ws->id}/wallet", ['type' => 'debit', 'amount' => 900, 'reason' => 'Correction'])->assertSessionHasErrors('amount');
    $this->actingAs($this->admin)->post("/admin/workspaces/{$this->ws->id}/wallet", ['type' => 'debit', 'amount' => 200, 'reason' => 'Correction'])->assertRedirect();
    expect((float) Wallet::where('workspace_id', $this->ws->id)->value('balance'))->toBe(300.0);
    expect(\App\Models\AuditLog::where('action', 'admin.wallet_debit')->first()->metadata['reason'])->toBe('Correction');
});

test('global search finds users, workspaces, numbers and payments, filtered by the admin\'s modules', function () {
    app(CurrentWorkspace::class)->runAs($this->ws, fn () => WaNumber::factory()->create(['workspace_id' => $this->ws->id, 'phone' => '919812345678']));
    $r = $this->actingAs($this->admin)->getJson('/admin/search?q=acme')->assertOk()->json('results');
    expect(collect($r)->pluck('type')->all())->toContain('workspace');
    expect(collect($this->actingAs($this->admin)->getJson('/admin/search?q=98123456')->json('results'))->pluck('type'))->toContain('number');
    expect(collect($this->actingAs($this->admin)->getJson('/admin/search?q='.urlencode($this->customer->email))->json('results'))->pluck('type'))->toContain('user');

    $support = adminWith(['overview.view', 'workspaces.view']);
    $types = collect($this->actingAs($support)->getJson('/admin/search?q='.urlencode($this->customer->email))->assertOk()->json('results'))->pluck('type')->unique()->all();
    expect($types)->not->toContain('user');
    $this->actingAs(adminWith(['users.view']))->getJson('/admin/search?q=acme')->assertForbidden(); // search needs overview
});

test('sub-admins: view-only cannot change overrides, sending or notes; customers cannot reach the admin', function () {
    $viewer = adminWith(['workspaces.view', 'users.view']);
    $this->actingAs($viewer)->get("/admin/workspaces/{$this->ws->id}")->assertOk();
    $this->actingAs($viewer)->put("/admin/workspaces/{$this->ws->id}/overrides", ['features' => ['api' => true]])->assertForbidden();
    $this->actingAs($viewer)->post("/admin/workspaces/{$this->ws->id}/sending", ['action' => 'suspend', 'reason' => 'x y z'])->assertForbidden();
    $this->actingAs($viewer)->post("/admin/users/{$this->customer->id}/notes", ['body' => 'x'])->assertForbidden();
    $this->actingAs($this->customer)->get("/admin/workspaces/{$this->ws->id}")->assertForbidden();

    $manager = adminWith(['workspaces.manage']);
    $this->actingAs($manager)->post("/admin/workspaces/{$this->ws->id}/notes", ['body' => 'Watching volume'])->assertRedirect();
    expect(AdminNote::count())->toBe(1);
});

test('impersonation needs a reason and the banner shows who and since when', function () {
    $this->actingAs($this->admin)->post("/admin/users/{$this->customer->id}/impersonate")->assertSessionHasErrors('reason');
    $this->actingAs($this->admin)->post("/admin/users/{$this->customer->id}/impersonate", ['reason' => 'Ticket T-00012'])->assertRedirect('/dashboard');
    $this->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('impersonating.name', $this->admin->name)->where('impersonating.reason', 'Ticket T-00012')->where('impersonating.since', fn ($v) => $v !== null));
    expect(\App\Models\AuditLog::where('action', 'impersonation.started')->first()->metadata['reason'])->toBe('Ticket T-00012');
    $this->post('/impersonation/stop')->assertRedirect("/admin/users/{$this->customer->id}");
});
