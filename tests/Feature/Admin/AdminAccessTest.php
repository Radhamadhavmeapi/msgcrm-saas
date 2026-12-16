<?php

use App\Models\AdminNote;
use App\Models\Announcement;
use App\Models\CannedReply;
use App\Models\FollowupPerson;
use App\Models\Plan;
use App\Models\Reseller;
use App\Models\SupportTicket;
use App\Models\User;
use App\Models\UserSession;
use App\Models\WaNumber;
use App\Models\Workspace;
use App\Support\Docs\HelpCentre;
use Illuminate\Support\Facades\Route;

test('non-admins get 403 on every admin route', function () {
    $customer = User::factory()->withWorkspace()->create();
    $ids = [
        'user' => User::factory()->create()->id,
        'workspace' => Workspace::factory()->create()->id,
        'reseller' => Reseller::factory()->create()->id,
        'plan' => Plan::create(['name' => 'P', 'price' => 0, 'interval' => 'month'])->id,
        'announcement' => Announcement::create(['title' => 'A'])->id,
        'number' => WaNumber::withoutGlobalScopes()->create(['workspace_id' => $customer->current_workspace_id, 'connect_method' => 'qr', 'status' => 'pending'])->id,
        'session' => UserSession::create(['user_id' => $customer->id, 'session_id' => 'sess-'.uniqid()])->id,
        'note' => AdminNote::create(['notable_type' => 'user', 'notable_id' => $customer->id, 'body' => 'x'])->id,
        'kind' => 'gst_summary',
        'token' => str_repeat('a', 40),
        'ticket' => SupportTicket::create(['user_id' => $customer->id, 'subject' => 's', 'category' => 'other'])->id,
        'message' => 1,
        'index' => 0,
        'reply' => CannedReply::create(['title' => 't', 'body' => 'b'])->id,
        'tab' => 'general',
        'uuid' => 'abc',
        'slug' => array_key_first(HelpCentre::files()),
        'locale' => 'en',
        'alertEvent' => 'lead_qualified',
        'stage' => 'lead_new',
        'person' => FollowupPerson::create(['kind' => 'lead', 'name' => 'x'])->id,
        'action' => 'snooze',
        'channel' => 'email',
        'release' => \App\Models\AppRelease::create(['version_code' => 1, 'version_name' => '0.0.1'])->id,
        'episode' => \App\Models\Episode::create(['title' => 'x', 'slug' => 'x'])->id,
    ];

    $checked = 0;

    foreach (Route::getRoutes() as $route) {
        if (! str_starts_with((string) $route->getName(), 'admin.')) {
            continue;
        }

        $uri = preg_replace_callback('/\{(\w+)\??\}/', fn ($m) => $ids[$m[1]] ?? '1', $route->uri());

        foreach (array_diff($route->methods(), ['HEAD']) as $method) {
            expect($this->actingAs($customer)->call($method, '/'.$uri)->status())->toBe(403, "{$method} /{$uri}");
            $checked++;
        }
    }

    expect($checked)->toBeGreaterThan(40);
});

test('admins can open every admin page', function (string $path) {
    $this->actingAs(User::factory()->superAdmin()->create())->get($path)->assertOk();
})->with(['/admin', '/admin/users', '/admin/workspaces', '/admin/resellers', '/admin/numbers', '/admin/plans', '/admin/payments', '/admin/coupons', '/admin/invoices', '/admin/settings/general', '/admin/announcements', '/admin/audit-logs', '/admin/system']);
