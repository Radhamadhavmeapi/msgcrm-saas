<?php

use App\Enums\WorkspaceRole;
use App\Events\NumberUpdated;
use App\Models\AuditLog;
use App\Models\Message;
use App\Models\User;
use App\Models\WaNumber;
use App\Support\Engine\Signature;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->owner = User::factory()->withWorkspace('Owner Co')->create();
    $this->workspace = $this->owner->fresh()->currentWorkspace;
    Http::fake(['engine.test/*' => Http::response(['status' => 'connecting', 'wa_message_id' => 'WAID-1'], 202)]);
});

function numberIn($workspace, array $attrs = []): WaNumber
{
    return app(CurrentWorkspace::class)->runAs($workspace, fn () => WaNumber::factory()->create(['workspace_id' => $workspace->id, ...$attrs]));
}

test('owner connects a number by QR; the engine call is signed', function () {
    $this->actingAs($this->owner)->post('/numbers', ['method' => 'qr', 'name' => 'Sales'])->assertRedirect();

    $number = WaNumber::withoutGlobalScopes()->first();
    expect($number)->workspace_id->toBe($this->workspace->id)->status->toBe('connecting')->name->toBe('Sales');

    Http::assertSent(function (Request $r) use ($number) {
        $path = parse_url($r->url(), PHP_URL_PATH);

        return $path === '/numbers'
            && $r['number_id'] === $number->id && $r['method'] === 'qr'
            && Signature::verify('test-engine-secret', $r->header('X-Engine-Timestamp')[0] ?? null, $r->header('X-Engine-Signature')[0] ?? null, 'POST', $path, $r->body());
    });
    expect(AuditLog::where('action', 'number.created')->exists())->toBeTrue();
});

test('pairing needs a phone; 10-digit Indian numbers get +91', function () {
    $this->actingAs($this->owner)->post('/numbers', ['method' => 'pairing_code'])->assertSessionHasErrors('phone');

    $this->actingAs($this->owner)->post('/numbers', ['method' => 'pairing_code', 'phone' => '98765 43210'])->assertRedirect();

    Http::assertSent(fn (Request $r) => $r['method'] === 'pairing_code' && $r['phone'] === '919876543210');
});

test('the plan allows 2 numbers by default', function () {
    numberIn($this->workspace, ['first_linked_at' => now()]);
    numberIn($this->workspace, ['first_linked_at' => now()]);

    $this->actingAs($this->owner)->post('/numbers', ['method' => 'qr'])->assertSessionHasErrors('method');
    expect(WaNumber::withoutGlobalScopes()->count())->toBe(2);

    $this->actingAs($this->owner)->get('/numbers')->assertInertia(fn (Assert $p) => $p->where('canAdd', false)->where('limit', 2));
});

test('a removed number frees its slot', function () {
    $a = numberIn($this->workspace, ['first_linked_at' => now()]);
    numberIn($this->workspace, ['first_linked_at' => now()]);

    $this->actingAs($this->owner)->delete("/numbers/{$a->id}")->assertRedirect('/numbers');
    expect(WaNumber::withoutGlobalScopes()->withTrashed()->find($a->id)->trashed())->toBeTrue();
    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), "/numbers/{$a->id}/logout"));

    $this->actingAs($this->owner)->post('/numbers', ['method' => 'qr'])->assertRedirect();
    expect(WaNumber::withoutGlobalScopes()->whereNull('deleted_at')->count())->toBe(2);
});

test('agents can view numbers but not manage them', function () {
    $agent = User::factory()->create();
    $this->workspace->users()->attach($agent->id, ['role' => WorkspaceRole::Agent->value]);
    legacyAgentPermissions($this->workspace);
    $agent->switchWorkspace($this->workspace);
    $n = numberIn($this->workspace);

    $this->actingAs($agent)->get('/numbers')->assertOk()->assertInertia(fn (Assert $p) => $p->where('canManage', false));
    $this->actingAs($agent)->post('/numbers', ['method' => 'qr'])->assertForbidden();
    $this->actingAs($agent)->post("/numbers/{$n->id}/logout")->assertForbidden();
    $this->actingAs($agent)->delete("/numbers/{$n->id}")->assertForbidden();
});

test("another workspace's number is invisible and untouchable", function () {
    $other = User::factory()->withWorkspace('Rival')->create();
    $theirs = numberIn($other->fresh()->currentWorkspace, ['name' => 'Their line']);

    $this->actingAs($this->owner)->get('/numbers')->assertInertia(fn (Assert $p) => $p->where('numbers', []));
    $this->actingAs($this->owner)->get("/numbers/{$theirs->id}")->assertNotFound();
    $this->actingAs($this->owner)->patch("/numbers/{$theirs->id}", ['name' => 'Mine now'])->assertNotFound();
    $this->actingAs($this->owner)->post("/numbers/{$theirs->id}/logout")->assertNotFound();
    $this->actingAs($this->owner)->post("/numbers/{$theirs->id}/reconnect")->assertNotFound();
    $this->actingAs($this->owner)->post("/numbers/{$theirs->id}/connect", ['method' => 'qr'])->assertNotFound();
    $this->actingAs($this->owner)->post("/numbers/{$theirs->id}/test-message", ['to' => '919876543210', 'text' => 'x'])->assertNotFound();
    $this->actingAs($this->owner)->delete("/numbers/{$theirs->id}")->assertNotFound();

    expect($theirs->fresh()->name)->toBe('Their line');
    Http::assertNothingSent();
});

test('an unreachable engine marks the number and tells the user', function () {
    Http::fake(fn () => throw new ConnectionException('down'));

    $this->actingAs($this->owner)->post('/numbers', ['method' => 'qr'])->assertRedirect();

    expect(WaNumber::withoutGlobalScopes()->first())->status->toBe('disconnected')->last_error->toBe('engine_unreachable');
});

test('rename and caps are saved and audited', function () {
    $n = numberIn($this->workspace);

    $this->actingAs($this->owner)->patch("/numbers/{$n->id}", ['name' => 'Support', 'hourly_cap' => 60, 'daily_cap' => 500])->assertRedirect();

    expect($n->fresh())->name->toBe('Support')->hourly_cap->toBe(60)->daily_cap->toBe(500);
    expect(AuditLog::where('action', 'number.updated')->exists())->toBeTrue();
});

test('logout calls the engine and marks the number logged out', function () {
    $n = numberIn($this->workspace, ['status' => 'connected', 'phone' => '919876543210']);

    $this->actingAs($this->owner)->post("/numbers/{$n->id}/logout")->assertRedirect();

    expect($n->fresh()->status)->toBe('logged_out');
    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), "/numbers/{$n->id}/logout"));
});

test('test message needs a connected number and is stored as outgoing', function () {
    $off = numberIn($this->workspace);
    $on = numberIn($this->workspace, ['status' => 'connected', 'phone' => '919876543210']);

    $this->actingAs($this->owner)->post("/numbers/{$off->id}/test-message", ['to' => '+91 98765 11111', 'text' => 'hi'])->assertSessionHasErrors('to');
    $this->actingAs($this->owner)->post("/numbers/{$on->id}/test-message", ['to' => '+91 98765 11111', 'text' => 'hi'])->assertRedirect();

    $msg = Message::withoutGlobalScopes()->first();
    expect($msg)->direction->toBe('out')->wa_message_id->toBe('WAID-1')->remote_phone->toBe('919876511111')->workspace_id->toBe($this->workspace->id);
});

test('usage counts numbers for the sidebar meter', function () {
    numberIn($this->workspace, ['first_linked_at' => now()]);
    numberIn($this->workspace, ['status' => 'waiting_qr']); // never scanned: not counted

    $this->actingAs($this->owner)->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('workspace.usage.numbers', 1)->where('workspace.plan.max_numbers', 2));
});

test('stale linking attempts expire so the UI offers to link again', function () {
    Event::fake([NumberUpdated::class]);
    $stale = numberIn($this->workspace, ['status' => 'qr']);
    $fresh = numberIn($this->workspace, ['status' => 'pairing']);
    $live = numberIn($this->workspace, ['status' => 'connected']);
    WaNumber::withoutGlobalScopes()->whereIn('id', [$stale->id, $live->id])->update(['updated_at' => now()->subMinutes(10)]);

    $this->artisan('numbers:expire-linking')->assertSuccessful();

    expect($stale->fresh())->status->toBe('waiting_qr')->last_error->toBe('qr_timeout') // never linked: still waiting for its first scan
        ->and($fresh->fresh()->status)->toBe('pairing')
        ->and($live->fresh()->status)->toBe('connected');
});

test('unscanned "Waiting for QR scan" numbers: not counted, reused on Add (never a duplicate), no health score, removed after 24 h', function () {
    numberIn($this->workspace, ['first_linked_at' => now()]);
    $waiting = numberIn($this->workspace, ['status' => 'waiting_qr', 'phone' => null, 'connect_method' => 'qr']);

    $this->actingAs($this->owner)->get('/numbers')->assertInertia(fn (Assert $p) => $p->where('canAdd', true)
        ->where('numbers', fn ($n) => collect($n)->firstWhere('id', $waiting->id)['unlinked'] === true));
    $this->actingAs($this->owner)->post('/numbers', ['method' => 'qr'])->assertRedirect();
    expect(WaNumber::withoutGlobalScopes()->whereNull('deleted_at')->count())->toBe(2); // the waiting one was reused

    $this->travel(25)->hours();
    $this->artisan('numbers:prune-unlinked')->assertSuccessful();
    expect(WaNumber::withoutGlobalScopes()->whereNull('deleted_at')->pluck('id')->all())->not->toContain($waiting->id)->toHaveCount(1);
});
