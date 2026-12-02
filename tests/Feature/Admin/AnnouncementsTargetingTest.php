<?php

use App\Enums\WorkspaceRole;
use App\Models\Announcement;
use App\Models\Plan;
use App\Models\Reseller;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->admin = User::factory()->superAdmin()->create();
    $this->owner = User::factory()->withWorkspace('Direct Co')->create();
    $this->agent = User::factory()->create();
    $ws = $this->owner->fresh()->currentWorkspace;
    $ws->users()->attach($this->agent->id, ['role' => WorkspaceRole::Agent->value]);
    $this->agent->switchWorkspace($ws);
    $this->reseller = Reseller::factory()->create();
    $this->resellerCustomer = User::factory()->withWorkspace('Reseller Co')->create();
    $this->resellerCustomer->fresh()->currentWorkspace->forceFill(['reseller_id' => $this->reseller->id])->save();
});

test('targeting by reseller (0 = direct customers) and by role; modal vs banner', function () {
    $this->actingAs($this->admin)->post('/admin/announcements', ['title' => 'Owners of direct accounts', 'level' => 'info', 'reseller_ids' => [0], 'roles' => ['owner'], 'display' => 'modal', 'is_active' => true])->assertRedirect();
    $a = Announcement::first();
    expect($a->display)->toBe('modal')->and($a->show_banner)->toBeTrue()->and($a->reseller_ids)->toBe([0]);

    $this->actingAs($this->owner)->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('announcements.0.display', 'modal'));
    $this->actingAs($this->agent)->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('announcements', []));
    $this->actingAs($this->resellerCustomer)->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('announcements', []));

    $a->update(['reseller_ids' => [$this->reseller->id], 'roles' => null]);
    $this->actingAs($this->resellerCustomer)->get('/dashboard')->assertInertia(fn (Assert $p) => $p->has('announcements', 1));
    $this->actingAs($this->owner)->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('announcements', []));
});

test('notifications respect plan, reseller and role targeting', function () {
    Notification::fake();
    $this->actingAs($this->admin)->post('/admin/announcements', ['title' => 'Agents too', 'level' => 'info', 'roles' => ['agent'], 'reseller_ids' => [0], 'display' => 'none', 'is_active' => true, 'notify' => true]);
    Notification::assertSentTo($this->agent, \App\Notifications\AnnouncementNotification::class);
    Notification::assertNotSentTo([$this->owner, $this->resellerCustomer], \App\Notifications\AnnouncementNotification::class);
});

test('"What\'s new" lists changelog entries with an unread dot that clears on visit', function () {
    Announcement::create(['title' => 'Channels are here', 'level' => 'success', 'display' => 'none', 'show_banner' => false, 'in_changelog' => true, 'is_active' => true]);
    Announcement::create(['title' => 'Hidden', 'level' => 'info', 'display' => 'none', 'in_changelog' => true, 'is_active' => true, 'plan_ids' => [Plan::create(['name' => 'X', 'price' => 0, 'interval' => 'month'])->id]]);

    $this->actingAs($this->owner)->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('changelogUnread', 1));
    $this->actingAs($this->owner)->get('/whats-new')->assertOk()->assertInertia(fn (Assert $p) => $p->component('whats-new')->has('entries', 1)->where('entries.0.new', true));
    $this->actingAs($this->owner)->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('changelogUnread', 0));
});
