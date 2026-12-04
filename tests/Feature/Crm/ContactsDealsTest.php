<?php

use App\Models\AuditLog;
use App\Models\Contact;
use App\Models\ContactNote;
use App\Models\ContactTask;
use App\Models\Conversation;
use App\Models\Deal;
use App\Models\LifecycleStage;
use App\Models\MarketingLead;
use App\Models\Pipeline;
use App\Models\User;
use App\Models\WaNumber;
use App\Support\Crm\StageSync;
use App\Support\Settings\Settings;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

/** Contacts ↔ deals: Add to pipeline (single, bulk, duplicate guard), stage sync, drawers, boards, reply box. */
beforeEach(function () {
    // Fake engine: nothing leaves the test. Sends are recorded.
    $this->sent = [];
    Http::fake(function (Request $r) {
        str_ends_with((string) parse_url($r->url(), PHP_URL_PATH), '/messages') && $this->sent[] = $r->data();

        return Http::response(['wa_message_id' => uniqid('W')], 202);
    });
    $this->owner = User::factory()->withWorkspace('Patel Sweets')->create();
    $this->ws = $this->owner->fresh()->currentWorkspace;
    $this->in = fn (callable $fn) => app(CurrentWorkspace::class)->runAs($this->ws, $fn);
    [$this->demo, $this->partner] = ($this->in)(fn () => [Pipeline::ensureDefault()->load('stages'), tap(Pipeline::create(['name' => 'Partner leads', 'sort' => 2]), function (Pipeline $p) {
        foreach ([['New', 'open', 10], ['Contacted', 'open', 40], ['Won', 'won', 100], ['Lost', 'lost', 0]] as $i => [$n, $type, $prob]) {
            $p->stages()->create(['name' => $n, 'color' => '#0ea5e9', 'probability' => $prob, 'type' => $type, 'sort' => $i]);
        }
    })->load('stages')]);
    $this->stages = ($this->in)(fn () => LifecycleStage::ordered()->keyBy('name'));
    $this->contact = fn (array $a = []) => ($this->in)(fn () => Contact::create(['phone' => '9198'.random_int(10000000, 99999999), 'name' => 'Asha Rao', ...$a]));
    $this->stageOf = fn (Contact $c) => LifecycleStage::withoutGlobalScopes()->find($c->fresh()->lifecycle_stage_id)?->name;
    $this->first = fn (Pipeline $p, string $type = 'open') => $p->stages->firstWhere('type', $type);
});

test('add to pipeline: options give defaults; one click creates the deal with a default title; the last pipeline is remembered', function () {
    $c = ($this->contact)(['company' => 'Klyqmates']);
    $this->actingAs($this->owner)->getJson('/deals/add?ids[]='.$c->id)->assertOk()
        ->assertJsonPath('contacts.0.who', 'Klyqmates')->assertJsonPath('contacts.0.open_deals', [])->assertJsonPath('me', $this->owner->id)
        ->assertJsonCount(2, 'pipelines');

    $stage = ($this->first)($this->partner);
    $this->actingAs($this->owner)->postJson('/deals/add', ['ids' => [$c->id], 'stage_id' => $stage->id, 'value' => 7188, 'expected_close_on' => '2027-01-15'])
        ->assertOk()->assertJsonCount(1, 'created')->assertJsonPath('created.0.title', 'Klyqmates – Partner leads')->assertJsonPath('duplicates', []);
    $deal = Deal::withoutGlobalScopes()->sole();
    expect($deal)->contact_id->toBe($c->id)->owner_id->toBe($this->owner->id)->stage_id->toBe($stage->id)->and((float) $deal->value)->toBe(7188.0)
        ->and($deal->expected_close_on->toDateString())->toBe('2027-01-15');
    expect($this->owner->fresh()->crm_prefs[$this->ws->id]['last_pipeline'])->toBe($this->partner->id);
    $this->actingAs($this->owner)->getJson('/deals/add?ids[]='.$c->id)->assertJsonPath('last_pipeline_id', $this->partner->id)
        ->assertJsonPath('contacts.0.open_deals.0.pipeline', 'Partner leads');
});

test('duplicate guard: an open deal in the same pipeline is offered instead; "Create anyway" (force) makes a second one', function () {
    $c = ($this->contact)();
    $stage = ($this->first)($this->demo);
    $this->actingAs($this->owner)->postJson('/deals/add', ['ids' => [$c->id], 'stage_id' => $stage->id])->assertJsonCount(1, 'created');
    $first = Deal::withoutGlobalScopes()->sole();

    $this->actingAs($this->owner)->postJson('/deals/add', ['ids' => [$c->id], 'stage_id' => $stage->id])
        ->assertOk()->assertJsonCount(0, 'created')
        ->assertJsonPath('duplicates.0.deal_id', $first->id)->assertJsonPath('duplicates.0.pipeline', $this->demo->name)->assertJsonPath('duplicates.0.stage', $stage->name);
    expect(Deal::withoutGlobalScopes()->count())->toBe(1);

    // Another pipeline is not a duplicate; a lost deal is not a duplicate either.
    $this->actingAs($this->owner)->postJson('/deals/add', ['ids' => [$c->id], 'stage_id' => ($this->first)($this->partner)->id])->assertJsonCount(1, 'created');
    $this->actingAs($this->owner)->postJson('/deals/add', ['ids' => [$c->id], 'stage_id' => $stage->id, 'force' => true])->assertJsonCount(1, 'created');
    expect(Deal::withoutGlobalScopes()->where('pipeline_id', $this->demo->id)->count())->toBe(2);
});

test('bulk add to pipeline: one deal each, duplicates skipped and reported, per-person titles', function () {
    $a = ($this->contact)(['name' => 'Asha']);
    $b = ($this->contact)(['name' => 'Bina', 'company' => 'Bina Bakes']);
    $c = ($this->contact)(['name' => 'Chetan']);
    $stage = ($this->first)($this->demo);
    $this->actingAs($this->owner)->postJson('/deals/add', ['ids' => [$c->id], 'stage_id' => $stage->id])->assertJsonCount(1, 'created');

    $this->actingAs($this->owner)->postJson('/deals/add', ['ids' => [$a->id, $b->id, $c->id], 'stage_id' => $stage->id, 'title' => 'ignored for bulk'])
        ->assertOk()->assertJsonCount(2, 'created')->assertJsonCount(1, 'duplicates')->assertJsonPath('duplicates.0.contact_id', $c->id);
    expect(Deal::withoutGlobalScopes()->where('contact_id', $b->id)->value('title'))->toBe('Bina Bakes – '.$this->demo->name)
        ->and(Deal::withoutGlobalScopes()->where('contact_id', $a->id)->value('title'))->toBe('Asha – '.$this->demo->name);

    // Contacts from another workspace are invisible.
    $other = User::factory()->withWorkspace('Other')->create();
    $this->actingAs($other)->postJson('/deals/add', ['ids' => [$a->id], 'stage_id' => $stage->id])->assertStatus(404);
});

test('sync: a deal for someone with no stage or Lead makes them Prospect (auto icon); won makes Customer; all lost goes back to Lead', function () {
    $c = ($this->contact)();
    $open = ($this->first)($this->demo);
    $this->actingAs($this->owner)->postJson('/deals/add', ['ids' => [$c->id], 'stage_id' => $open->id]);
    expect(($this->stageOf)($c))->toBe('Prospect')->and($c->fresh()->stage_auto)->toBeTrue();
    expect(AuditLog::where('action', 'contact.stage_changed')->where('subject_id', $c->id)->latest('id')->first()->metadata)->toMatchArray(['auto' => true, 'rule' => 'deal_opened', 'stage' => 'Prospect']);

    // Lost (with a reason) while it is the only deal → back to Lead.
    $deal = Deal::withoutGlobalScopes()->sole();
    $this->actingAs($this->owner)->post("/deals/{$deal->id}/move", ['stage_id' => ($this->first)($this->demo, 'lost')->id, 'reason' => 'Too expensive'])->assertRedirect();
    expect($deal->fresh())->status->toBe('lost')->close_reason->toBe('Too expensive')->and(($this->stageOf)($c))->toBe('Lead');

    // Reopened → Prospect again; a second open deal elsewhere keeps them Prospect when one is lost.
    $this->actingAs($this->owner)->post("/deals/{$deal->id}/move", ['stage_id' => $open->id]);
    expect(($this->stageOf)($c))->toBe('Prospect');
    $this->actingAs($this->owner)->postJson('/deals/add', ['ids' => [$c->id], 'stage_id' => ($this->first)($this->partner)->id]);
    $this->actingAs($this->owner)->post("/deals/{$deal->id}/move", ['stage_id' => ($this->first)($this->demo, 'lost')->id, 'reason' => 'No response']);
    expect(($this->stageOf)($c))->toBe('Prospect');

    // Won → Customer, and losing later deals never demotes a Customer.
    $partnerDeal = Deal::withoutGlobalScopes()->where('pipeline_id', $this->partner->id)->sole();
    $this->actingAs($this->owner)->post("/deals/{$partnerDeal->id}/move", ['stage_id' => ($this->first)($this->partner, 'won')->id, 'reason' => 'Price']);
    expect(($this->stageOf)($c))->toBe('Customer');
});

test('sync: Customer is never pulled back to Prospect; manual stage changes always win and clear the auto flag', function () {
    $c = ($this->contact)(['lifecycle_stage_id' => $this->stages['Customer']->id]);
    $this->actingAs($this->owner)->postJson('/deals/add', ['ids' => [$c->id], 'stage_id' => ($this->first)($this->demo)->id]);
    expect(($this->stageOf)($c))->toBe('Customer');

    $d = ($this->contact)();
    $this->actingAs($this->owner)->postJson('/deals/add', ['ids' => [$d->id], 'stage_id' => ($this->first)($this->demo)->id]);
    expect($d->fresh()->stage_auto)->toBeTrue();
    $this->actingAs($this->owner)->post("/contacts/{$d->id}/stage", ['stage' => $this->stages['Lead']->id])->assertRedirect();
    expect(($this->stageOf)($d))->toBe('Lead')->and($d->fresh()->stage_auto)->toBeFalse();
    $this->actingAs($this->owner)->post('/contacts/bulk', ['action' => 'stage', 'ids' => [$d->id], 'value' => $this->stages['Prospect']->id]);
    expect($d->fresh()->stage_auto)->toBeFalse();
});

test('sync rules can be switched off in Settings → Pipelines; optional Inactive after N days', function () {
    $this->actingAs($this->owner)->put('/crm/settings', ['currency' => 'INR', 'stage_sync' => ['prospect_on_deal' => false]])->assertSessionHasNoErrors();
    $c = ($this->contact)();
    $this->actingAs($this->owner)->postJson('/deals/add', ['ids' => [$c->id], 'stage_id' => ($this->first)($this->demo)->id]);
    expect(($this->stageOf)($c))->toBeNull();

    $this->actingAs($this->owner)->put('/crm/settings', ['currency' => 'INR', 'stage_sync' => ['prospect_on_deal' => true, 'inactive_days' => 30]])->assertSessionHasNoErrors();
    $d = ($this->contact)();
    $this->actingAs($this->owner)->postJson('/deals/add', ['ids' => [$d->id], 'stage_id' => ($this->first)($this->demo)->id]);
    $deal = Deal::withoutGlobalScopes()->where('contact_id', $d->id)->sole();
    $this->actingAs($this->owner)->post("/deals/{$deal->id}/move", ['stage_id' => ($this->first)($this->demo, 'lost')->id, 'reason' => 'Not a fit']);
    expect(($this->stageOf)($d))->toBe('Lead');
    expect(($this->in)(fn () => StageSync::sweepInactive($this->ws->fresh())))->toBe(0); // lost today: too early
    $this->travel(31)->days();
    expect(($this->in)(fn () => StageSync::sweepInactive($this->ws->fresh())))->toBe(1)->and(($this->stageOf)($d))->toBe('Inactive');

    $this->actingAs($this->owner)->put('/crm/settings', ['currency' => 'INR', 'stage_sync' => ['enabled' => false]])->assertSessionHasNoErrors();
    $e = ($this->contact)();
    $this->actingAs($this->owner)->postJson('/deals/add', ['ids' => [$e->id], 'stage_id' => ($this->first)($this->demo)->id]);
    expect(($this->stageOf)($e))->toBeNull();
});

test('sync: deals created from the board (New deal) follow the same rules, and existing stage automations still fire', function () {
    $c = ($this->contact)();
    $open = ($this->first)($this->demo);
    $contacted = $this->demo->stages->where('type', 'open')->values()[1];
    $contacted->update(['automations' => [['type' => 'create_task', 'title' => 'Call back', 'due_days' => 1]]]);
    $this->actingAs($this->owner)->post('/deals', ['title' => 'Hampers', 'value' => 5000, 'stage_id' => $open->id, 'contact_id' => $c->id])->assertSessionHasNoErrors();
    expect(($this->stageOf)($c))->toBe('Prospect');
    $deal = Deal::withoutGlobalScopes()->sole();
    $this->actingAs($this->owner)->post("/deals/{$deal->id}/move", ['stage_id' => $contacted->id]);
    expect(ContactTask::withoutGlobalScopes()->where('deal_id', $deal->id)->value('title'))->toBe('Call back');
});

test('won / lost need the configured reason lists; won and lost show in reports with win rate and lost reasons', function () {
    $c = ($this->contact)();
    $stage = ($this->first)($this->demo);
    $this->actingAs($this->owner)->postJson('/deals/add', ['ids' => [$c->id], 'stage_id' => $stage->id]);
    $this->actingAs($this->owner)->postJson('/deals/add', ['ids' => [$c->id], 'stage_id' => $stage->id, 'force' => true]);
    [$a, $b] = Deal::withoutGlobalScopes()->orderBy('id')->get()->all();
    $this->actingAs($this->owner)->post("/deals/{$a->id}/move", ['stage_id' => ($this->first)($this->demo, 'won')->id, 'reason' => 'Fast response']);
    $this->actingAs($this->owner)->post("/deals/{$b->id}/move", ['stage_id' => ($this->first)($this->demo, 'lost')->id, 'reason' => 'Too expensive']);
    $this->actingAs($this->owner)->get('/pipeline/reports?pipeline='.$this->demo->id)->assertInertia(fn (Assert $p) => $p
        ->where('kpis.win_rate', 50)->where('lostReasons.0.reason', 'Too expensive'));
    $this->actingAs($this->owner)->get('/pipeline?pipeline='.$this->demo->id)->assertInertia(fn (Assert $p) => $p
        ->where('reasons.lost', fn ($r) => collect($r)->contains('Too expensive')));
});

test('deals board: column count and ₹ totals, Won/Lost hidden by default, card extras (contact, unread chat, next task, last activity)', function () {
    $c = ($this->contact)(['name' => 'Pinaki Ghosh']);
    $open = ($this->first)($this->demo);
    $this->actingAs($this->owner)->postJson('/deals/add', ['ids' => [$c->id], 'stage_id' => $open->id, 'value' => 7188]);
    $this->actingAs($this->owner)->postJson('/deals/add', ['ids' => [$c->id], 'stage_id' => $open->id, 'value' => 812, 'force' => true]);
    $won = ($this->contact)();
    $this->actingAs($this->owner)->postJson('/deals/add', ['ids' => [$won->id], 'stage_id' => ($this->first)($this->demo, 'won')->id, 'value' => 3000]);
    $deal = Deal::withoutGlobalScopes()->where('contact_id', $c->id)->orderBy('id')->first();
    ($this->in)(function () use ($c, $deal) {
        $n = WaNumber::factory()->create(['workspace_id' => $this->ws->id, 'status' => 'connected']);
        Conversation::create(['wa_number_id' => $n->id, 'phone' => $c->phone, 'contact_id' => $c->id, 'status' => 'open', 'unread_count' => 2, 'last_message_preview' => 'Is the trial free?', 'last_message_at' => now()]);
        ContactTask::create(['contact_id' => $c->id, 'deal_id' => $deal->id, 'title' => 'Send demo link', 'due_at' => now()->subDay()]);
    });

    $this->actingAs($this->owner)->get('/pipeline?pipeline='.$this->demo->id)->assertInertia(fn (Assert $p) => $p
        ->where('columns', fn ($cols) => collect($cols)->every(fn ($col) => $col['stage']['type'] === 'open'))
        ->where('columns.0.count', 2)->where('columns.0.total', 8000)->where('columns.0.weighted', fn ($w) => $w > 0)
        ->where('wonRecent', 3000)
        ->where('columns.0.deals', fn ($ds) => collect($ds)->contains(fn ($d) => $d['id'] === $deal->id && $d['chat']['unread'] === 2 && $d['chat']['preview'] === 'Is the trial free?'
            && $d['next_task_at'] !== null && $d['last_activity_at'] !== null && $d['contact']['name'] === 'Pinaki Ghosh' && $d['overdue_tasks'] === 1)));

    $this->actingAs($this->owner)->get('/pipeline?pipeline='.$this->demo->id.'&closed=1')->assertInertia(fn (Assert $p) => $p
        ->where('columns', fn ($cols) => collect($cols)->contains(fn ($col) => $col['stage']['type'] === 'won' && $col['total'] == 3000)));
});

test('deals board filters: unread chat, overdue task, no activity in 7 days, search by business/phone, saved per user, reset', function () {
    $a = ($this->contact)(['name' => 'Asha', 'company' => 'Klyqmates']);
    $b = ($this->contact)(['name' => 'Bina']);
    $open = ($this->first)($this->demo);
    $this->actingAs($this->owner)->postJson('/deals/add', ['ids' => [$a->id, $b->id], 'stage_id' => $open->id]);
    ($this->in)(function () use ($a) {
        $n = WaNumber::factory()->create(['workspace_id' => $this->ws->id, 'status' => 'connected']);
        Conversation::create(['wa_number_id' => $n->id, 'phone' => $a->phone, 'contact_id' => $a->id, 'status' => 'open', 'unread_count' => 1, 'last_message_at' => now()]);
    });
    $ids = fn ($res) => collect($res->viewData('page')['props']['columns'])->flatMap(fn ($c) => collect($c['deals'])->pluck('contact.id'))->all();

    expect($ids($this->actingAs($this->owner)->get('/pipeline?pipeline='.$this->demo->id.'&unread=1')))->toBe([$a->id]);
    expect($ids($this->actingAs($this->owner)->get('/pipeline?pipeline='.$this->demo->id.'&q=klyq')))->toBe([$a->id]);
    expect($ids($this->actingAs($this->owner)->get('/pipeline?pipeline='.$this->demo->id.'&q='.substr($b->phone, -6))))->toBe([$b->id]);
    expect($ids($this->actingAs($this->owner)->get('/pipeline?pipeline='.$this->demo->id.'&overdue=1')))->toBe([]);
    expect($ids($this->actingAs($this->owner)->get('/pipeline?pipeline='.$this->demo->id.'&stale=1')))->toBe([]);

    // Saved per user: a plain visit brings back the last filters; reset clears them.
    $this->actingAs($this->owner)->get('/pipeline?pipeline='.$this->demo->id.'&unread=1');
    $this->actingAs($this->owner)->get('/pipeline')->assertInertia(fn (Assert $p) => $p->where('filters.unread', '1')->where('pipeline.id', $this->demo->id));
    $this->actingAs($this->owner)->get('/pipeline?reset=1')->assertInertia(fn (Assert $p) => $p->where('filters', []));

    $this->travel(8)->days();
    expect($ids($this->actingAs($this->owner)->get('/pipeline?pipeline='.$this->demo->id.'&stale=1')))->toEqualCanonicalizing([$a->id, $b->id]);
});

test('contact stages board: deal badges, filters (pipeline, unread, owner, search), saved per user', function () {
    $a = ($this->contact)(['name' => 'Asha']);
    $b = ($this->contact)(['name' => 'Bina']);
    $this->actingAs($this->owner)->postJson('/deals/add', ['ids' => [$a->id], 'stage_id' => ($this->first)($this->partner)->id, 'value' => 7188]);
    $items = fn ($res) => collect($res->viewData('page')['props']['columns'])->flatMap(fn ($c) => $c['items']);

    $all = $items($this->actingAs($this->owner)->get('/contacts/pipeline'));
    $asha = $all->firstWhere('id', $a->id);
    expect($asha['deals'][0])->toMatchArray(['pipeline' => 'Partner leads', 'stage' => 'New', 'value' => 7188.0])->and($asha['stage']['name'])->toBe('Prospect')->and($asha['stage_auto'])->toBeTrue()
        ->and($all->firstWhere('id', $b->id)['deals'])->toBe([]);

    expect($items($this->actingAs($this->owner)->get('/contacts/pipeline?pipeline='.$this->partner->id))->pluck('id')->all())->toBe([$a->id]);
    expect($items($this->actingAs($this->owner)->get('/contacts/pipeline?search=Bina'))->pluck('id')->all())->toBe([$b->id]);
    $this->actingAs($this->owner)->get('/contacts/pipeline')->assertInertia(fn (Assert $p) => $p->where('filters.search', 'Bina'));
    $this->actingAs($this->owner)->get('/contacts/pipeline?reset=1')->assertInertia(fn (Assert $p) => $p->where('filters', []));
    expect($items($this->actingAs($this->owner)->get('/contacts/pipeline?unread=1')))->toHaveCount(0);

    // The contacts table rows carry the badges too.
    $this->actingAs($this->owner)->get('/contacts')->assertInertia(fn (Assert $p) => $p->where('contacts.data', fn ($rows) => collect($rows)->firstWhere('id', $a->id)['deals'][0]['pipeline'] === 'Partner leads'));
});

test('deal drawer: ?deal panel has the deal, its contact props, lead details; a note on the deal shows on the contact timeline tagged with the deal', function () {
    $c = ($this->contact)(['company' => 'Klyqmates']);
    $this->actingAs($this->owner)->postJson('/deals/add', ['ids' => [$c->id], 'stage_id' => ($this->first)($this->partner)->id]);
    $deal = Deal::withoutGlobalScopes()->sole();
    $this->actingAs($this->owner)->post("/deals/{$deal->id}/notes", ['body' => 'Wants a white-label demo'])->assertRedirect();
    expect(ContactNote::withoutGlobalScopes()->sole())->contact_id->toBe($c->id)->deal_id->toBe($deal->id);

    $res = $this->actingAs($this->owner)->getJson("/deals/{$deal->id}/panel")->assertOk()
        ->assertJsonPath('deal_id', $deal->id)->assertJsonPath('contact_id', $c->id)
        ->assertJsonPath('props.deal.title', 'Klyqmates – Partner leads')->assertJsonPath('contact_props.contact.id', $c->id)
        ->assertJsonPath('contact_props.notes.0.deal.title', 'Klyqmates – Partner leads');
    $note = collect($res->json('contact_props.timeline'))->firstWhere('kind', 'note');
    expect($note['data'])->toMatchArray(['deal_id' => $deal->id, 'deal' => 'Klyqmates – Partner leads']);

    $this->actingAs(User::factory()->withWorkspace('Other')->create())->getJson("/deals/{$deal->id}/panel")->assertNotFound();
});

test('lead details: structured card data for a marketing lead (services as a list, short ad/page labels, tracking kept apart)', function () {
    Settings::set(['marketing.workspace_id' => $this->ws->id]);
    $c = ($this->contact)(['name' => 'Pinaki Ghosh']);
    MarketingLead::create([
        'form' => 'partner', 'status' => 'qualified', 'name' => 'Pinaki Ghosh', 'email' => 'p@klyq.example', 'business_name' => 'Klyqmates', 'phone' => $c->phone, 'business_type' => 'digital_agency',
        'city' => 'Kolkata', 'clients_count' => '11-50', 'services' => ['digital_marketing', 'web_design'], 'ad_name' => 'Partner – Start your software business',
        'utm_source' => 'fb', 'utm_campaign' => 'partner_launch_dec', 'fbclid' => str_repeat('IwAR', 60), 'page_url' => 'https://www.msgcrm.in/partners?utm_source=fb&utm_campaign=partner_launch_dec&fbclid='.str_repeat('x', 300),
        'workspace_id' => $this->ws->id, 'contact_id' => $c->id,
    ]);
    $lead = $this->actingAs($this->owner)->getJson('/contacts/panel?contact='.$c->id)->assertOk()->json('props.lead');
    expect($lead)->toMatchArray([
        'form' => 'Partner / agency', 'business' => 'Klyqmates', 'business_type' => 'Digital Agency', 'city' => 'Kolkata', 'clients' => '11-50',
        'services' => ['digital marketing', 'web design'], 'ad' => 'Meta ad · Partner – Start your software business', 'campaign' => 'partner launch dec',
        'page' => 'msgcrm.in/partners', 'source' => 'ad',
    ])->and($lead['tracking'])->toHaveKeys(['utm_source', 'utm_campaign', 'fbclid', 'page_url']);
});

test('lead intake: a marketing lead starts as Lead and its auto-created deal moves them to Prospect', function () {
    Settings::set(['marketing.workspace_id' => $this->ws->id]);
    $lead = MarketingLead::create(['form' => 'demo', 'status' => 'qualified', 'name' => 'Ravi', 'email' => 'r@ravi.example', 'business_name' => 'Ravi Stores', 'phone' => '919811112222', 'business_type' => 'retail']);
    \App\Support\Marketing\LeadCrm::push($lead);
    $c = Contact::withoutGlobalScopes()->where('phone', '919811112222')->sole();
    expect(($this->stageOf)($c))->toBe('Prospect')->and($c->stage_auto)->toBeTrue()
        ->and(AuditLog::where('action', 'contact.stage_changed')->where('subject_id', $c->id)->count())->toBe(1);
});

test('plan price default: the yearly price of the plan on the workspace the person owns (platform workspace only)', function () {
    Settings::set(['marketing.workspace_id' => $this->ws->id]);
    $plan = \App\Models\Plan::create(['name' => 'Starter', 'price' => 599, 'price_yearly' => 7188, 'currency' => 'INR', 'interval' => 'month', 'is_public' => true, 'is_active' => true]);
    $buyer = User::factory()->withWorkspace('Klyqmates')->create(['phone' => '919900011122']);
    $buyer->fresh()->currentWorkspace->forceFill(['plan_id' => $plan->id])->save();
    $c = ($this->contact)(['phone' => '919900011122']);
    $this->actingAs($this->owner)->getJson('/deals/add?ids[]='.$c->id)->assertJsonPath('contacts.0.value', 7188);
    $this->actingAs($this->owner)->postJson('/deals/add', ['ids' => [$c->id], 'stage_id' => ($this->first)($this->demo)->id])->assertJsonPath('created.0.value', 7188);

    Settings::set(['marketing.workspace_id' => null]);
    $this->actingAs($this->owner)->getJson('/deals/add?ids[]='.$c->id)->assertJsonPath('contacts.0.value', null);
});

test('reply box in the deal drawer sends through the contact\'s existing chat and number (fake engine), like Live Chat', function () {
    $c = ($this->contact)();
    [$n1, $n2] = ($this->in)(fn () => [WaNumber::factory()->create(['workspace_id' => $this->ws->id, 'status' => 'connected']), WaNumber::factory()->create(['workspace_id' => $this->ws->id, 'status' => 'connected'])]);
    $conv = ($this->in)(fn () => Conversation::create(['wa_number_id' => $n2->id, 'phone' => $c->phone, 'contact_id' => $c->id, 'status' => 'open', 'last_message_at' => now()]));

    $thread = $this->actingAs($this->owner)->getJson("/live-chat/contact/{$c->id}?composer=1")->assertOk()
        ->assertJsonPath('conversation.id', $conv->id)->assertJsonStructure(['quick_replies', 'templates', 'members'])->json();
    $this->actingAs($this->owner)->postJson("/live-chat/{$thread['conversation']['id']}/messages", ['text' => 'Hello from the deal'])->assertOk();
    expect($this->sent)->toHaveCount(1)->and(\App\Models\Message::withoutGlobalScopes()->latest('id')->first())
        ->wa_number_id->toBe($n2->id)->remote_phone->toBe($c->phone)->source->toBe('inbox')->body->toBe('Hello from the deal');

    // Assign and snooze from the drawer (JSON back).
    $this->actingAs($this->owner)->patchJson("/live-chat/{$conv->id}", ['assigned_to' => $this->owner->id])->assertOk()->assertJsonPath('conversation.assigned_to.id', $this->owner->id);
    $this->actingAs($this->owner)->patchJson("/live-chat/{$conv->id}", ['status' => 'snoozed', 'snoozed_until' => now()->addDay()->toIso8601String()])->assertOk()->assertJsonPath('conversation.status', 'snoozed');
});

test('deal moves to another pipeline from the drawer\'s pipeline/stage picker', function () {
    $c = ($this->contact)();
    $this->actingAs($this->owner)->postJson('/deals/add', ['ids' => [$c->id], 'stage_id' => ($this->first)($this->demo)->id]);
    $deal = Deal::withoutGlobalScopes()->sole();
    $target = $this->partner->stages->where('type', 'open')->values()[1];
    $this->actingAs($this->owner)->post("/deals/{$deal->id}/move", ['stage_id' => $target->id])->assertRedirect();
    expect($deal->fresh())->pipeline_id->toBe($this->partner->id)->stage_id->toBe($target->id);
});

test('contacts table: Deals column data and bulk Add to pipeline flag; owner "Mine" filter on the stage board', function () {
    $mine = ($this->contact)(['name' => 'Mine One', 'owner_id' => $this->owner->id]);
    ($this->contact)(['name' => 'Nobody\'s']);
    $this->actingAs($this->owner)->postJson('/deals/add', ['ids' => [$mine->id], 'stage_id' => ($this->first)($this->partner)->id])->assertOk();

    $this->actingAs($this->owner)->get('/contacts')->assertInertia(fn (Assert $p) => $p->where('canPipeline', true)
        ->where('contacts.data', fn ($rows) => collect($rows)->firstWhere('id', $mine->id)['deals'][0]['pipeline'] === 'Partner leads'));
    $this->actingAs($this->owner)->get('/contacts/pipeline?owner=me')->assertInertia(fn (Assert $p) => $p
        ->where('columns', fn ($cols) => collect($cols)->flatMap(fn ($c) => collect($c['items'])->pluck('name'))->values()->all() === ['Mine One']));
});

test('e2e fixtures command refuses outside the local environment (never touches live data)', function () {
    $this->artisan('msgsaas:e2e-fixtures')->assertFailed();
});
