<?php

use App\Http\Controllers\BannerController;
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

test('preferences: in-app + email on; WhatsApp on by default only for numbers, payments, plan, support, security; receipts and security always by email', function () {
    Notification::fake();
    $this->owner->forceFill(['phone' => '919800000001'])->save();
    Notify::managers($this->workspace, 'campaign_completed', fn () => ['Done', 'Body'], '/campaigns/1');
    Notification::assertSentTo($this->owner, AppNotification::class, fn ($n, $channels) => $channels === ['database', 'mail']);
    Notify::managers($this->workspace, 'support', fn () => ['Reply', 'Body']);
    Notification::assertSentTo($this->owner, AppNotification::class, fn ($n, $channels) => $channels === ['database', 'mail', WhatsAppChannel::class]);

    $this->actingAs($this->owner)->get('/settings/notifications')->assertOk()->assertInertia(fn (Assert $p) => $p->component('settings/notifications')->has('kinds', 9)
        ->where('kinds', fn ($k) => collect($k)->firstWhere('key', 'payment')['email_locked'] === true && ! collect($k)->contains('key', 'admin_system')));
    $this->actingAs($this->owner)->put('/settings/notifications', ['prefs' => [
        'campaign_completed' => ['inapp' => false, 'email' => false, 'whatsapp' => true], 'payment' => ['inapp' => true, 'email' => false, 'whatsapp' => false], 'bogus' => ['email' => true],
    ]])->assertRedirect();
    expect($this->owner->fresh()->notification_prefs)->toBe(['campaign_completed' => ['inapp' => false, 'email' => false, 'whatsapp' => true], 'payment' => ['inapp' => true, 'email' => true, 'whatsapp' => false]]);

    Notify::managers($this->workspace, 'campaign_completed', fn () => ['Done', 'Body']);
    Notification::assertSentTo($this->owner, AppNotification::class, fn ($n, $channels) => $channels === [WhatsAppChannel::class]);
    expect($this->owner->fresh()->wantsNotification('security', 'email'))->toBeTrue();
});

test('bell: read one, delete one, mark all read, clear all: only this user\'s own notices', function () {
    $other = User::factory()->create();
    foreach ([$this->owner, $this->owner, $this->owner, $other] as $u) {
        $u->notify(new AppNotification('support', 'T', 'B'));
    }
    [$a, $b] = $this->owner->notifications()->pluck('id')->all();
    $this->actingAs($this->owner)->postJson("/notifications/{$a}/read")->assertJson(['unread' => 2]);
    $this->actingAs($this->owner)->deleteJson("/notifications/{$b}")->assertJson(['unread' => 1]);
    $this->actingAs($this->owner)->postJson('/notifications/read')->assertJson(['unread' => 0]);
    $this->actingAs($this->owner)->deleteJson('/notifications')->assertOk();
    expect($this->owner->notifications()->count())->toBe(0)->and($other->notifications()->count())->toBe(1);
});

test('banner dismiss is per user and per incident; it never turns notices off', function () {
    $this->actingAs($this->owner)->post('/banners/dismiss', ['id' => 'numdown:12:2026-12-08T10:00:00+00:00'])->assertRedirect();
    $this->actingAs($this->owner)->post('/banners/dismiss', ['id' => '<script>'])->assertSessionHasErrors('id');
    expect(BannerController::dismissed($this->owner->fresh()))->toBe(['numdown:12:2026-12-08T10:00:00+00:00'])
        ->and(BannerController::dismissed(User::factory()->create()))->toBe([])
        ->and($this->owner->fresh()->wantsNotification('number_disconnected', 'whatsapp'))->toBeTrue();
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

test('at most 3 notification WhatsApp per user per day: the 4th goes in-app + email only', function () {
    $this->owner->forceFill(['phone' => '919800000001', 'notification_prefs' => ['support' => ['inapp' => false, 'email' => false, 'whatsapp' => true]]])->save();
    $u = $this->owner->fresh();
    foreach (range(1, 3) as $i) {
        expect($u->notificationChannels('support'))->toBe([WhatsAppChannel::class]);
        $u->countWhatsappNotice();
    }
    expect($u->notificationChannels('support'))->toBe(['database', 'mail'])->and($u->whatsappAllowance())->toBeFalse();
    $this->travel(1)->days();
    expect($u->whatsappAllowance())->toBeTrue();
});
