<?php

use App\Enums\WorkspaceRole;
use App\Models\AuditLog;
use App\Models\Contact;
use App\Models\ContactNote;
use App\Models\CustomField;
use App\Models\LifecycleStage;
use App\Models\Message;
use App\Models\Plan;
use App\Models\Segment;
use App\Models\Tag;
use App\Models\User;
use App\Models\WaNumber;
use App\Support\Engine\Signature;
use App\Support\Phone;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->owner = User::factory()->withWorkspace('Owner Co')->create();
    $this->workspace = $this->owner->fresh()->currentWorkspace;
    $this->agent = User::factory()->create();
    $this->workspace->users()->attach($this->agent->id, ['role' => WorkspaceRole::Agent->value]);
    $this->agent->switchWorkspace($this->workspace);
});

function inWs($workspace, callable $fn)
{
    return app(CurrentWorkspace::class)->runAs($workspace, $fn);
}

function contactIn($workspace, array $attrs = []): Contact
{
    return inWs($workspace, fn () => Contact::create(['phone' => '9198765'.random_int(10000, 99999), 'name' => 'Test', ...$attrs]));
}

test('phone numbers normalise to E.164 digits', function (string $in, ?string $out) {
    expect(Phone::normalize($in))->toBe($out);
})->with([
    ['98765 43210', '919876543210'],
    ['+91 98765-43210', '919876543210'],
    ['09876543210', '919876543210'],
    ['0091 9876543210', '919876543210'],
    ['919876543210', '919876543210'],
    ['+1 (415) 555-2671', '14155552671'],
    ['12', null],
    ['hello', null],
]);

test('members add contacts; the number is normalised and duplicates are refused', function () {
    $this->actingAs($this->agent)->post('/contacts', ['phone' => '98765 43210', 'name' => 'Asha'])->assertRedirect();
    $c = Contact::withoutGlobalScopes()->first();
    expect($c)->phone->toBe('919876543210')->workspace_id->toBe($this->workspace->id)->source->toBe('manual');
    expect(AuditLog::where('action', 'contact.created')->where('subject_id', $c->id)->exists())->toBeTrue();

    $this->actingAs($this->agent)->post('/contacts', ['phone' => '+919876543210'])->assertSessionHasErrors('phone');
    $this->actingAs($this->agent)->post('/contacts', ['phone' => 'abc'])->assertSessionHasErrors('phone');
});

test('contacts are isolated between workspaces', function () {
    $other = User::factory()->withWorkspace('Other')->create();
    $theirs = contactIn($other->fresh()->currentWorkspace, ['name' => 'Secret']);
    $mine = contactIn($this->workspace, ['name' => 'Mine']);

    $this->actingAs($this->owner)->get('/contacts')->assertInertia(fn (Assert $p) => $p->component('contacts/index')->has('contacts.data', 1)->where('contacts.data.0.name', 'Mine'));
    $this->actingAs($this->owner)->get("/contacts/{$theirs->id}")->assertNotFound();
    $this->actingAs($this->owner)->patch("/contacts/{$theirs->id}", ['phone' => '919999999999'])->assertNotFound();
    $this->actingAs($this->owner)->delete("/contacts/{$theirs->id}")->assertNotFound();
    $this->actingAs($this->owner)->post('/contacts/bulk', ['action' => 'opt_out', 'ids' => [$theirs->id]]);
    expect($theirs->fresh()->opted_out_at)->toBeNull();

    // Same phone may exist in two workspaces.
    $this->actingAs($this->owner)->post('/contacts', ['phone' => '+'.$theirs->phone])->assertSessionHasNoErrors();
    expect($mine->fresh())->not->toBeNull();
});

test('agents cannot delete, export, import or change contact settings', function () {
    $c = contactIn($this->workspace);
    $this->actingAs($this->agent)->delete("/contacts/{$c->id}")->assertForbidden();
    $this->actingAs($this->agent)->post('/contacts/bulk', ['action' => 'delete', 'ids' => [$c->id]])->assertForbidden();
    $this->actingAs($this->agent)->get('/contacts/export')->assertForbidden();
    $this->actingAs($this->agent)->get('/contacts/import')->assertForbidden();
    $this->actingAs($this->agent)->post('/contacts/tags', ['name' => 'x', 'color' => '#000000'])->assertForbidden();
    $this->actingAs($this->agent)->post('/contacts/fields', ['label' => 'x', 'type' => 'text'])->assertForbidden();
    $this->actingAs($this->agent)->post('/contacts/merge', ['primary' => $c->id, 'ids' => [$c->id]])->assertForbidden();

    $this->actingAs($this->owner)->delete("/contacts/{$c->id}")->assertRedirect();
    expect(Contact::withoutGlobalScopes()->find($c->id)->trashed())->toBeTrue();
});

test('plan contact limit is enforced', function () {
    $plan = Plan::create(['name' => 'Tiny', 'price' => 0, 'max_contacts' => 1, 'is_active' => true]);
    $this->workspace->forceFill(['plan_id' => $plan->id])->save();
    contactIn($this->workspace);

    $this->actingAs($this->owner)->post('/contacts', ['phone' => '9812345678'])->assertSessionHasErrors('phone');
});

test('profile shows timeline, notes and tasks; custom fields are typed', function () {
    inWs($this->workspace, fn () => CustomField::create(['key' => 'city', 'label' => 'City', 'type' => 'dropdown', 'options' => ['Pune', 'Delhi']]));
    inWs($this->workspace, fn () => CustomField::create(['key' => 'orders', 'label' => 'Orders', 'type' => 'number']));
    $c = contactIn($this->workspace, ['phone' => '919876543210']);

    $this->actingAs($this->agent)->patch("/contacts/{$c->id}", ['phone' => '919876543210', 'fields' => ['city' => 'Pune', 'orders' => '7', 'nope' => 'x']])->assertSessionHasNoErrors();
    expect($c->fresh()->custom_fields)->toBe(['city' => 'Pune', 'orders' => 7]);
    $this->actingAs($this->agent)->patch("/contacts/{$c->id}", ['phone' => '919876543210', 'fields' => ['city' => 'Mumbai']]);
    expect($c->fresh()->custom_fields)->toBeNull();

    $this->actingAs($this->agent)->post("/contacts/{$c->id}/notes", ['body' => 'Called, wants a quote'])->assertRedirect();
    $this->actingAs($this->agent)->post("/contacts/{$c->id}/tasks", ['title' => 'Send quote', 'due_at' => now()->addDay()->toDateString()])->assertRedirect();
    $this->actingAs($this->owner)->get("/contacts/{$c->id}")->assertInertia(fn (Assert $p) => $p->component('contacts/show')
        ->has('notes', 1)->has('tasks', 1)->where('tasks.0.assignee.id', $this->agent->id)->has('activity'));

    // Agents may delete their own notes only.
    $note = ContactNote::withoutGlobalScopes()->first();
    $this->actingAs(User::factory()->create())->delete("/contacts/{$c->id}/notes/{$note->id}")->assertRedirect(); // not a member -> no workspace
    $other = User::factory()->create();
    $this->workspace->users()->attach($other->id, ['role' => 'agent']);
    $other->switchWorkspace($this->workspace);
    $this->actingAs($other)->delete("/contacts/{$c->id}/notes/{$note->id}")->assertForbidden();
    $this->actingAs($this->agent)->delete("/contacts/{$c->id}/notes/{$note->id}")->assertRedirect();
});

test('owner must be a workspace member', function () {
    $c = contactIn($this->workspace, ['phone' => '919876543210']);
    $stranger = User::factory()->create();
    $this->actingAs($this->owner)->patch("/contacts/{$c->id}", ['phone' => '919876543210', 'owner_id' => $stranger->id])->assertSessionHasErrors('owner_id');
    $this->actingAs($this->owner)->patch("/contacts/{$c->id}", ['phone' => '919876543210', 'owner_id' => $this->agent->id])->assertSessionHasNoErrors();
});

test('filters, bulk tag / stage / opt-out and the pipeline', function () {
    $tag = inWs($this->workspace, fn () => Tag::create(['name' => 'VIP', 'color' => '#ff0000']));
    $stages = inWs($this->workspace, fn () => LifecycleStage::ordered());
    expect($stages->pluck('name')->all())->toBe(['Lead', 'Prospect', 'Customer', 'Inactive']);
    $a = contactIn($this->workspace, ['name' => 'Asha']);
    $b = contactIn($this->workspace, ['name' => 'Bala']);

    $this->actingAs($this->agent)->post('/contacts/bulk', ['action' => 'tag', 'ids' => [$a->id], 'value' => $tag->id])->assertSessionHas('success');
    $this->actingAs($this->agent)->get('/contacts?tags[]='.$tag->id)->assertInertia(fn (Assert $p) => $p->has('contacts.data', 1)->where('contacts.data.0.name', 'Asha'));
    $this->actingAs($this->agent)->get('/contacts?search=bal')->assertInertia(fn (Assert $p) => $p->has('contacts.data', 1));

    $this->actingAs($this->agent)->post('/contacts/bulk', ['action' => 'stage', 'all' => true, 'filters' => ['search' => 'Bala'], 'value' => $stages[2]->id]);
    expect($b->fresh()->lifecycle_stage_id)->toBe($stages[2]->id)->and($a->fresh()->lifecycle_stage_id)->toBeNull();

    $this->actingAs($this->agent)->post("/contacts/{$a->id}/stage", ['stage' => $stages[0]->id]);
    $this->actingAs($this->agent)->get('/contacts/pipeline')->assertInertia(fn (Assert $p) => $p->component('contacts/pipeline')->has('columns', 5)->where('columns.1.total', 1)->where('columns.3.total', 1));

    $this->actingAs($this->agent)->post('/contacts/bulk', ['action' => 'opt_out', 'ids' => [$a->id, $b->id]]);
    expect(Contact::withoutGlobalScopes()->whereNotNull('opted_out_at')->count())->toBe(2);
    $this->actingAs($this->agent)->get('/contacts?status=opted_out')->assertInertia(fn (Assert $p) => $p->has('contacts.data', 2));
    expect(AuditLog::where('action', 'contact.bulk_opt_out')->exists())->toBeTrue();
});

test('segments: static lists and dynamic filters', function () {
    $tag = inWs($this->workspace, fn () => Tag::create(['name' => 'Diwali', 'color' => '#ff9900']));
    $a = contactIn($this->workspace);
    contactIn($this->workspace);
    inWs($this->workspace, fn () => $a->tags()->attach($tag));

    $this->actingAs($this->owner)->post('/contacts/segments', ['name' => 'Diwali buyers', 'type' => 'dynamic', 'filters' => ['tags' => [$tag->id], 'evil' => 'x']])->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->post('/contacts/segments', ['name' => 'Hand picked', 'type' => 'static'])->assertSessionHasNoErrors();
    $static = Segment::withoutGlobalScopes()->where('type', 'static')->first();
    expect(Segment::withoutGlobalScopes()->where('type', 'dynamic')->first()->filters)->toBe(['tags' => [$tag->id]]);

    $this->actingAs($this->agent)->post('/contacts/bulk', ['action' => 'segment', 'ids' => [$a->id], 'value' => $static->id]);
    $this->actingAs($this->owner)->get('/contacts/segments')->assertInertia(fn (Assert $p) => $p->where('segments.0.count', 1)->where('segments.1.count', 1));
    $this->actingAs($this->owner)->get('/contacts?segment='.$static->id)->assertInertia(fn (Assert $p) => $p->has('contacts.data', 1));
});

test('merging keeps the primary, moves notes and tags, and an opt-out always survives', function () {
    $tag = inWs($this->workspace, fn () => Tag::create(['name' => 'Lead', 'color' => '#ff0000']));
    $p = contactIn($this->workspace, ['name' => 'Asha', 'email' => null]);
    $o = contactIn($this->workspace, ['name' => 'Asha R', 'email' => 'asha@example.com', 'opted_out_at' => now()]);
    inWs($this->workspace, fn () => $o->tags()->attach($tag));

    $this->actingAs($this->owner)->post('/contacts/merge', ['primary' => $p->id, 'ids' => [$p->id, $o->id]])->assertRedirect("/contacts/{$p->id}");
    $p->refresh();
    expect($p->email)->toBe('asha@example.com')->and($p->opted_out_at)->not->toBeNull()
        ->and(inWs($this->workspace, fn () => $p->tags()->count()))->toBe(1)
        ->and(Contact::withoutGlobalScopes()->find($o->id)->trashed())->toBeTrue();
});

test('export is filtered, CSV-injection safe and audited', function () {
    contactIn($this->workspace, ['name' => '=HYPERLINK("x")', 'phone' => '919876543210']);
    contactIn($this->workspace, ['name' => 'Other', 'phone' => '919876543211', 'opted_out_at' => now()]);

    $csv = $this->actingAs($this->owner)->get('/contacts/export?status=subscribed')->assertOk()->streamedContent();
    expect($csv)->toContain("'=HYPERLINK")->toContain('+919876543210')->not->toContain("'+91")->not->toContain('Other');
    expect(AuditLog::where('action', 'contact.exported')->exists())->toBeTrue();
});

test('incoming WhatsApp messages create contacts and STOP opts them out', function () {
    $number = inWs($this->workspace, fn () => WaNumber::factory()->create(['workspace_id' => $this->workspace->id, 'status' => 'connected']));
    $send = function (string $body, string $id) use ($number) {
        $payload = json_encode(['event' => 'message.incoming', 'number_id' => $number->id, 'data' => ['wa_message_id' => $id, 'from' => '919811122233', 'push_name' => 'Ravi', 'body' => $body, 'type' => 'text']]);
        $h = Signature::headers('test-engine-secret', 'POST', '/internal/engine/events', $payload);

        return $this->call('POST', '/internal/engine/events', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_ENGINE_TIMESTAMP' => $h['X-Engine-Timestamp'], 'HTTP_X_ENGINE_SIGNATURE' => $h['X-Engine-Signature']], $payload);
    };

    $send('Hi, price?', 'A1')->assertOk();
    $c = Contact::withoutGlobalScopes()->where('phone', '919811122233')->first();
    expect($c)->name->toBe('Ravi')->source->toBe('whatsapp')->on_whatsapp->toBeTrue()->opted_out_at->toBeNull();
    expect(Message::withoutGlobalScopes()->where('wa_message_id', 'A1')->value('contact_id'))->toBe($c->id);

    $send(' stop ', 'A2')->assertOk();
    expect($c->fresh()->opted_out_at)->not->toBeNull()->and($c->fresh()->opt_out_source)->toBe('keyword:STOP');
});

test('WhatsApp check is queued, needs a connected number and updates contacts', function () {
    $c = contactIn($this->workspace, ['phone' => '919876543210']);
    $d = contactIn($this->workspace, ['phone' => '919876543211']);

    $this->actingAs($this->agent)->post('/contacts/bulk', ['action' => 'check_whatsapp', 'ids' => [$c->id]])->assertSessionHasErrors('action');

    inWs($this->workspace, fn () => WaNumber::factory()->create(['workspace_id' => $this->workspace->id, 'status' => 'connected']));
    Http::fake(['engine.test/*' => Http::response(['results' => ['919876543210' => true, '919876543211' => false]])]);
    $this->actingAs($this->agent)->post('/contacts/bulk', ['action' => 'check_whatsapp', 'ids' => [$c->id, $d->id]])->assertSessionHas('success');

    expect($c->fresh()->on_whatsapp)->toBeTrue()->and($d->fresh()->on_whatsapp)->toBeFalse()->and($c->fresh()->wa_checked_at)->not->toBeNull();
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/check') && $r['phones'] === ['919876543210', '919876543211']);
});

test('stages, tags and fields are managed per workspace', function () {
    $this->actingAs($this->owner)->post('/contacts/tags', ['name' => 'VIP', 'color' => '#112233'])->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->post('/contacts/tags', ['name' => 'VIP', 'color' => '#112233'])->assertSessionHasErrors('name');
    $this->actingAs($this->owner)->post('/contacts/fields', ['label' => 'Birthday', 'type' => 'date'])->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->post('/contacts/fields', ['label' => 'Size', 'type' => 'dropdown', 'options' => []])->assertSessionHasErrors('options');
    expect(CustomField::withoutGlobalScopes()->value('key'))->toBe('birthday');

    $this->actingAs($this->owner)->get('/contacts/settings/stages')->assertOk();
    $ids = LifecycleStage::withoutGlobalScopes()->orderBy('sort')->pluck('id');
    $this->actingAs($this->owner)->put('/contacts/stages', ['stages' => [['id' => $ids[2], 'name' => 'Won', 'color' => '#00ff00'], ['name' => 'New', 'color' => '#0000ff']]])->assertSessionHasNoErrors();
    expect(LifecycleStage::withoutGlobalScopes()->orderBy('sort')->pluck('name')->all())->toBe(['Won', 'New']);
});

test('duplicates are grouped by email for managers only', function () {
    contactIn($this->workspace, ['email' => 'same@example.com']);
    contactIn($this->workspace, ['email' => 'same@example.com']);
    $this->actingAs($this->agent)->get('/contacts/duplicates')->assertForbidden();
    $this->actingAs($this->owner)->get('/contacts/duplicates')->assertInertia(fn (Assert $p) => $p->component('contacts/duplicates')->has('groups', 1)); // email and name groups with the same contacts collapse into one
});

test('every contacts page renders for members', function () {
    $c = contactIn($this->workspace);
    foreach (['/contacts', '/contacts/pipeline', '/contacts/segments', '/contacts/settings', '/contacts/settings/tags', "/contacts/{$c->id}"] as $url) {
        $this->actingAs($this->agent)->get($url)->assertOk();
    }
    $this->actingAs($this->owner)->get('/contacts/import')->assertOk();
});
