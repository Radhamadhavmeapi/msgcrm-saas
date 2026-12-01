<?php

use App\Enums\WorkspaceRole;
use App\Jobs\SendAbandonedCart;
use App\Jobs\SendAutoReply;
use App\Models\Contact;
use App\Models\Integration;
use App\Models\IntegrationEvent;
use App\Models\MessageTemplate;
use App\Models\Plan;
use App\Models\Tag;
use App\Models\User;
use App\Models\WaNumber;
use App\Support\Automation\Automation;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Support\Facades\Bus;

beforeEach(function () {
    Bus::fake([SendAutoReply::class, SendAbandonedCart::class]);
    $this->owner = User::factory()->withWorkspace('Shop Co')->create();
    $this->workspace = $this->owner->fresh()->currentWorkspace;
    $this->ws = fn (callable $fn) => app(CurrentWorkspace::class)->runAs($this->workspace, $fn);
    $this->number = ($this->ws)(fn () => WaNumber::factory()->create(['workspace_id' => $this->workspace->id, 'status' => 'connected']));
    $this->make = function (string $type, array $settings = [], ?string $secret = null) {
        $this->actingAs($this->owner)->post('/integrations', ['type' => $type, 'name' => $type, 'secret' => $secret, 'settings' => $settings])->assertSessionHasNoErrors();

        return Integration::withoutGlobalScopes()->latest('id')->first();
    };
    $this->hook = fn (Integration $i, array $body, array $headers = []) => $this->call('POST', '/hooks/in/'.$i->token, [], [], [], collect($headers)->mapWithKeys(fn ($v, $k) => ['HTTP_'.strtoupper(str_replace('-', '_', $k)) => $v])->all() + ['CONTENT_TYPE' => 'application/json'], json_encode($body));
});

test('WooCommerce order created: signature checked, contact saved and tagged, message rendered with order vars', function () {
    $tag = ($this->ws)(fn () => Tag::create(['name' => 'Customer', 'color' => '#000']));
    $i = ($this->make)('woocommerce', ['tag_id' => $tag->id, 'rules' => ['order_created' => ['enabled' => true, 'text' => 'Hi {{customer_name}}, order #{{order_id}} of {{order_total}} received: {{items}}']]], 'woo-secret');
    $order = ['id' => 55, 'number' => '1055', 'status' => 'processing', 'currency_symbol' => '₹', 'total' => '499.00', 'billing' => ['first_name' => 'Asha', 'last_name' => 'Rao', 'phone' => '098765 43210', 'email' => 'asha@example.com'], 'line_items' => [['name' => 'Kurta {Red|Blue}', 'quantity' => 2]]];
    $body = json_encode($order);

    ($this->hook)($i, $order, ['X-WC-Webhook-Topic' => 'order.created', 'X-WC-Webhook-Signature' => 'wrong'])->assertStatus(401);
    $this->call('POST', '/hooks/in/'.$i->token, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_WC_WEBHOOK_TOPIC' => 'order.created', 'HTTP_X_WC_WEBHOOK_SIGNATURE' => base64_encode(hash_hmac('sha256', $body, 'woo-secret', true))], $body)->assertOk();

    $c = Contact::withoutGlobalScopes()->where('phone', '919876543210')->firstOrFail();
    expect($c)->name->toBe('Asha Rao')->email->toBe('asha@example.com')->source->toBe('woocommerce')
        ->and($c->tags()->pluck('name')->all())->toBe(['Customer']);
    Bus::assertDispatched(SendAutoReply::class, fn ($j) => $j->payload['text'] === 'Hi Asha Rao, order #1055 of ₹ 499.00 received: 2 × Kurta {Red|Blue}' && $j->phone === '919876543210');
    expect(IntegrationEvent::where('integration_id', $i->id)->pluck('status')->all())->toBe(['failed', 'processed'])
        ->and($i->fresh()->events_count)->toBe(1);
});

test('Shopify: fulfilled order uses a template, unknown topics and missing phones are ignored', function () {
    $tpl = ($this->ws)(fn () => MessageTemplate::create(['name' => 'Shipped', 'type' => 'text', 'body' => 'Your order {{order_id}} shipped: {{tracking_url}}']));
    $i = ($this->make)('shopify', ['rules' => ['order_shipped' => ['enabled' => true, 'template_id' => $tpl->id]]]);
    $order = ['id' => 9, 'name' => '#1009', 'phone' => '+919811122233', 'customer' => ['first_name' => 'Ravi'], 'fulfillments' => [['tracking_url' => 'https://track.example/1']]];

    ($this->hook)($i, $order, ['X-Shopify-Topic' => 'orders/fulfilled'])->assertOk();
    Bus::assertDispatched(SendAutoReply::class, fn ($j) => $j->payload['text'] === 'Your order #1009 shipped: https://track.example/1');

    ($this->hook)($i, $order, ['X-Shopify-Topic' => 'products/update'])->assertOk()->assertJsonPath('ignored', true);
    ($this->hook)($i, ['id' => 1], ['X-Shopify-Topic' => 'orders/create'])->assertOk()->assertJsonPath('ignored', 'no_phone');
    Bus::assertDispatchedTimes(SendAutoReply::class, 1);
});

test('abandoned checkout schedules one reminder; an order placed meanwhile cancels it', function () {
    $i = ($this->make)('shopify', ['rules' => ['abandoned_cart' => ['enabled' => true, 'text' => 'You left something: {{checkout_url}}', 'delay_minutes' => 30]]]);
    $cart = ['token' => 'cart1', 'phone' => '+919811122233', 'abandoned_checkout_url' => 'https://shop.example/c/1'];

    ($this->hook)($i, $cart, ['X-Shopify-Topic' => 'checkouts/create'])->assertOk();
    ($this->hook)($i, $cart, ['X-Shopify-Topic' => 'checkouts/update'])->assertOk();
    Bus::assertDispatchedTimes(SendAbandonedCart::class, 1);

    // The job itself: sends when no order; skips when the customer ordered.
    (new SendAbandonedCart($i->id, '919811122233', ['checkout_url' => 'https://shop.example/c/1']))->handle(app(CurrentWorkspace::class), app(Automation::class));
    Bus::assertDispatched(SendAutoReply::class, fn ($j) => $j->payload['text'] === 'You left something: https://shop.example/c/1');

    ($this->hook)($i, ['id' => 2, 'phone' => '+919811122233'], ['X-Shopify-Topic' => 'orders/create'])->assertOk();
    (new SendAbandonedCart($i->id, '919811122233', []))->handle(app(CurrentWorkspace::class), app(Automation::class));
    Bus::assertDispatchedTimes(SendAutoReply::class, 1);
});

test('generic webhook (Zapier/Make) and Google Sheets rows create contacts with tags; opted-out contacts are not messaged', function () {
    $i = ($this->make)('webhook');
    ($this->hook)($i, ['phone' => '9800000001', 'name' => 'Lead One', 'tags' => ['webinar'], 'text' => 'Thanks for joining, {{name}}!'])->assertOk();
    expect(Contact::withoutGlobalScopes()->where('phone', '919800000001')->first()->tags()->pluck('name')->all())->toBe(['webinar']);
    Bus::assertDispatched(SendAutoReply::class, fn ($j) => $j->payload['text'] === 'Thanks for joining, Lead One!');

    $s = ($this->make)('sheets');
    ($this->hook)($s, ['phone' => '9800000002', 'name' => 'Row Two', 'email' => 'row@example.com'])->assertOk();
    expect(Contact::withoutGlobalScopes()->where('phone', '919800000002')->value('email'))->toBe('row@example.com');
    Bus::assertDispatchedTimes(SendAutoReply::class, 1); // no rule, no message

    $this->post('/hooks/in/'.str_repeat('a', 40), [])->assertNotFound();
});

test('only owners and admins manage integrations; other workspaces cannot touch them', function () {
    $i = ($this->make)('webhook');
    $this->actingAs($this->owner)->get('/integrations')->assertOk()->assertInertia(fn ($p) => $p->component('integrations/index')->has('integrations', 1));
    $this->actingAs($this->owner)->put("/integrations/{$i->id}", ['name' => 'Zap', 'is_active' => false])->assertSessionHasNoErrors();
    expect($i->fresh())->name->toBe('Zap')->is_active->toBeFalse();
    ($this->hook)($i, ['phone' => '9800000001'])->assertNotFound(); // inactive

    $agent = User::factory()->create();
    $this->workspace->users()->attach($agent->id, ['role' => WorkspaceRole::Agent->value]);
    $agent->switchWorkspace($this->workspace);
    $this->actingAs($agent)->get('/integrations')->assertForbidden();

    $other = User::factory()->withWorkspace('Other')->create();
    $this->actingAs($other)->delete("/integrations/{$i->id}")->assertNotFound();
    $this->actingAs($this->owner)->delete("/integrations/{$i->id}")->assertSessionHas('success');
    expect(Integration::withoutGlobalScopes()->count())->toBe(0);
});

test('plans without the webhooks feature cannot receive integration events', function () {
    $i = ($this->make)('webhook');
    $plan = Plan::create(['name' => 'Basic', 'price' => 0, 'features' => ['api'], 'is_active' => true]);
    $this->workspace->forceFill(['plan_id' => $plan->id])->save();
    ($this->hook)($i, ['phone' => '9800000001'])->assertForbidden();
    expect(Contact::withoutGlobalScopes()->count())->toBe(0);
});
