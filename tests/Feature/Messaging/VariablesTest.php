<?php

use App\Enums\WorkspaceRole;
use App\Models\AuditLog;
use App\Models\ChatForm;
use App\Models\Contact;
use App\Models\CustomField;
use App\Models\Deal;
use App\Models\LifecycleStage;
use App\Models\Pipeline;
use App\Models\Tag;
use App\Models\User;
use App\Models\WaNumber;
use App\Support\Messaging\TemplateRenderer;
use App\Support\Messaging\Variables;
use App\Support\Tenancy\CurrentWorkspace;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->owner = User::factory()->withWorkspace('Radha Sweets')->create();
    $this->workspace = $this->owner->fresh()->currentWorkspace;
    $this->workspace->forceFill(['timezone' => 'Asia/Kolkata', 'business' => ['name' => 'Radha Sweets Pvt', 'website' => 'https://radha.example', 'support_email' => 'help@radha.example', 'address' => 'MG Road, Pune', 'payment_link' => 'https://rzp.io/l/radha', 'whatsapp' => '+919000000001']])->save();
    $this->agent = User::factory()->create(['name' => 'Rahul Verma']);
    $this->workspace->users()->attach($this->agent->id, ['role' => WorkspaceRole::Agent->value]);
    $this->agent->switchWorkspace($this->workspace);
    legacyAgentPermissions($this->workspace);
    $this->ws = fn (callable $fn) => app(CurrentWorkspace::class)->runAs($this->workspace, $fn);
});

afterEach(fn () => CarbonImmutable::setTestNow());

test('one renderer fills contact, business, date, deal, campaign and link variables', function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-10 04:00:00', 'UTC')); // 09:30 IST
    Carbon::setTestNow(CarbonImmutable::now());

    [$contact, $text] = ($this->ws)(function () {
        $stage = LifecycleStage::create(['name' => 'Customer', 'color' => '#00aa00', 'sort' => 1]);
        $contact = Contact::create(['phone' => '919811122233', 'name' => 'Priya Anand Sharma', 'email' => 'p@example.com', 'company' => 'PS Traders', 'lifecycle_stage_id' => $stage->id, 'owner_id' => $this->agent->id, 'custom_fields' => ['city' => 'Pune', 'vip' => true]]);
        $contact->tags()->attach([Tag::create(['name' => 'VIP', 'color' => '#f00'])->id, Tag::create(['name' => 'Bulk', 'color' => '#0f0'])->id]);
        $pipeline = Pipeline::create(['name' => 'Sales']);
        $st = $pipeline->stages()->create(['name' => 'New', 'sort' => 1, 'workspace_id' => $this->workspace->id]);
        Deal::create(['pipeline_id' => $pipeline->id, 'stage_id' => $st->id, 'contact_id' => $contact->id, 'title' => 'Wedding order', 'value' => 12500, 'currency' => 'INR', 'expected_close_on' => '2026-12-20', 'status' => 'open']);
        ChatForm::create(['slug' => 'order-form', 'name' => 'Order', 'fields' => [], 'settings' => [], 'is_active' => true]);

        return [$contact, '{{greeting}} {{first_name}} {{last_name}} ({{name}}), {{city}}/{{stage}}/{{tags}}/{{owner_name}}/{{custom.vip}} | '
            .'{{business_name}} {{business_website}} {{support_email}} {{business_address}} {{business_whatsapp}} | '
            .'{{today}} {{tomorrow}} {{day_name}} {{time}} | {{deal_title}} {{deal_value}} {{deal_due_date}} {{invoice_amount}} {{payment_link}} | '
            .'{{coupon_code|NONE}} {{offer_end_date}} | {{click_to_chat_link}} {{form_link}} {{opt_out_text}}'];
    });

    $out = ($this->ws)(fn () => TemplateRenderer::render($text, TemplateRenderer::variables($contact->fresh(), [], ['campaign' => ['coupon_code' => 'DIWALI20', 'offer_end_date' => '2026-12-15']])));

    expect($out)->toBe('Good morning Priya Sharma (Priya Anand Sharma), Pune/Customer/Bulk, VIP/Rahul Verma/Yes | '
        .'Radha Sweets Pvt https://radha.example help@radha.example MG Road, Pune +919000000001 | '
        .'10 Dec 2026 11 Dec 2026 Thursday 9:30 AM | Wedding order ₹12,500 20 Dec 2026 ₹12,500 https://rzp.io/l/radha | '
        .'DIWALI20 15 Dec 2026 | https://wa.me/919000000001 '.url('/f/order-form').' Reply STOP to unsubscribe');

    // Without campaign context the fallback is used; the sending number wins over the saved one.
    $number = ($this->ws)(fn () => WaNumber::factory()->create(['workspace_id' => $this->workspace->id, 'phone' => '919152300000']));
    expect(($this->ws)(fn () => TemplateRenderer::render('{{coupon_code|no code}} {{business_whatsapp}}', TemplateRenderer::variables($contact, [], ['number' => $number]))))->toBe('no code +919152300000');
});

test('greeting follows the workspace time zone', function () {
    $at = fn (string $utc) => Variables::greeting(CarbonImmutable::parse($utc, 'UTC')->setTimezone('Asia/Kolkata'));
    expect($at('2026-12-10 02:00'))->toBe('Good morning')    // 07:30 IST
        ->and($at('2026-12-10 08:00'))->toBe('Good afternoon') // 13:30
        ->and($at('2026-12-10 13:00'))->toBe('Good evening');  // 18:30
});

test('values are lazy: unused variables never run their queries', function () {
    $contact = ($this->ws)(fn () => Contact::create(['phone' => '919811122233', 'name' => 'Asha']));
    DB::enableQueryLog();
    DB::flushQueryLog();
    ($this->ws)(fn () => TemplateRenderer::render('Hi {{first_name}}', TemplateRenderer::variables($contact)));
    $queries = collect(DB::getQueryLog())->pluck('query')->implode("\n");
    expect($queries)->not->toContain('tags')->not->toContain('deals')->not->toContain('chat_forms');
});

test('unknown variables, custom fields and spin counts', function () {
    ($this->ws)(fn () => CustomField::create(['key' => 'birthday', 'label' => 'Birthday', 'type' => 'date', 'sort' => 1]));
    $ws = $this->workspace->fresh();
    expect(Variables::unknown('Hi {{first_name}} {{custom.birthday}} {{frist_name}} {{custom.nope}} {{flow.answer}}', $ws))->toBe(['frist_name', 'custom.nope'])
        ->and(Variables::unknown('{{member}} joined {{group}}', $ws))->toBe([])
        ->and(collect(Variables::catalog($ws))->pluck('key')->all())->toBe(['contact', 'business', 'datetime', 'deals', 'campaign', 'links'])
        ->and(collect(Variables::catalog($ws)[0]['items'])->pluck('key'))->toContain('custom.birthday')
        ->and(TemplateRenderer::spinCount('{Hi|Hello|Hey} {{first_name|there}}, {offer|deal}'))->toBe(6)
        ->and(TemplateRenderer::variants('{A|B}', [], 5))->toHaveCount(2);
});

test('helper endpoints: catalog, preview with a real contact, sample contacts, isolation', function () {
    $contact = ($this->ws)(fn () => Contact::create(['phone' => '919811122233', 'name' => 'Priya Sharma']));
    $other = User::factory()->withWorkspace('Other')->create();
    $foreign = app(CurrentWorkspace::class)->runAs($other->fresh()->currentWorkspace, fn () => Contact::create(['phone' => '919800000000', 'name' => 'Secret Person']));

    $this->actingAs($this->agent)->getJson('/messaging/variables')->assertOk()->assertJsonPath('groups.0.key', 'contact')->assertJsonFragment(['key' => 'business_name']);

    $this->actingAs($this->agent)->postJson('/messaging/preview', ['text' => 'Hi {{first_name|there}} from {{business_name}} {{oops}}', 'contact_id' => $contact->id])
        ->assertOk()->assertJsonPath('text', 'Hi Priya from Radha Sweets Pvt ')->assertJsonPath('unknown', ['oops']);
    // Another workspace's contact is never used: fallbacks instead.
    $this->actingAs($this->agent)->postJson('/messaging/preview', ['text' => 'Hi {{first_name|there}}', 'contact_id' => $foreign->id])->assertOk()->assertJsonPath('text', 'Hi there');

    $this->actingAs($this->agent)->getJson('/messaging/sample-contacts?q=pri')->assertOk()->assertJsonCount(1)->assertJsonPath('0.name', 'Priya Sharma');
    $this->actingAs($this->agent)->getJson('/messaging/sample-contacts?q=secret')->assertOk()->assertJsonCount(0);
});

test('business details: owners save, agents cannot, audit logged, values used', function () {
    $this->actingAs($this->agent)->get('/settings/business')->assertOk();
    $this->actingAs($this->agent)->patch('/settings/business', ['name' => 'X'])->assertForbidden();
    $this->actingAs($this->owner)->patch('/settings/business', ['name' => 'New Name', 'whatsapp' => '12345'])->assertSessionHasErrors('whatsapp');
    $this->actingAs($this->owner)->patch('/settings/business', ['name' => 'New Name', 'whatsapp' => '919876543210', 'website' => 'https://new.example', 'support_email' => 'a@b.co', 'address' => 'Pune', 'payment_link' => 'upi://pay?pa=x@upi'])->assertSessionHasNoErrors();
    expect($this->workspace->fresh()->business)->toMatchArray(['name' => 'New Name', 'whatsapp' => '+919876543210'])
        ->and(AuditLog::where('action', 'workspace.business_updated')->exists())->toBeTrue()
        ->and(app(CurrentWorkspace::class)->runAs($this->workspace->fresh(), fn () => TemplateRenderer::render('{{business_name}} {{payment_link}}', TemplateRenderer::variables(null))))->toBe('New Name upi://pay?pa=x@upi');
});
