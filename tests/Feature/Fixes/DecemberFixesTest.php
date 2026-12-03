<?php

use App\Enums\WorkspaceRole;
use App\Http\Controllers\Api\V1\DocsController;
use App\Models\Contact;
use App\Models\ContactNote;
use App\Models\ContactTask;
use App\Models\Conversation;
use App\Models\Deal;
use App\Models\DealActivity;
use App\Models\Message;
use App\Models\Payment;
use App\Models\Pipeline;
use App\Models\Plan;
use App\Models\User;
use App\Models\WaNumber;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Support\Billing\Billing;
use App\Support\Branding\Brand;
use App\Support\Crm\QuotationPdf;
use App\Support\Settings\Settings;
use App\Support\SpreadsheetSafe;
use App\Support\Tenancy\CurrentWorkspace;
use App\Support\Webhooks\Webhooks;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->owner = User::factory()->withWorkspace('Patel Sweets')->create();
    $this->ws = $this->owner->fresh()->currentWorkspace;
    $this->in = fn (callable $fn) => app(CurrentWorkspace::class)->runAs($this->ws, $fn);
});

test('quotation PDF: the seller is the legal name from billing details', function () {
    expect(QuotationPdf::seller($this->ws)['name'])->toBe('Patel Sweets'); // nothing saved yet: workspace name

    $this->actingAs($this->owner)->put('/billing/profile', ['legal_name' => 'Patel Sweets Pvt Ltd', 'gstin' => '27ABCDE1234F1Z5', 'address' => 'MG Road, Pune'])->assertSessionHasNoErrors();
    expect(QuotationPdf::seller($this->ws->fresh()))->toMatchArray(['name' => 'Patel Sweets Pvt Ltd', 'gstin' => '27ABCDE1234F1Z5', 'address' => 'MG Road, Pune']);

    $this->ws->forceFill(['billing_profile' => ['name' => 'Old Key Traders']])->save(); // profiles saved before the fix
    expect(QuotationPdf::seller($this->ws->fresh())['name'])->toBe('Old Key Traders');
});

test('exports: phone numbers and plain numbers are not prefixed; formulas still are', function () {
    expect(SpreadsheetSafe::cell('+919876543210'))->toBe('+919876543210')
        ->and(SpreadsheetSafe::cell('+91 98765 43210'))->toBe('+91 98765 43210')
        ->and(SpreadsheetSafe::cell('-12.50'))->toBe('-12.50')
        ->and(SpreadsheetSafe::cell('=HYPERLINK("x")'))->toBe("'=HYPERLINK(\"x\")")
        ->and(SpreadsheetSafe::cell('+cmd|evil'))->toBe("'+cmd|evil")
        ->and(SpreadsheetSafe::cell('-2+3+cmd|x'))->toBe("'-2+3+cmd|x")
        ->and(SpreadsheetSafe::cell('@SUM(A1)'))->toBe("'@SUM(A1)")
        ->and(SpreadsheetSafe::cell(42))->toBe(42);

    ($this->in)(fn () => Contact::create(['phone' => '919876543210', 'name' => 'Asha']));
    $csv = $this->actingAs($this->owner)->get('/contacts/export')->assertOk()->streamedContent();
    expect($csv)->toContain('+919876543210')->not->toContain("'+91");
});

test('merging contacts moves deals, tasks, notes, messages, chats and campaign history to the kept contact', function () {
    [$keep, $gone, $deal, $task, $note, $msg, $conv] = ($this->in)(function () {
        $n = WaNumber::factory()->create(['workspace_id' => $this->ws->id, 'status' => 'connected']);
        $keep = Contact::create(['phone' => '919800000001', 'name' => 'Asha']);
        $gone = Contact::create(['phone' => '919800000002', 'name' => 'Asha (old phone)']);
        $p = Pipeline::ensureDefault();
        $deal = Deal::create(['pipeline_id' => $p->id, 'stage_id' => $p->stages()->first()->id, 'title' => 'Diwali hampers', 'value' => 5000, 'currency' => 'INR', 'contact_id' => $gone->id, 'status' => 'open']);
        $task = ContactTask::create(['contact_id' => $gone->id, 'title' => 'Call back']);
        $note = ContactNote::create(['contact_id' => $gone->id, 'body' => 'Prefers evenings']);
        $msg = Message::create(['wa_number_id' => $n->id, 'contact_id' => $gone->id, 'direction' => 'in', 'type' => 'text', 'body' => 'Hi', 'remote_phone' => $gone->phone, 'status' => 'received', 'source' => 'incoming']);
        $conv = Conversation::create(['wa_number_id' => $n->id, 'contact_id' => $gone->id, 'phone' => $gone->phone, 'status' => 'open']);

        return [$keep, $gone, $deal, $task, $note, $msg, $conv];
    });

    $this->actingAs($this->owner)->post('/contacts/merge', ['primary' => $keep->id, 'ids' => [$keep->id, $gone->id]])->assertRedirect("/contacts/{$keep->id}");

    foreach ([$deal, $task, $note, $msg, $conv] as $row) {
        expect($row::withoutGlobalScopes()->find($row->id)->contact_id)->toBe($keep->id, class_basename($row).' moved');
    }
    expect(Contact::withoutGlobalScopes()->withTrashed()->find($gone->id)->trashed())->toBeTrue()
        ->and(DealActivity::withoutGlobalScopes()->where('deal_id', $deal->id)->where('type', 'contact_merged')->exists())->toBeTrue();
    // The contact page now lists the deal.
    $this->actingAs($this->owner)->get("/contacts/{$keep->id}")->assertOk()->assertInertia(fn ($p) => $p->where('deals', fn ($d) => collect($d)->pluck('id')->contains($deal->id)));
});

test('payments: add the UTR to a pending payment later; resubmit a rejected one', function () {
    Storage::fake('local');
    Settings::set(['payments.upi.enabled' => true, 'payments.upi.vpa' => 'shop@okhdfcbank', 'payments.bank.enabled' => true, 'payments.bank.ifsc' => 'HDFC0001234']);
    $plan = Plan::create(['name' => 'Pro', 'price' => 1000, 'price_yearly' => 10000, 'currency' => 'INR', 'interval' => 'month', 'max_numbers' => 1, 'max_messages_month' => 100, 'features' => [], 'is_public' => true, 'is_active' => true]);
    $admin = User::factory()->create(['is_super_admin' => true]);
    $id = $this->actingAs($this->owner)->postJson('/billing/checkout', ['purpose' => 'plan', 'plan_id' => $plan->id, 'interval' => 'month', 'method' => 'upi'])->json('payment_id');

    // The checkout window was closed: the payment waits as pending and the page offers "Add UTR".
    $this->actingAs($this->owner)->get('/billing')->assertInertia(fn ($p) => $p->where('payments.0.id', $id)->where('payments.0.status', 'pending'));
    $this->actingAs($this->owner)->post("/billing/payments/{$id}/proof", ['reference' => '412345678901'])->assertSessionHas('success');
    expect(Payment::withoutGlobalScopes()->find($id))->status->toBe('review')->reference->toBe('412345678901');

    // Rejected → resubmitted with the right UTR and a screenshot → in review again, reason cleared.
    Billing::reject(Payment::withoutGlobalScopes()->find($id), $admin, 'UTR not found in bank statement');
    $this->actingAs($this->owner)->post("/billing/payments/{$id}/proof", ['reference' => '412345678999', 'proof' => UploadedFile::fake()->image('upi.png')])->assertSessionHas('success');
    expect(Payment::withoutGlobalScopes()->find($id))->status->toBe('review')->reference->toBe('412345678999')->reject_reason->toBeNull()->proof_path->not->toBeNull();

    // Approved payments can't be changed.
    Billing::approve(Payment::withoutGlobalScopes()->find($id), $admin);
    $this->actingAs($this->owner)->post("/billing/payments/{$id}/proof", ['reference' => '412345670000'])->assertNotFound();
});

test('profile: the user sets their own WhatsApp number for notifications', function () {
    $this->actingAs($this->owner)->patch('/settings/profile', ['name' => $this->owner->name, 'email' => $this->owner->email, 'phone' => '98765 43210'])->assertSessionHasNoErrors();
    expect($this->owner->fresh()->phone)->toBe('919876543210');

    $this->actingAs($this->owner)->patch('/settings/profile', ['name' => $this->owner->name, 'email' => $this->owner->email, 'phone' => '+44 7911 123456'])->assertSessionHasNoErrors();
    expect($this->owner->fresh()->phone)->toBe('447911123456');

    $this->actingAs($this->owner)->patch('/settings/profile', ['name' => $this->owner->name, 'email' => $this->owner->email, 'phone' => '12'])->assertSessionHasErrors('phone');
    $this->actingAs($this->owner)->patch('/settings/profile', ['name' => $this->owner->name, 'email' => $this->owner->email, 'phone' => ''])->assertSessionHasNoErrors();
    expect($this->owner->fresh()->phone)->toBeNull();

    // An agent can do the same for themselves.
    $agent = User::factory()->create();
    $this->ws->users()->attach($agent->id, ['role' => WorkspaceRole::Agent->value]);
    $this->actingAs($agent)->patch('/settings/profile', ['name' => $agent->name, 'email' => $agent->email, 'phone' => '+91 91234 56780'])->assertSessionHasNoErrors();
    expect($agent->fresh()->phone)->toBe('919123456780');
});

test('white-label: neutral webhook header (old one only for existing endpoints), brand in the ping, neutral user agents and scripts', function () {
    $h = Webhooks::headers('sec', '{"a":1}', 1700000000);
    expect($h)->toHaveKey('X-Webhook-Signature')->not->toHaveKey('X-MsgCRM-Signature')
        ->and($h['X-Webhook-Signature'])->toBe('t=1700000000,v1='.hash_hmac('sha256', '1700000000.{"a":1}', 'sec'))
        ->and(json_encode($h))->not->toContain('MsgCRM');
    $legacy = Webhooks::headers('sec', '{"a":1}', 1700000000, legacy: true);
    expect($legacy['X-MsgCRM-Signature'])->toBe($h['X-Webhook-Signature']);

    // New endpoints: neutral only. Endpoints from before the change (migration sets the flag) keep both headers.
    Http::fake(fn () => Http::response('ok'));
    $new = ($this->in)(fn () => WebhookEndpoint::create(['url' => 'https://8.8.8.8/new', 'secret' => 'whsec_new', 'events' => ['contact.created']]));
    $old = ($this->in)(fn () => WebhookEndpoint::create(['url' => 'https://8.8.4.4/old', 'secret' => 'whsec_old', 'events' => ['contact.created'], 'legacy_signature_header' => true]));
    expect($new->fresh()->legacy_signature_header)->toBeFalse();
    Webhooks::dispatch($this->ws->id, 'contact.created', ['contact_id' => 1]);
    Http::assertSent(fn ($r) => $r->url() === 'https://8.8.8.8/new' && $r->hasHeader('X-Webhook-Signature') && ! $r->hasHeader('X-MsgCRM-Signature') && ! str_contains($r->header('User-Agent')[0] ?? '', 'MsgCRM'));
    Http::assertSent(fn ($r) => $r->url() === 'https://8.8.4.4/old' && $r->hasHeader('X-Webhook-Signature') && $r->hasHeader('X-MsgCRM-Signature'));

    // Test ping: the brand the customer sees.
    $this->actingAs($this->owner)->post("/developer/webhooks/{$new->id}/ping");
    $ping = WebhookDelivery::where('webhook_endpoint_id', $new->id)->where('event', 'ping')->sole();
    expect($ping->payload['data']['message'])->toBe('Hello from '.app(Brand::class)->appName);

    // No product name left in code a reseller customer can see.
    foreach (['resources/js/pages/integrations/index.tsx', 'resources/js/pages/developer/index.tsx', 'resources/js/pages/numbers/show.tsx', 'app/Support/Flows/SafeHttp.php', 'app/Jobs/IngestKnowledge.php', 'app/Support/Webhooks/Webhooks.php'] as $f) {
        $src = preg_replace('/X-MsgCRM-Signature|LEGACY_SIGNATURE_HEADER[^;]*;/', '', file_get_contents(base_path($f)));
        expect($src)->not->toContain('MsgCRM', $f);
    }
    expect(DocsController::document()['info']['title'])->toBe(app(Brand::class)->appName.' API'); // the brand of the domain being visited
});

test('Meta Conversions API defaults to Graph API v26.0', function () {
    expect(Settings::get('marketing.capi_version'))->toBe('v26.0');
});
