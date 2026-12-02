<?php

use App\Jobs\RunExport;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Deal;
use App\Models\Export;
use App\Models\Message;
use App\Models\Pipeline;
use App\Models\User;
use App\Models\WaNumber;
use App\Support\Exports\Exports;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->owner = User::factory()->withWorkspace('Export Co')->create();
    $this->workspace = $this->owner->fresh()->currentWorkspace;
    $this->ws = fn (callable $fn) => app(CurrentWorkspace::class)->runAs($this->workspace, $fn);
    $this->number = ($this->ws)(fn () => WaNumber::factory()->create(['workspace_id' => $this->workspace->id, 'status' => 'connected']));
});

test('small deal exports download straight away as CSV or XLSX', function () {
    ($this->ws)(function () {
        Pipeline::ensureDefault();
        $p = Pipeline::first();
        $c = Contact::create(['phone' => '919800000001', 'name' => 'Asha']);
        Deal::create(['pipeline_id' => $p->id, 'stage_id' => $p->stages()->first()->id, 'title' => '=cmd|evil', 'value' => 5000, 'currency' => 'INR', 'contact_id' => $c->id, 'status' => 'open']);
    });

    $csv = $this->actingAs($this->owner)->get('/pipeline/export?format=csv')->assertOk();
    $body = $csv->streamedContent();
    expect($body)->toStartWith("\xEF\xBB\xBF")->toContain("'=cmd|evil")->toContain('+919800000001');

    $xlsx = $this->actingAs($this->owner)->get('/pipeline/export?format=xlsx')->assertOk();
    expect($xlsx->headers->get('content-disposition'))->toContain('.xlsx');
    expect(Export::where('kind', 'deals')->where('status', 'done')->count())->toBe(2);
});

test('large exports run in the background, notify in the bell and download for 24 hours', function () {
    Queue::fake();
    $campaign = ($this->ws)(function () {
        $c = (new Campaign)->forceFill(['workspace_id' => $this->workspace->id, 'name' => 'Diwali', 'kind' => 'bulk', 'status' => 'completed', 'number_ids' => []]);
        $c->save();
        foreach (range(1, 3) as $i) {
            CampaignRecipient::create(['campaign_id' => $c->id, 'workspace_id' => $this->workspace->id, 'phone' => '9198000000'.$i, 'status' => 'sent', 'sent_at' => now()]);
        }

        return $c;
    });

    $this->actingAs($this->owner)->from("/campaigns/{$campaign->id}")->get("/campaigns/{$campaign->id}/export?format=xlsx&background=1")->assertRedirect("/campaigns/{$campaign->id}");
    $export = Export::latest('id')->first();
    expect($export->status)->toBe('queued');
    Queue::assertPushed(RunExport::class);

    (new RunExport($export->id))->handle(app(CurrentWorkspace::class));
    $export->refresh();
    expect($export->status)->toBe('done')->and($export->rows)->toBe(3)->and($export->expires_at->diffInHours(now(), true))->toBeGreaterThan(23);
    expect($this->owner->notifications()->first()->data)->toMatchArray(['kind' => 'export_ready', 'url' => "/exports/{$export->id}/download"]);

    $this->actingAs($this->owner)->get("/exports/{$export->id}/download")->assertOk();
    $this->actingAs(User::factory()->create())->get("/exports/{$export->id}/download")->assertNotFound();

    $this->travel(25)->hours();
    $this->actingAs($this->owner)->get("/exports/{$export->id}/download")->assertRedirect('/exports');
    expect(Exports::prune())->toBe(1)->and(Export::count())->toBe(0);
});

test('chat transcripts export as PDF and TXT', function () {
    $conv = ($this->ws)(function () {
        $c = Conversation::create(['wa_number_id' => $this->number->id, 'phone' => '919811111111', 'name' => 'Ravi', 'status' => 'open', 'last_message_at' => now()]);
        Message::create(['wa_number_id' => $this->number->id, 'direction' => 'in', 'type' => 'text', 'body' => 'नमस्ते, price?', 'remote_phone' => '919811111111', 'status' => 'received', 'source' => 'inbound']);
        Message::create(['wa_number_id' => $this->number->id, 'direction' => 'out', 'type' => 'text', 'body' => 'Rs 499 only', 'remote_phone' => '919811111111', 'status' => 'sent', 'source' => 'inbox', 'sent_by' => $this->owner->id]);

        return $c;
    });
    expect(($this->ws)(fn () => $conv->messages()->count()))->toBe(2);

    $txt = $this->actingAs($this->owner)->get("/live-chat/{$conv->id}/transcript?format=txt")->assertOk();
    expect($txt->streamedContent())->toContain('Ravi: नमस्ते, price?')->toContain($this->owner->name.': Rs 499 only');
    $pdf = $this->actingAs($this->owner)->get("/live-chat/{$conv->id}/transcript?format=pdf")->assertOk();
    expect($pdf->streamedContent())->toStartWith('%PDF');
});

test('admins export the audit log; workspace users cannot', function () {
    $admin = User::factory()->superAdmin()->create();
    \App\Support\Audit::log('test.thing', null, ['x' => 1]);
    $r = $this->actingAs($admin)->get('/admin/audit-logs/export?format=csv&action=test')->assertOk();
    expect($r->streamedContent())->toContain('test.thing');
    $this->actingAs($this->owner)->get('/admin/audit-logs/export')->assertForbidden();
});
