<?php

use App\Enums\WorkspaceRole;
use App\Jobs\DealSequenceStep;
use App\Models\AuditLog;
use App\Models\Contact;
use App\Models\ContactTask;
use App\Models\Deal;
use App\Models\DealActivity;
use App\Models\DealFile;
use App\Models\MessageTemplate;
use App\Models\Pipeline;
use App\Models\Plan;
use App\Models\Product;
use App\Models\Tag;
use App\Models\User;
use App\Models\WaNumber;
use App\Support\Crm\Deals;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->owner = User::factory()->withWorkspace('Patel Sweets')->create();
    $this->ws = $this->owner->fresh()->currentWorkspace;
    $this->in = fn (callable $fn) => app(CurrentWorkspace::class)->runAs($this->ws, $fn);
    $this->member = function (WorkspaceRole $role): User {
        $u = User::factory()->create();
        $this->ws->users()->attach($u->id, ['role' => $role->value]);
        $role === WorkspaceRole::Agent && legacyAgentPermissions($this->ws);
        $u->switchWorkspace($this->ws);

        return $u->fresh();
    };
    $this->sent = [];
    $this->hooks = [];
    Http::fake(function (Request $r) {
        if (str_contains($r->url(), 'engine.test')) {
            str_ends_with(parse_url($r->url(), PHP_URL_PATH), '/messages') && $this->sent[] = $r->data();

            return Http::response(['wa_message_id' => uniqid('W')], 202);
        }
        $this->hooks[] = $r;

        return Http::response(['ok' => true], 200);
    });
    $this->pipeline = ($this->in)(fn () => Pipeline::ensureDefault()->load('stages'));
    $this->stage = fn (string $type, int $nth = 0) => $this->pipeline->stages->where('type', $type)->values()[$nth];
    $this->contact = ($this->in)(fn () => Contact::create(['phone' => '919800000001', 'name' => 'Asha Rao']));
    $this->number = ($this->in)(fn () => WaNumber::factory()->create(['workspace_id' => $this->ws->id, 'status' => 'connected']));
});

test('default pipeline with stages; create a deal, move it, close it with a reason; all on the timeline', function () {
    expect($this->pipeline->stages->pluck('type')->all())->toBe(['open', 'open', 'open', 'open', 'won', 'lost']);

    $this->actingAs($this->owner)->post('/deals', ['title' => 'Diwali hampers', 'stage_id' => ($this->stage)('open')->id, 'contact_id' => $this->contact->id, 'value' => 25000, 'expected_close_on' => now()->addWeek()->toDateString()])->assertRedirect()->assertSessionHasNoErrors();
    $deal = Deal::withoutGlobalScopes()->firstOrFail();
    expect($deal)->status->toBe('open')->owner_id->toBe($this->owner->id)->currency->toBe('INR')
        ->and($deal->weightedValue())->toBe(2500.0); // 10% stage probability

    $this->actingAs($this->owner)->post("/deals/{$deal->id}/move", ['stage_id' => ($this->stage)('open', 2)->id])->assertRedirect();
    expect($deal->fresh())->status->toBe('open')->and($deal->fresh()->effectiveProbability())->toBe(60);

    $this->actingAs($this->owner)->post("/deals/{$deal->id}/move", ['stage_id' => ($this->stage)('lost')->id, 'reason' => 'Too expensive'])->assertRedirect();
    expect($deal->fresh())->status->toBe('lost')->close_reason->toBe('Too expensive')->closed_at->not->toBeNull();

    $this->actingAs($this->owner)->post("/deals/{$deal->id}/move", ['stage_id' => ($this->stage)('open')->id])->assertRedirect();
    expect($deal->fresh())->status->toBe('open')->closed_at->toBeNull()->close_reason->toBeNull();

    expect(DealActivity::withoutGlobalScopes()->where('deal_id', $deal->id)->pluck('type')->all())->toBe(['created', 'stage', 'lost', 'reopened']);
    $this->actingAs($this->owner)->get("/deals/{$deal->id}")->assertInertia(fn (Assert $p) => $p->component('pipeline/deal')->where('deal.title', 'Diwali hampers')->where('contact.id', $this->contact->id)->has('timeline', 4));
});

test('line items: qty x price, discount, GST; the deal value becomes the grand total', function () {
    $deal = ($this->in)(fn () => Deal::create(['pipeline_id' => $this->pipeline->id, 'stage_id' => ($this->stage)('open')->id, 'title' => 'Gift boxes', 'status' => 'open', 'value' => 1]));
    $p = ($this->in)(fn () => Product::create(['name' => 'Hamper', 'price' => 1000, 'tax_rate' => 12]));
    $this->actingAs($this->owner)->put("/deals/{$deal->id}/items", ['items' => [
        ['product_id' => $p->id, 'name' => 'Hamper', 'quantity' => 10, 'unit_price' => 1000, 'discount_pct' => 10, 'tax_rate' => 12],
        ['product_id' => null, 'name' => 'Delivery', 'quantity' => 1, 'unit_price' => 200, 'discount_pct' => 0, 'tax_rate' => 18],
    ]])->assertRedirect()->assertSessionHasNoErrors();
    $deal->refresh()->load('items');
    // 10 x 1000 - 10% = 9000 + 12% = 10080; 200 + 18% = 236 -> 10316
    expect((float) $deal->value)->toBe(10316.0)->and(Deals::totals($deal))->toBe(['subtotal' => 10200.0, 'discount' => 1000.0, 'tax' => 1116.0, 'total' => 10316.0]);
});

test('board columns carry count, total and weighted value; list filters, sorting, bulk actions and CSV export', function () {
    $mk = fn (string $title, int $value, $stage, array $extra = []) => ($this->in)(fn () => Deal::create(['pipeline_id' => $this->pipeline->id, 'stage_id' => $stage->id, 'title' => $title, 'value' => $value, 'status' => $stage->type, ...$extra]));
    $agent = ($this->member)(WorkspaceRole::Agent);
    $mk('A', 10000, ($this->stage)('open'), ['owner_id' => $agent->id, 'source' => 'qr']);
    $mk('B', 30000, ($this->stage)('open'));
    $mk('C', 50000, ($this->stage)('open', 3));

    $this->actingAs($this->owner)->get('/pipeline')->assertInertia(fn (Assert $p) => $p->component('pipeline/board')
        ->where('columns.0.count', 2)->where('columns.0.total', 40000)->where('columns.0.weighted', 4000)
        ->where('columns.3.total', 50000)->where('columns.3.weighted', 40000));

    $this->actingAs($this->owner)->get('/pipeline/list?value_min=20000&sort=value&dir=asc')->assertInertia(fn (Assert $p) => $p->has('deals.data', 2)->where('deals.data.0.title', 'B')->where('totals.value', 80000));
    $this->actingAs($this->owner)->get("/pipeline/list?owner={$agent->id}")->assertInertia(fn (Assert $p) => $p->has('deals.data', 1)->where('deals.data.0.title', 'A'));
    $this->actingAs($this->owner)->get('/pipeline/list?source=qr')->assertInertia(fn (Assert $p) => $p->has('deals.data', 1));

    $csv = $this->actingAs($this->owner)->get('/pipeline/export?value_min=20000')->assertOk()->streamedContent();
    expect($csv)->toContain('title,value')->toContain(',B,')->not->toContain(',A,');

    $ids = Deal::withoutGlobalScopes()->pluck('id')->all();
    $tag = ($this->in)(fn () => Tag::create(['name' => 'Corporate', 'color' => '#ff0000']));
    $this->actingAs($this->owner)->post('/deals/bulk', ['ids' => $ids, 'action' => 'owner', 'value' => $agent->id])->assertRedirect();
    $this->actingAs($this->owner)->post('/deals/bulk', ['ids' => $ids, 'action' => 'tag', 'value' => $tag->id])->assertRedirect();
    $this->actingAs($this->owner)->post('/deals/bulk', ['ids' => $ids, 'action' => 'stage', 'value' => ($this->stage)('won')->id])->assertRedirect();
    expect(Deal::withoutGlobalScopes()->where('owner_id', $agent->id)->where('status', 'won')->count())->toBe(3)
        ->and(\DB::table('deal_tag')->count())->toBe(3);
    $this->actingAs($this->owner)->post('/deals/bulk', ['ids' => $ids, 'action' => 'delete'])->assertRedirect();
    expect(Deal::withoutGlobalScopes()->whereNull("deleted_at")->count())->toBe(0);
});

test('stage automations: template, owner, task, tag, sequence and webhook run when a deal enters the stage', function () {
    Queue::fake([DealSequenceStep::class]);
    $tpl = ($this->in)(fn () => MessageTemplate::create(['name' => 'Proposal', 'type' => 'text', 'body' => 'Hi {{first_name}}, here is your proposal for {{deal}}.']));
    $tag = ($this->in)(fn () => Tag::create(['name' => 'Hot', 'color' => '#ff0000']));
    $agent = ($this->member)(WorkspaceRole::Agent);
    $stage = ($this->stage)('open', 2);
    $stage->update(['automations' => [
        ['type' => 'send_template', 'template_id' => $tpl->id],
        ['type' => 'assign_owner', 'user_id' => $agent->id],
        ['type' => 'create_task', 'title' => 'Follow up proposal', 'due_days' => 2],
        ['type' => 'add_tag', 'tag_id' => $tag->id],
        ['type' => 'sequence', 'steps' => [['template_id' => $tpl->id, 'delay_hours' => 24], ['template_id' => $tpl->id, 'delay_hours' => 48]]],
        ['type' => 'webhook', 'url' => 'https://93.184.216.34/crm-hook'],
    ]]);
    $deal = ($this->in)(fn () => Deal::create(['pipeline_id' => $this->pipeline->id, 'stage_id' => ($this->stage)('open')->id, 'contact_id' => $this->contact->id, 'title' => 'Hampers', 'status' => 'open']));

    $this->actingAs($this->owner)->post("/deals/{$deal->id}/move", ['stage_id' => $stage->id])->assertRedirect();

    expect($this->sent)->toHaveCount(1)->and($this->sent[0]['text'])->toBe('Hi Asha, here is your proposal for Hampers.');
    expect($deal->fresh()->owner_id)->toBe($agent->id);
    expect(ContactTask::withoutGlobalScopes()->where('deal_id', $deal->id)->first())->title->toBe('Follow up proposal')->user_id->toBe($agent->id);
    expect($deal->tags()->pluck('tags.id')->all())->toBe([$tag->id])->and($this->contact->tags()->pluck('tags.id')->all())->toBe([$tag->id]);
    Queue::assertPushed(DealSequenceStep::class, 2);
    expect($this->hooks)->toHaveCount(1)->and(json_decode($this->hooks[0]->body(), true)['event'])->toBe('deal.stage_entered');
    expect(DealActivity::withoutGlobalScopes()->where('type', 'automation')->count())->toBe(6);

    // A sequence step does nothing once the deal has moved on.
    $deal->forceFill(['stage_id' => ($this->stage)('open', 3)->id, 'stage_entered_at' => now()->addMinute()])->save();
    (new DealSequenceStep($deal->id, $stage->id, $tpl->id, now()->timestamp))->handle(app(CurrentWorkspace::class));
    expect($this->sent)->toHaveCount(1);
});

test('quotation PDF and "send on WhatsApp" (document saved under the deal files)', function () {
    $deal = ($this->in)(fn () => Deal::create(['pipeline_id' => $this->pipeline->id, 'stage_id' => ($this->stage)('open')->id, 'contact_id' => $this->contact->id, 'title' => 'Hampers', 'status' => 'open', 'value' => 5000]));
    $pdf = $this->actingAs($this->owner)->get("/deals/{$deal->id}/quotation")->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
    expect(substr($pdf, 0, 4))->toBe('%PDF');

    $r = $this->actingAs($this->owner)->post("/deals/{$deal->id}/quotation/send", ['number_id' => $this->number->id]);
    $r->assertRedirect()->assertSessionHasNoErrors();
    expect($this->sent)->toHaveCount(1)->and($this->sent[0])->toMatchArray(['to' => '919800000001', 'type' => 'document'])
        ->and(DealFile::where('deal_id', $deal->id)->count())->toBe(1)
        ->and(DealActivity::withoutGlobalScopes()->where('type', 'quotation')->exists())->toBeTrue();

    $this->contact->forceFill(['opted_out_at' => now()])->save();
    $this->actingAs($this->owner)->post("/deals/{$deal->id}/quotation/send", ['number_id' => $this->number->id])->assertSessionHasErrors('quotation');
});

test('sales reports: win rate, average deal, cycle, forecast, by owner and source', function () {
    $won = ($this->stage)('won');
    $lost = ($this->stage)('lost');
    ($this->in)(function () use ($won, $lost) {
        Deal::create(['pipeline_id' => $this->pipeline->id, 'stage_id' => $won->id, 'title' => 'W1', 'value' => 10000, 'status' => 'won', 'closed_at' => now(), 'source' => 'qr', 'owner_id' => $this->owner->id])->forceFill(['created_at' => now()->subDays(10)])->save();
        Deal::create(['pipeline_id' => $this->pipeline->id, 'stage_id' => $won->id, 'title' => 'W2', 'value' => 30000, 'status' => 'won', 'closed_at' => now(), 'source' => 'qr'])->forceFill(['created_at' => now()->subDays(20)])->save();
        Deal::create(['pipeline_id' => $this->pipeline->id, 'stage_id' => $lost->id, 'title' => 'L1', 'value' => 5000, 'status' => 'lost', 'closed_at' => now(), 'close_reason' => 'Too expensive', 'source' => 'link']);
        Deal::create(['pipeline_id' => $this->pipeline->id, 'stage_id' => ($this->stage)('open')->id, 'title' => 'O1', 'value' => 20000, 'status' => 'open', 'expected_close_on' => now()->addMonth()->startOfMonth()->addDays(3)->toDateString()]);
    });
    $this->actingAs($this->owner)->get('/pipeline/reports')->assertInertia(fn (Assert $p) => $p->component('pipeline/reports')
        ->where('kpis.win_rate', 67)->where('kpis.won_value', 40000)->where('kpis.avg_deal', 20000)->where('kpis.cycle_days', 15)
        ->where('kpis.open_value', 20000)->where('kpis.weighted', 2000)
        ->where('forecast', fn ($f) => collect($f)->firstWhere('month', now()->addMonth()->format('Y-m'))['expected'] == 20000)
        ->where('bySource', fn ($s) => collect($s)->firstWhere('key', 'qr')['won'] == 2 && collect($s)->firstWhere('key', 'link')['win_rate'] == 0)
        ->where('lostReasons.0.reason', 'Too expensive'));
});

test('pipeline settings: owners edit stages and automations; stages with deals cannot be removed; agents cannot change settings', function () {
    $p = $this->pipeline;
    $stages = $p->stages->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'color' => $s->color, 'probability' => $s->probability, 'type' => $s->type, 'automations' => []])->all();
    $stages[0]['name'] = 'Enquiry';
    $stages[0]['automations'] = [['type' => 'create_task', 'title' => 'Call within 1 hour', 'due_days' => 0]];
    $this->actingAs($this->owner)->put("/pipelines/{$p->id}", ['name' => 'Sales', 'stages' => $stages])->assertRedirect()->assertSessionHasNoErrors();
    expect($p->stages()->first())->name->toBe('Enquiry')->and($p->stages()->first()->automations[0]['type'])->toBe('create_task');

    ($this->in)(fn () => Deal::create(['pipeline_id' => $p->id, 'stage_id' => $stages[1]['id'], 'title' => 'X', 'status' => 'open']));
    $without = array_values(array_filter($stages, fn ($s) => $s['id'] !== $stages[1]['id']));
    $this->actingAs($this->owner)->put("/pipelines/{$p->id}", ['name' => 'Sales', 'stages' => $without])->assertSessionHasErrors('stages');
    $this->actingAs($this->owner)->delete("/pipelines/{$p->id}")->assertSessionHasErrors('pipeline');

    $this->actingAs($this->owner)->post('/pipelines', ['name' => 'Admissions'])->assertRedirect();
    expect(Pipeline::withoutGlobalScopes()->where('name', 'Admissions')->first()->stages()->count())->toBe(6);

    $agent = ($this->member)(WorkspaceRole::Agent);
    $this->actingAs($agent)->put("/pipelines/{$p->id}", ['name' => 'Hacked', 'stages' => $stages])->assertForbidden();
    $this->actingAs($agent)->put('/crm/settings', ['currency' => 'USD'])->assertForbidden();
    $this->actingAs($this->owner)->put('/crm/settings', ['currency' => 'usd', 'lost_reasons' => ['Price', ' ', 'Timing']])->assertRedirect()->assertSessionHasNoErrors();
    expect($this->ws->fresh()->crm_settings)->toMatchArray(['currency' => 'USD', 'lost_reasons' => ['Price', 'Timing']]);
    expect(AuditLog::where('action', 'pipeline.updated')->exists())->toBeTrue();
});

test('plan feature "CRM pipeline" gates the module; workspaces without a plan keep it', function () {
    $basic = Plan::create(['name' => 'Basic', 'price' => 0, 'interval' => 'month', 'features' => []]);
    $this->ws->forceFill(['plan_id' => $basic->id])->save();
    $this->actingAs($this->owner)->get('/pipeline')->assertStatus(403)->assertInertia(fn (Assert $p) => $p->component('plan-locked')->where('feature', 'crm_pipeline'));
    $this->actingAs($this->owner)->postJson('/deals', ['title' => 'X', 'stage_id' => ($this->stage)('open')->id])->assertForbidden();

    $basic->forceFill(['features' => ['crm_pipeline']])->save();
    $this->actingAs($this->owner)->get('/pipeline')->assertOk();
});

test('workspace isolation and role permissions for deals', function () {
    $other = User::factory()->withWorkspace('Other Co')->create();
    $otherWs = $other->fresh()->currentWorkspace;
    $foreign = app(CurrentWorkspace::class)->runAs($otherWs, function () {
        $p = Pipeline::ensureDefault();

        return Deal::create(['pipeline_id' => $p->id, 'stage_id' => $p->stages()->first()->id, 'title' => 'Secret', 'status' => 'open']);
    });
    $this->actingAs($this->owner)->get("/deals/{$foreign->id}")->assertNotFound();
    $this->actingAs($this->owner)->post("/deals/{$foreign->id}/move", ['stage_id' => ($this->stage)('won')->id])->assertNotFound();
    $mine = ($this->in)(fn () => Deal::create(['pipeline_id' => $this->pipeline->id, 'stage_id' => ($this->stage)('open')->id, 'title' => 'Mine', 'status' => 'open']));
    $this->actingAs($this->owner)->post("/deals/{$mine->id}/move", ['stage_id' => $foreign->stage_id])->assertNotFound();
    $this->actingAs($this->owner)->get('/pipeline')->assertInertia(fn (Assert $p) => $p->where('columns', fn ($cols) => collect($cols)->flatMap(fn ($c) => $c['deals'])->pluck('title')->all() === ['Mine']));

    $viewer = ($this->member)(WorkspaceRole::Viewer);
    $this->actingAs($viewer)->get('/pipeline')->assertOk();
    $this->actingAs($viewer)->post('/deals', ['title' => 'No', 'stage_id' => ($this->stage)('open')->id])->assertForbidden();
    $this->actingAs($viewer)->post("/deals/{$mine->id}/move", ['stage_id' => ($this->stage)('won')->id])->assertForbidden();

    $agent = ($this->member)(WorkspaceRole::Agent);
    $this->actingAs($agent)->post('/deals', ['title' => 'Agent deal', 'stage_id' => ($this->stage)('open')->id])->assertRedirect()->assertSessionHasNoErrors();
    $this->ws->forceFill(['role_permissions' => ['agent' => ['pipeline' => null]]])->save();
    $this->actingAs($agent)->get('/pipeline')->assertForbidden();
});
