<?php

use App\Enums\WorkspaceRole;
use App\Models\ChatForm;
use App\Models\ChatLink;
use App\Models\ChatWidget;
use App\Models\Contact;
use App\Models\LinkClick;
use App\Models\Tag;
use App\Models\User;
use App\Support\Tenancy\CurrentWorkspace;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->owner = User::factory()->withWorkspace('Owner Co')->create();
    $this->workspace = $this->owner->fresh()->currentWorkspace;
    $this->agent = User::factory()->create();
    $this->workspace->users()->attach($this->agent->id, ['role' => WorkspaceRole::Agent->value]);
    legacyAgentPermissions($this->workspace);
    $this->agent->switchWorkspace($this->workspace);
    $this->ws = fn (callable $fn) => app(CurrentWorkspace::class)->runAs($this->workspace, $fn);
});

test('links: create with normalised phone, redirect to wa.me, analytics by device/country/referrer, bots not counted', function () {
    $this->actingAs($this->agent)->post('/chat-links', ['name' => 'x', 'phone' => '9876543210'])->assertForbidden();
    $this->actingAs($this->owner)->post('/chat-links', ['name' => 'Insta bio', 'phone' => '98765 43210', 'message' => 'Hi, I saw your post!', 'slug' => 'insta'])->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->post('/chat-links', ['name' => 'Dup', 'phone' => '9876543210', 'slug' => 'insta'])->assertSessionHasErrors('slug');
    $link = ChatLink::withoutGlobalScopes()->first();
    expect($link->phone)->toBe('919876543210');

    auth()->logout();
    $this->withHeaders(['User-Agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0) Mobile', 'CF-IPCountry' => 'IN', 'Referer' => 'https://instagram.com/patel'])
        ->get('/c/insta')->assertRedirect('https://wa.me/919876543210?text=Hi%2C%20I%20saw%20your%20post%21');
    $this->withHeaders(['User-Agent' => 'facebookexternalhit/1.1'])->get('/c/insta')->assertRedirect();
    $this->withHeaders(['User-Agent' => 'Mozilla/5.0 (Windows NT 10.0)'])->get('/c/insta?src=qr')->assertRedirect();
    $this->get('/c/missing')->assertNotFound();

    expect($link->fresh()->clicks)->toBe(2);
    expect(LinkClick::where('device', 'mobile')->first())->country->toBe('IN')->referrer->toBe('instagram.com');
    $this->actingAs($this->agent)->get('/links')->assertInertia(fn (Assert $p) => $p->component('links/index')->where('analytics.devices.mobile', 1)->where('analytics.sources.qr', 1));

    $link->forceFill(['is_active' => false])->save();
    $this->get('/c/insta')->assertNotFound();
});

test('widget script is public, escapes settings and points to the tracked link', function () {
    $link = ($this->ws)(fn () => ChatLink::create(['slug' => 'site', 'name' => 'Site', 'phone' => '919876543210']));
    $this->actingAs($this->owner)->post('/chat-widgets', ['name' => 'Website', 'chat_link_id' => $link->id, 'settings' => ['color' => '#25D366', 'position' => 'left', 'greeting' => '</script><script>alert(1)</script>', 'button_text' => 'Chat', 'show_mobile' => true, 'delay' => 2]])->assertSessionHasNoErrors();
    $w = ChatWidget::withoutGlobalScopes()->first();

    auth()->logout();
    $js = $this->get("/w/{$w->key}.js")->assertOk()->assertHeader('Content-Type', 'application/javascript; charset=utf-8')->getContent();
    expect($js)->toContain('/c/site?src=widget')->toContain('"position":"left"')->not->toContain('</script><script>');
    $this->get('/w/'.str_repeat('a', 20).'.js')->assertNotFound();
});

test('chat form saves the contact with consent and tag, then opens WhatsApp; honeypot and limits apply', function () {
    $tag = ($this->ws)(fn () => Tag::create(['name' => 'Web lead', 'color' => '#000000']));
    $this->actingAs($this->owner)->post('/chat-forms', [
        'name' => 'Website', 'slug' => 'enquiry',
        'fields' => [['key' => 'name', 'label' => 'Name', 'required' => true], ['key' => 'message', 'label' => 'Message', 'required' => false]],
        'settings' => ['title' => 'Chat with us', 'phone' => '9876543210', 'message' => 'Hi, I am {{name}}. {{message}}', 'tag_id' => $tag->id],
    ])->assertSessionHasNoErrors();

    auth()->logout();
    $this->get('/f/enquiry')->assertInertia(fn (Assert $p) => $p->component('public/chat-form')->where('form.title', 'Chat with us'));
    $this->post('/f/enquiry', ['phone' => '98111 22233', 'data' => ['name' => 'Asha']])->assertSessionHasErrors('consent');
    $this->post('/f/enquiry', ['phone' => '9811122233', 'consent' => true, 'website' => 'spam', 'data' => ['name' => 'Bot']])->assertSessionHasErrors('website');

    $this->withHeaders(['X-Inertia' => 'true'])->post('/f/enquiry', ['phone' => '98111 22233', 'consent' => true, 'data' => ['name' => 'Asha Rao', 'message' => 'Need 2 kg sweets']])
        ->assertStatus(409)->assertHeader('X-Inertia-Location', 'https://wa.me/919876543210?text='.rawurlencode('Hi, I am Asha Rao. Need 2 kg sweets'));

    $c = Contact::withoutGlobalScopes()->first();
    expect($c)->phone->toBe('919811122233')->name->toBe('Asha Rao')->source->toBe('form')->opt_in_source->toBe('form:enquiry');
    expect(app(CurrentWorkspace::class)->runAs($this->workspace, fn () => $c->tags()->pluck('name')->all()))->toBe(['Web lead']);
    expect(ChatForm::withoutGlobalScopes()->first()->submissions)->toBe(1);
});

test('links pages render; other workspaces cannot edit', function () {
    foreach (['/links', '/links/qr', '/links/widgets', '/links/forms'] as $url) {
        $this->actingAs($this->agent)->get($url)->assertOk();
    }
    $link = ($this->ws)(fn () => ChatLink::create(['slug' => 'mine', 'name' => 'Mine', 'phone' => '919876543210']));
    $other = User::factory()->withWorkspace('Other')->create();
    $this->actingAs($other)->delete("/chat-links/{$link->id}")->assertNotFound();
    $this->actingAs($other)->post('/chat-widgets', ['name' => 'x', 'chat_link_id' => $link->id, 'settings' => ['color' => '#000000', 'position' => 'right']])->assertNotFound();
});
