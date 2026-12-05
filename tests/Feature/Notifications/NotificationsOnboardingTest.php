<?php

use App\Jobs\CampaignTick;
use App\Jobs\ImportContacts;
use App\Models\ContactImport;
use App\Models\User;
use App\Models\WaNumber;
use App\Notifications\AppNotification;
use App\Notifications\Channels\WhatsAppChannel;
use App\Support\Notify;
use App\Support\Settings\Settings;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Bus::fake([CampaignTick::class]);
    $this->owner = User::factory()->withWorkspace('Notice Co')->create(['phone' => '+919800000055']);
    $this->workspace = $this->owner->fresh()->currentWorkspace;
});

test('preferences: email on by default, WhatsApp opt-in; in-app always', function () {
    Notification::fake();
    Notify::managers($this->workspace, 'campaign_completed', fn () => ['Done', 'Body'], '/campaigns/1');
    Notification::assertSentTo($this->owner, AppNotification::class, fn ($n, $channels) => $channels === ['database', 'mail']);

    $this->actingAs($this->owner)->get('/settings/notifications')->assertOk()->assertInertia(fn (Assert $p) => $p->component('settings/notifications')->has('kinds', 7)->where('whatsappAvailable', false));
    $this->actingAs($this->owner)->put('/settings/notifications', ['prefs' => ['campaign_completed' => ['email' => false, 'whatsapp' => true], 'bogus' => ['email' => true]]])->assertRedirect();
    expect($this->owner->fresh()->notification_prefs)->toBe(['campaign_completed' => ['email' => false, 'whatsapp' => true]]);

    Notify::managers($this->workspace, 'campaign_completed', fn () => ['Done', 'Body']);
    Notification::assertSentTo($this->owner, AppNotification::class, fn ($n, $channels) => $channels === ['database', WhatsAppChannel::class]);
});

test('WhatsApp copy goes from the platform notification number to the user phone only', function () {
    $sent = [];
    Http::fake(function ($r) use (&$sent) {
        $sent[] = $r->data();

        return Http::response(['wa_message_id' => 'W'], 202);
    });
    $platform = app(CurrentWorkspace::class)->runAs($this->workspace, fn () => WaNumber::factory()->create(['workspace_id' => $this->workspace->id, 'status' => 'connected']));
    Settings::set(['admin_alerts.sender_number_id' => $platform->id]);
    $this->owner->forceFill(['notification_prefs' => ['import_finished' => ['email' => false, 'whatsapp' => true]]])->save();

    Notify::managers($this->workspace, 'import_finished', fn () => ['Import finished: list.csv', '10 added'], '/contacts/import', $this->owner->fresh());
    expect($sent)->toHaveCount(1)->and($sent[0]['to'])->toBe('919800000055')->and($sent[0]['text'])->toContain('Import finished: list.csv');
    expect($this->owner->notifications()->count())->toBe(1);
});

test('notices are written in each recipient\'s language', function () {
    Notification::fake();
    $this->owner->forceFill(['locale' => 'hi'])->save();
    Notify::managers($this->workspace, 'campaign_completed', fn () => [__('Campaign finished: :name', ['name' => 'X']), 'b']);
    Notification::assertSentTo($this->owner, AppNotification::class, fn ($n) => $n->title !== 'Campaign finished: X' && str_contains($n->title, 'X'));
});

test('onboarding: checklist reflects real setup, can be hidden; the tour shows once', function () {
    $this->actingAs($this->owner)->get('/dashboard')->assertInertia(fn (Assert $p) => $p
        ->has('checklist', 6)->where('checklist.0.done', false)->where('tourDone', false));
    app(CurrentWorkspace::class)->runAs($this->workspace, fn () => WaNumber::factory()->create(['workspace_id' => $this->workspace->id]));
    $this->actingAs($this->owner)->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('checklist.0.done', true));

    $this->actingAs($this->owner)->post('/onboarding', ['tour_done' => true])->assertRedirect();
    $this->actingAs($this->owner)->post('/onboarding', ['checklist_hidden' => true]);
    $this->actingAs($this->owner)->get('/dashboard')->assertInertia(fn (Assert $p) => $p->has('checklist', 0)->where('tourDone', true));
    $this->actingAs($this->owner)->get('/help')->assertOk()->assertInertia(fn (Assert $p) => $p->component('help/index'));
});

test('a finished import notifies the person who started it', function () {
    Notification::fake();
    Storage::fake('local');
    $path = 'imports/t.csv';
    Storage::disk('local')->put($path, "name,phone\nAsha,9800000001\n");
    $import = app(CurrentWorkspace::class)->runAs($this->workspace, fn () => ContactImport::create(['user_id' => $this->owner->id, 'file_path' => $path, 'original_name' => 't.csv', 'status' => 'pending', 'mapping' => ['name' => 'name', 'phone' => 'phone'], 'options' => ['region' => 'IN']]));
    (new ImportContacts($import->id))->handle(app(CurrentWorkspace::class));
    Notification::assertSentTo($this->owner, AppNotification::class, fn ($n) => $n->kind === 'import_finished' && str_contains($n->title, 't.csv'));
});
