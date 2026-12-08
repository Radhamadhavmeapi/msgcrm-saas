<?php

use App\Enums\WorkspaceRole;
use App\Models\Reseller;
use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Models\User;
use App\Notifications\AdminAlertNotification;
use App\Notifications\AppNotification;
use App\Notifications\Channels\WhatsAppChannel;
use App\Notifications\SupportUpdateNotification;
use App\Support\Helpdesk\Tickets;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('local');
    Notification::fake();
    $this->admin = User::factory()->superAdmin()->create();
    $this->customer = User::factory()->withWorkspace('Acme')->create();
    $this->ws = $this->customer->fresh()->currentWorkspace;
});

test('a customer opens a ticket with a screenshot; platform staff are notified; SLA set by priority', function () {
    $this->actingAs($this->customer)->post('/support', ['subject' => 'Campaign stuck', 'category' => 'sending', 'priority' => 'urgent', 'body' => 'It says paused.', 'files' => [UploadedFile::fake()->image('shot.png')]])->assertRedirect();
    $t = SupportTicket::first();
    expect($t->status)->toBe('open')->and($t->reseller_id)->toBeNull()->and($t->sla_due_at->diffInMinutes(now()->addHours(2), true))->toBeLessThan(2);
    $m = SupportMessage::first();
    expect($m->attachments[0]['name'])->toBe('shot.png');
    // Super admins hear about new tickets through Admin alerts (bell + e-mail; WhatsApp because it is urgent).
    Notification::assertSentTo($this->admin, AdminAlertNotification::class, fn ($n) => $n->kind === 'ticket_new' && $n->url === "/admin/tickets/{$t->id}");

    $this->actingAs($this->customer)->get("/support/{$t->id}/messages/{$m->id}/files/0")->assertOk();
    $this->actingAs(User::factory()->withWorkspace()->create())->get("/support/{$t->id}")->assertNotFound();
});

test('staff reply → pending + customer notified; internal notes stay hidden; customer reply reopens and resets the SLA', function () {
    $this->actingAs($this->customer)->post('/support', ['subject' => 'Help', 'category' => 'billing', 'priority' => 'normal', 'body' => 'Invoice?']);
    $t = SupportTicket::first();

    $this->actingAs($this->admin)->post("/admin/tickets/{$t->id}/reply", ['body' => 'Customer looks legit', 'internal' => true])->assertRedirect();
    $this->actingAs($this->admin)->post("/admin/tickets/{$t->id}/reply", ['body' => 'Sent it again.', 'status' => 'pending'])->assertRedirect();
    $t->refresh();
    expect($t->status)->toBe('pending')->and($t->first_response_at)->not->toBeNull()->and($t->assigned_to)->toBe($this->admin->id);
    Notification::assertSentTo($this->customer, SupportUpdateNotification::class, fn ($n, $ch) => $n->ticket->is($t) && in_array('mail', $ch, true));

    $this->actingAs($this->customer)->get("/support/{$t->id}")->assertInertia(fn (Assert $p) => $p->where('messages', fn ($m) => collect($m)->pluck('body')->doesntContain('Customer looks legit')));
    $this->actingAs($this->admin)->get("/admin/tickets/{$t->id}")->assertInertia(fn (Assert $p) => $p->where('messages', fn ($m) => collect($m)->pluck('body')->contains('Customer looks legit')));

    $this->travel(3)->hours();
    $this->actingAs($this->customer)->post("/support/{$t->id}/reply", ['body' => 'Got it, thanks, one more thing'])->assertRedirect();
    expect($t->fresh()->status)->toBe('open')->and($t->fresh()->sla_due_at->isAfter(now()->addHours(23)))->toBeTrue();
});

test('reseller customers go to the reseller first; escalation hands over to the platform', function () {
    $owner = User::factory()->create();
    $reseller = Reseller::factory()->create(['owner_user_id' => $owner->id]);
    $this->ws->forceFill(['reseller_id' => $reseller->id])->save();

    $this->actingAs($this->customer)->post('/support', ['subject' => 'Logo', 'category' => 'account', 'priority' => 'low', 'body' => 'Change it']);
    $t = SupportTicket::first();
    expect($t->reseller_id)->toBe($reseller->id)->and($t->handledByPlatform())->toBeFalse();
    Notification::assertSentTo($owner, AppNotification::class, fn ($n) => $n->url === "/reseller/tickets/{$t->id}");
    Notification::assertNotSentTo($this->admin, AppNotification::class);

    $this->actingAs($this->admin)->post("/admin/tickets/{$t->id}/reply", ['body' => 'x'])->assertForbidden();
    $this->actingAs($this->admin)->get('/admin/tickets?view=reseller')->assertInertia(fn (Assert $p) => $p->has('tickets.data', 1));
    $this->actingAs($owner)->post("/reseller/tickets/{$t->id}/reply", ['body' => 'Looking at it', 'status' => 'pending'])->assertRedirect();
    $this->actingAs($owner)->post("/reseller/tickets/{$t->id}/escalate", ['note' => 'Needs DNS access'])->assertRedirect();
    expect($t->fresh()->escalated_at)->not->toBeNull()->and($t->fresh()->handledByPlatform())->toBeTrue();
    Notification::assertSentTo($this->admin, AppNotification::class, fn ($n) => str_contains($n->title, 'Escalated'));
    $this->actingAs($owner)->post("/reseller/tickets/{$t->id}/reply", ['body' => 'more'])->assertForbidden();
    $this->actingAs($this->admin)->post("/admin/tickets/{$t->id}/reply", ['body' => 'Done'])->assertRedirect();

    $other = Reseller::factory()->create(['owner_user_id' => User::factory()->create()->id]);
    $this->actingAs($other->owner)->get("/reseller/tickets/{$t->id}")->assertNotFound();
});

test('admin inbox views, assignment, priority change re-computes the SLA; overdue shows up', function () {
    $this->actingAs($this->customer)->post('/support', ['subject' => 'Slow', 'category' => 'technical', 'priority' => 'low', 'body' => 'x']);
    $t = SupportTicket::first();
    $this->actingAs($this->admin)->patch("/admin/tickets/{$t->id}", ['priority' => 'urgent'])->assertRedirect();
    expect($t->fresh()->sla_due_at->isBefore(now()->addHours(3)))->toBeTrue();
    $this->actingAs($this->admin)->patch("/admin/tickets/{$t->id}", ['assigned_to' => $this->admin->id]);
    $this->actingAs($this->admin)->get('/admin/tickets?view=mine')->assertInertia(fn (Assert $p) => $p->has('tickets.data', 1));
    $this->travel(3)->hours();
    $this->actingAs($this->admin)->get('/admin/tickets?view=overdue')->assertInertia(fn (Assert $p) => $p->where('tickets.data.0.overdue', true));
    $this->actingAs($this->admin)->get('/admin')->assertInertia(fn (Assert $p) => $p->where('alerts', fn ($a) => ! collect($a)->contains('href', '/admin/tickets?view=overdue'))); // the tickets inbox shows overdue, no banner
});

test('workspace agents see only their own tickets; support sub-admins with view cannot reply', function () {
    $agent = User::factory()->create();
    $this->ws->users()->attach($agent->id, ['role' => WorkspaceRole::Agent->value]);
    $agent->switchWorkspace($this->ws);
    $this->actingAs($this->customer)->post('/support', ['subject' => 'Owner ticket', 'category' => 'other', 'priority' => 'normal', 'body' => 'x']);
    $this->actingAs($agent)->post('/support', ['subject' => 'Agent ticket', 'category' => 'other', 'priority' => 'normal', 'body' => 'y']);
    $this->actingAs($agent)->get('/support')->assertInertia(fn (Assert $p) => $p->has('tickets', 1)->where('tickets.0.subject', 'Agent ticket'));
    $this->actingAs($this->customer)->get('/support')->assertInertia(fn (Assert $p) => $p->has('tickets', 2));

    $viewer = adminWith(['support.view']);
    $t = SupportTicket::first();
    $this->actingAs($viewer)->get("/admin/tickets/{$t->id}")->assertOk();
    $this->actingAs($viewer)->post("/admin/tickets/{$t->id}/reply", ['body' => 'x'])->assertForbidden();
});

test('statuses Open -> Replied -> Resolved -> auto-closed after 3 days; every change tells the customer (email + WhatsApp) and the admin', function () {
    $this->customer->forceFill(['phone' => '919876500001'])->save();
    $this->actingAs($this->customer)->post('/support', ['subject' => 'Number help', 'category' => 'numbers', 'priority' => 'normal', 'body' => 'QR not loading', 'files' => [UploadedFile::fake()->image('qr.png')]]);
    $t = SupportTicket::first();

    $this->actingAs($this->admin)->post("/admin/tickets/{$t->id}/reply", ['body' => 'Please refresh the page.'])->assertRedirect();
    expect($t->fresh()->status)->toBe('replied');
    Notification::assertSentTo($this->customer, SupportUpdateNotification::class, fn ($n, $ch) => in_array(WhatsAppChannel::class, $ch, true) && in_array('mail', $ch, true));
    Notification::assertSentTo($this->admin, AdminAlertNotification::class, fn ($n) => $n->kind === 'ticket_updated');

    $this->actingAs($this->admin)->patch("/admin/tickets/{$t->id}", ['status' => 'resolved'])->assertRedirect();
    expect($t->fresh()->status)->toBe('resolved');
    Notification::assertSentToTimes($this->customer, SupportUpdateNotification::class, 2);

    $this->travel(2)->days();
    Tickets::autoClose();
    expect($t->fresh()->status)->toBe('resolved');
    $this->travel(2)->days();
    Tickets::autoClose();
    expect($t->fresh()->status)->toBe('closed');
    Notification::assertSentToTimes($this->customer, SupportUpdateNotification::class, 3);
});
