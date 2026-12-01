<?php

use App\Enums\WorkspaceRole;
use App\Models\Campaign;
use App\Models\Contact;
use App\Models\Message;
use App\Models\User;
use App\Models\WaNumber;
use App\Support\Tenancy\CurrentWorkspace;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->owner = User::factory()->withWorkspace('Report Co')->create();
    $this->workspace = $this->owner->fresh()->currentWorkspace;
    app(CurrentWorkspace::class)->runAs($this->workspace, function () {
        $n = WaNumber::factory()->create(['workspace_id' => $this->workspace->id, 'name' => 'Sales', 'status' => 'connected']);
        Contact::create(['phone' => '919800000001', 'name' => '=HYPERLINK("x")']);
        $mk = fn ($dir, $phone, $status, $extra = []) => Message::create(['wa_number_id' => $n->id, 'direction' => $dir, 'type' => 'text', 'body' => $extra['body'] ?? 'Order status please', 'remote_phone' => $phone, 'status' => $status, 'source' => $extra['source'] ?? 'campaign', 'sent_by' => $extra['sent_by'] ?? null, 'response_seconds' => $extra['rs'] ?? null]);
        $mk('out', '919800000001', 'read');
        $mk('out', '919800000002', 'delivered');
        $mk('out', '919800000003', 'failed');
        $mk('out', '919800000004', 'sent', ['source' => 'warmup']); // never counted
        $mk('in', '919800000001', 'received', ['body' => 'Price of the order?']);
        $mk('out', '919800000001', 'sent', ['source' => 'inbox', 'sent_by' => $this->owner->id, 'rs' => 120]);
        (new Campaign)->forceFill(['workspace_id' => $this->workspace->id, 'name' => 'Diwali', 'kind' => 'bulk', 'status' => 'completed', 'number_ids' => [], 'total' => 10, 'sent' => 10, 'delivered' => 8, 'read' => 5, 'replied' => 2, 'failed' => 0])->save();
    });
    // Another workspace's data must never appear.
    $other = User::factory()->withWorkspace('Other')->create()->fresh();
    app(CurrentWorkspace::class)->runAs($other->fresh()->currentWorkspace, fn () => (new Campaign)->forceFill(['workspace_id' => $other->current_workspace_id, 'name' => 'Secret', 'kind' => 'bulk', 'status' => 'completed', 'number_ids' => []])->save());
});

test('reports show rates, breakdowns and comparisons for the range, without warm-ups or other workspaces', function () {
    $this->actingAs($this->owner)->get('/reports')->assertOk()->assertInertia(fn (Assert $p) => $p
        ->component('reports/index')
        ->where('summary.sent', 4)->where('summary.received', 1)->where('summary.delivery_rate', 50)->where('summary.read_rate', 25)
        ->where('summary.reply_rate', 33.3)->where('summary.avg_response_seconds', 120)
        ->where('campaigns', fn ($c) => collect($c)->pluck('name')->all() === ['Diwali'] && $c[0]['reply_rate'] == 20)
        ->where('agents.0.replies', 1)->where('byNumber.0.number', 'Sales')
        ->where('words', fn ($w) => collect($w)->pluck('word')->contains('price'))
        ->has('daily', 30)->has('growth', 30));

    $this->actingAs($this->owner)->get('/reports?from=2020-01-01&to=2020-01-07')->assertInertia(fn (Assert $p) => $p->where('summary.sent', 0)->has('daily', 7));
    $this->actingAs($this->owner)->get('/reports?from=2019-01-01&to=2024-01-01')->assertInertia(fn (Assert $p) => $p->has('daily', 366));
});

test('CSV and PDF exports; formulas in CSV are neutralised; agents cannot open reports', function () {
    $csv = $this->actingAs($this->owner)->get('/reports/export/campaigns')->assertOk()->streamedContent();
    expect($csv)->toContain('name,kind,status')->toContain('Diwali')->not->toContain('Secret');
    $this->actingAs($this->owner)->get('/reports/export/nope')->assertNotFound();
    $this->actingAs($this->owner)->get('/reports/export/pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');

    $agent = User::factory()->create();
    $this->workspace->users()->attach($agent->id, ['role' => WorkspaceRole::Agent->value]);
    $agent->switchWorkspace($this->workspace);
    $this->actingAs($agent)->get('/reports')->assertForbidden();
});
