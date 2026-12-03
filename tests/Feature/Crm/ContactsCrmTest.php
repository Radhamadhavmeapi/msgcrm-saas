<?php

use App\Enums\WorkspaceRole;
use App\Models\ChatLink;
use App\Models\Company;
use App\Models\Contact;
use App\Models\ContactTask;
use App\Models\CustomField;
use App\Models\Deal;
use App\Models\LinkClick;
use App\Models\Pipeline;
use App\Models\SavedView;
use App\Models\User;
use App\Models\WaNumber;
use App\Support\Crm\LeadScore;
use App\Support\Engine\Signature;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Http::fake(['*' => Http::response(['wa_message_id' => 'W1'], 202)]);
    $this->owner = User::factory()->withWorkspace('Patel Sweets')->create();
    $this->ws = $this->owner->fresh()->currentWorkspace;
    $this->in = fn (callable $fn) => app(CurrentWorkspace::class)->runAs($this->ws, $fn);
    $this->member = function (WorkspaceRole $role): User {
        $u = User::factory()->create();
        $this->ws->users()->attach($u->id, ['role' => $role->value]);
        $u->switchWorkspace($this->ws);

        return $u->fresh();
    };
    $this->number = ($this->in)(fn () => WaNumber::factory()->create(['workspace_id' => $this->ws->id, 'status' => 'connected']));
    $this->incoming = function (string $from, string $body, string $id) {
        $json = json_encode(['event' => 'message.incoming', 'number_id' => $this->number->id, 'data' => ['wa_message_id' => $id, 'from' => $from, 'body' => $body, 'type' => 'text']]);
        $h = Signature::headers('test-engine-secret', 'POST', '/internal/engine/events', $json);
        $this->call('POST', '/internal/engine/events', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_ENGINE_TIMESTAMP' => $h['X-Engine-Timestamp'], 'HTTP_X_ENGINE_SIGNATURE' => $h['X-Engine-Signature']], $json)->assertOk();
    };
});

test('lead score: replies, recency, link source, form and open deal value; hot / warm / cold labels', function () {
    $c = ($this->in)(fn () => Contact::create(['phone' => '919800000001', 'name' => 'Asha', 'source' => 'qr', 'last_incoming_at' => now()->subDay()]));
    // replied 20 + recent 15 + link/QR 10 = 45
    expect(LeadScore::compute($c))->toBe(45);
    ($this->in)(function () use ($c) {
        $p = Pipeline::ensureDefault();
        Deal::create(['pipeline_id' => $p->id, 'stage_id' => $p->stages()->first()->id, 'contact_id' => $c->id, 'title' => 'Big', 'value' => 250000, 'status' => 'open']);
    });
    expect(LeadScore::compute($c))->toBe(70); // + min(30, 25)... 250000/10000 = 25
    expect(LeadScore::label(70, ['hot' => 60, 'warm' => 30]))->toBe('hot')->and(LeadScore::label(40, ['hot' => 60, 'warm' => 30]))->toBe('warm')->and(LeadScore::label(5, ['hot' => 60, 'warm' => 30]))->toBe('cold');

    $quiet = ($this->in)(fn () => Contact::create(['phone' => '919800000002', 'source' => 'import', 'last_incoming_at' => now()->subDays(60)]));
    expect(LeadScore::compute($quiet))->toBe(0); // 20 - 20 quiet penalty

    $this->ws->forceFill(['crm_settings' => ['score' => ['replied' => 50]]])->save();
    expect(LeadScore::compute($c->fresh()))->toBe(100); // capped
});

test('incoming messages set last reply time, the score and the lead source (link or QR from the prefilled text)', function () {
    $link = ($this->in)(fn () => ChatLink::create(['slug' => 'diwali', 'name' => 'Diwali', 'phone' => '919999999999', 'message' => 'Hi! I want the Diwali hamper', 'is_active' => true]));
    LinkClick::create(['chat_link_id' => $link->id, 'source' => 'qr', 'device' => 'mobile']);

    ($this->incoming)('919800000011', 'hi! i want the diwali hamper', 'IN-1');
    ($this->incoming)('919800000012', 'Hello', 'IN-2');

    $a = Contact::withoutGlobalScopes()->where('phone', '919800000011')->first();
    $b = Contact::withoutGlobalScopes()->where('phone', '919800000012')->first();
    expect($a)->source->toBe('qr')->last_incoming_at->not->toBeNull()->score->toBe(45)
        ->and($b)->source->toBe('whatsapp')->score->toBe(35);
});

test('smart filters: hot leads, not replied in N days, no deal, overdue tasks, source, company', function () {
    $company = ($this->in)(fn () => Company::create(['name' => 'Acme']));
    [$hot, $quiet, $withTask] = ($this->in)(fn () => [
        Contact::create(['phone' => '919800000001', 'name' => 'Hot', 'score' => 80, 'last_incoming_at' => now(), 'source' => 'qr', 'company_id' => $company->id]),
        Contact::create(['phone' => '919800000002', 'name' => 'Quiet', 'score' => 5, 'last_incoming_at' => now()->subDays(20)]),
        Contact::create(['phone' => '919800000003', 'name' => 'Task', 'score' => 40]),
    ]);
    ($this->in)(function () use ($hot, $withTask) {
        $p = Pipeline::ensureDefault();
        Deal::create(['pipeline_id' => $p->id, 'stage_id' => $p->stages()->first()->id, 'contact_id' => $hot->id, 'title' => 'D', 'status' => 'open']);
        ContactTask::create(['contact_id' => $withTask->id, 'title' => 'Call', 'due_at' => now()->subDay()]);
    });
    $names = fn (string $q) => collect($this->actingAs($this->owner)->get('/contacts?'.$q)->viewData('page')['props']['contacts']['data'])->pluck('name')->sort()->values()->all();

    expect($names('heat=hot'))->toBe(['Hot'])
        ->and($names('heat=warm'))->toBe(['Task'])
        ->and($names('not_replied_days=7'))->toBe(['Quiet', 'Task'])
        ->and($names('no_deal=1'))->toBe(['Quiet', 'Task'])
        ->and($names('has_open_deal=1'))->toBe(['Hot'])
        ->and($names('overdue_tasks=1'))->toBe(['Task'])
        ->and($names('source=qr'))->toBe(['Hot'])
        ->and($names('company_id='.$company->id))->toBe(['Hot'])
        ->and($names('sort=score&dir=desc'))->toBe(['Hot', 'Quiet', 'Task']);
});

test('saved views are private unless shared by a manager; only the author or a manager deletes shared ones', function () {
    $agent = ($this->member)(WorkspaceRole::Agent);
    $this->actingAs($agent)->post('/saved-views', ['page' => 'contacts', 'name' => 'My hot', 'filters' => ['heat' => 'hot'], 'shared' => true])->assertRedirect();
    $v = SavedView::withoutGlobalScopes()->firstOrFail();
    expect($v->shared)->toBeFalse(); // agents cannot share
    $this->actingAs($this->owner)->get('/contacts')->assertInertia(fn (Assert $p) => $p->has('savedViews', 0));

    $this->actingAs($this->owner)->post('/saved-views', ['page' => 'contacts', 'name' => 'Team hot', 'filters' => ['heat' => 'hot', 'empty' => ''], 'shared' => true])->assertRedirect();
    $shared = SavedView::withoutGlobalScopes()->where('name', 'Team hot')->first();
    expect($shared)->shared->toBeTrue()->filters->toBe(['heat' => 'hot']);
    $this->actingAs($agent)->get('/contacts')->assertInertia(fn (Assert $p) => $p->has('savedViews', 2));
    $this->actingAs($agent)->delete("/saved-views/{$shared->id}")->assertForbidden();
    $this->actingAs($this->owner)->delete("/saved-views/{$v->id}")->assertForbidden();
    $this->actingAs($agent)->delete("/saved-views/{$v->id}")->assertRedirect();
});

test('bulk edit any field and export with a column picker as CSV or XLSX', function () {
    $company = ($this->in)(fn () => Company::create(['name' => 'Acme']));
    $field = ($this->in)(fn () => CustomField::create(['key' => 'city', 'label' => 'City', 'type' => 'dropdown', 'options' => ['Pune', 'Mumbai']]));
    $ids = ($this->in)(fn () => collect([Contact::create(['phone' => '919800000001', 'name' => 'A']), Contact::create(['phone' => '919800000002', 'name' => 'B'])])->pluck('id')->all());

    $this->actingAs($this->owner)->post('/contacts/bulk', ['action' => 'set_field', 'ids' => $ids, 'field' => 'custom.city', 'value' => 'Pune'])->assertRedirect()->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->post('/contacts/bulk', ['action' => 'set_field', 'ids' => $ids, 'field' => 'custom.city', 'value' => 'Delhi'])->assertSessionHasErrors();
    $this->actingAs($this->owner)->post('/contacts/bulk', ['action' => 'set_field', 'ids' => $ids, 'field' => 'company_id', 'value' => $company->id])->assertRedirect()->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->post('/contacts/bulk', ['action' => 'set_field', 'ids' => $ids, 'field' => 'phone', 'value' => '1'])->assertStatus(422);
    expect(Contact::withoutGlobalScopes()->whereIn('id', $ids)->get())->each(fn ($c) => $c->custom_fields->toBe(['city' => 'Pune'])->company_id->toBe($company->id)->company->toBe('Acme'));

    $csv = $this->actingAs($this->owner)->get('/contacts/export?columns[]=phone&columns[]=name&columns[]=custom.city&columns[]=heat')->streamedContent();
    expect(explode("\n", trim(ltrim($csv, "\xEF\xBB\xBF")))[0])->toBe('phone,name,heat,city');
    $xlsx = $this->actingAs($this->owner)->get('/contacts/export?format=xlsx')->assertOk()->streamedContent();
    expect(substr($xlsx, 0, 2))->toBe('PK');
});

test('companies: create, link contacts from the company text field, delete keeps contacts', function () {
    ($this->in)(fn () => [Contact::create(['phone' => '919800000001', 'company' => 'Mehta & Sons']), Contact::create(['phone' => '919800000002', 'company' => 'mehta & sons '])]);
    $this->actingAs($this->owner)->post('/companies/link')->assertRedirect();
    $c = Company::withoutGlobalScopes()->firstOrFail();
    expect(Contact::withoutGlobalScopes()->where('company_id', $c->id)->count())->toBe(2);
    $this->actingAs($this->owner)->post('/companies', ['name' => 'Mehta & Sons'])->assertSessionHasErrors('name');
    $this->actingAs($this->owner)->get('/companies')->assertInertia(fn (Assert $p) => $p->where('companies.data.0.contacts', 2));
    $this->actingAs($this->owner)->delete("/companies/{$c->id}")->assertRedirect();
    expect(Contact::withoutGlobalScopes()->whereNull('company_id')->count())->toBe(2);
});

test('My tasks groups overdue / today / upcoming; reminders go out once (in-app + push) and never to other workspaces', function () {
    $c = ($this->in)(fn () => Contact::create(['phone' => '919800000001', 'name' => 'Asha']));
    $this->actingAs($this->owner)->post('/tasks', ['title' => 'Call Asha', 'contact_id' => $c->id, 'due_at' => now('Asia/Kolkata')->subHour()->format('Y-m-d\TH:i')])->assertRedirect()->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->post('/tasks', ['title' => 'Send catalogue', 'due_at' => now('Asia/Kolkata')->addDays(3)->format('Y-m-d\TH:i'), 'remind_minutes' => 60])->assertRedirect();
    $this->actingAs($this->owner)->post('/tasks', ['title' => 'Old', 'due_at' => now('Asia/Kolkata')->subDays(2)->format('Y-m-d\TH:i')])->assertRedirect();

    $this->actingAs($this->owner)->get('/tasks')->assertInertia(fn (Assert $p) => $p->component('tasks/index')
        ->where('groups.overdue.0.title', 'Old')->where('groups.upcoming.0.title', 'Send catalogue')
        ->where('groups', fn ($g) => collect($g['today'])->pluck('title')->contains('Call Asha') || collect($g['overdue'])->pluck('title')->contains('Call Asha')));

    $this->artisan('crm:tick')->assertSuccessful();
    $this->artisan('crm:tick')->assertSuccessful();
    $n = $this->owner->fresh()->notifications()->where('data->kind', 'task')->get();
    expect($n)->toHaveCount(2)->and($n->pluck('data.title')->sort()->values()->all())->toBe(['Task due: Call Asha', 'Task due: Old']);
    expect($this->owner->fresh()->wantsNotification('task', 'email'))->toBeFalse();

    $task = ContactTask::withoutGlobalScopes()->where('title', 'Old')->first();
    $this->actingAs($this->owner)->patch("/tasks/{$task->id}", ['done' => true])->assertRedirect();
    expect($task->fresh()->done_at)->not->toBeNull();

    $other = User::factory()->withWorkspace('Other')->create();
    $this->actingAs($other)->patch("/tasks/{$task->id}", ['done' => false])->assertNotFound();
});

test('contact 360: deals, campaigns, timeline and inline CRM edits', function () {
    $agent = ($this->member)(WorkspaceRole::Agent);
    $company = ($this->in)(fn () => Company::create(['name' => 'Acme']));
    $c = ($this->in)(fn () => Contact::create(['phone' => '919800000001', 'name' => 'Asha']));
    ($this->in)(function () use ($c) {
        $p = Pipeline::ensureDefault();
        Deal::create(['pipeline_id' => $p->id, 'stage_id' => $p->stages()->first()->id, 'contact_id' => $c->id, 'title' => 'Hampers', 'value' => 9000, 'status' => 'open'])->log('created', ['stage' => 'New lead']);
    });
    $this->actingAs($this->owner)->get("/contacts/{$c->id}")->assertInertia(fn (Assert $p) => $p->component('contacts/show')
        ->where('deals.0.title', 'Hampers')->where('crm.heat', 'cold')->where('pipeline.stages', fn ($s) => count($s) === 6)
        ->where('timeline', fn ($t) => collect($t)->pluck('kind')->contains('deal_created')));

    $this->actingAs($agent)->patchJson("/contacts/{$c->id}/crm", ['owner_id' => $agent->id, 'company_id' => $company->id])->assertOk()->assertJsonPath('contact.owner.id', $agent->id);
    expect($c->fresh())->company_id->toBe($company->id)->company->toBe('Acme');
    $this->actingAs($this->owner)->patchJson("/contacts/{$c->id}/crm", ['owner_id' => 999999])->assertStatus(422);

    $viewer = ($this->member)(WorkspaceRole::Viewer);
    $this->actingAs($viewer)->get("/contacts/{$c->id}")->assertOk();
    $this->actingAs($viewer)->patchJson("/contacts/{$c->id}/crm", ['owner_id' => null])->assertForbidden();
});

test('contact drawer panel: same props as the contact page as JSON, by contact or by deal, workspace-scoped', function () {
    [$c, $deal] = ($this->in)(function () {
        $c = Contact::create(['phone' => '919800000077', 'name' => 'Drawer Person']);
        $p = Pipeline::ensureDefault();

        return [$c, Deal::create(['pipeline_id' => $p->id, 'stage_id' => $p->stages()->first()->id, 'contact_id' => $c->id, 'title' => 'Hampers', 'value' => 5000, 'status' => 'open'])];
    });

    $this->actingAs($this->owner)->getJson("/contacts/panel?contact={$c->id}")->assertOk()
        ->assertJsonPath('contact_id', $c->id)->assertJsonPath('deal_id', null)
        ->assertJsonPath('props.contact.name', 'Drawer Person')->assertJsonPath('props.deals.0.id', $deal->id)
        ->assertJsonStructure(['props' => ['contact', 'messages', 'stats', 'notes', 'tasks', 'activity', 'timeline', 'campaigns', 'files', 'stages', 'members', 'tags', 'fields', 'segments', 'crm']]);
    $this->actingAs($this->owner)->getJson("/contacts/panel?deal={$deal->id}")->assertOk()->assertJsonPath('contact_id', $c->id)->assertJsonPath('deal_id', $deal->id);
    $this->actingAs($this->owner)->getJson('/contacts/panel')->assertUnprocessable();

    // Another workspace can't read it.
    $stranger = User::factory()->withWorkspace('Other')->create();
    $this->actingAs($stranger)->getJson("/contacts/panel?contact={$c->id}")->assertNotFound();
    $this->actingAs($stranger)->getJson("/contacts/panel?deal={$deal->id}")->assertNotFound();
});
