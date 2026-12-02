<?php

use App\Jobs\RunBackup;
use App\Jobs\StageBackupDownload;
use App\Models\AdminNote;
use App\Models\User;
use App\Models\WaNumber;
use App\Models\Workspace;
use App\Notifications\AppNotification;
use App\Support\Admin\Backups;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->admin = User::factory()->superAdmin()->create(['password' => bcrypt('admin-pass-1')]);
    $this->owner = User::factory()->withWorkspace('Risky Co')->create();
    $this->ws = $this->owner->fresh()->currentWorkspace;
});

test('numbers monitor: at-risk filter, disconnect reasons, notify owners in bulk', function () {
    Notification::fake();
    [$bad, $down] = app(CurrentWorkspace::class)->runAs($this->ws, fn () => [
        WaNumber::factory()->create(['workspace_id' => $this->ws->id, 'status' => 'connected', 'health_score' => 40]),
        WaNumber::factory()->create(['workspace_id' => $this->ws->id, 'status' => 'disconnected', 'last_error' => 'logged_out_elsewhere', 'health_score' => 90]),
    ]);
    $this->actingAs($this->admin)->get('/admin/numbers?status=at_risk')->assertInertia(fn (Assert $p) => $p->has('numbers.data', 1)->where('numbers.data.0.id', $bad->id)->where('counts.at_risk', 1)->where('reasons.logged_out_elsewhere', 1));
    $this->actingAs($this->admin)->post('/admin/numbers/notify', ['ids' => [$bad->id, $down->id], 'title' => 'Please reconnect', 'message' => 'Scan again'])->assertRedirect();
    Notification::assertSentTo($this->owner, AppNotification::class, fn ($n) => $n->title === 'Please reconnect' && str_contains($n->body, 'Numbers:'));
    Notification::assertSentToTimes($this->owner, AppNotification::class, 1); // one notice per workspace
});

test('abuse actions: warn, throttle, pause and review are applied, noted and audited', function () {
    Notification::fake();
    $this->actingAs($this->admin)->get('/admin/abuse')->assertOk()->assertInertia(fn (Assert $p) => $p->component('admin/abuse')->has('thresholds'));
    $this->actingAs($this->admin)->post("/admin/abuse/{$this->ws->id}", ['action' => 'pause'])->assertSessionHasErrors('reason');
    $this->actingAs($this->admin)->post("/admin/abuse/{$this->ws->id}", ['action' => 'warn', 'message' => 'Slow down please'])->assertRedirect();
    Notification::assertSentTo($this->owner, AppNotification::class, fn ($n) => $n->body === 'Slow down please');
    $this->actingAs($this->admin)->post("/admin/abuse/{$this->ws->id}", ['action' => 'throttle', 'per_hour' => 100]);
    $this->actingAs($this->admin)->post("/admin/abuse/{$this->ws->id}", ['action' => 'pause', 'reason' => 'Spam reports']);
    $this->actingAs($this->admin)->post("/admin/abuse/{$this->ws->id}", ['action' => 'review', 'days' => 3]);
    $ws = $this->ws->fresh();
    expect($ws->throttle_per_hour)->toBe(100)->and($ws->sendingBlock())->toBe('admin')->and($ws->abuse_reviewed_until->isAfter(now()->addDays(2)))->toBeTrue();
    expect(AdminNote::count())->toBe(4)->and(\App\Models\AuditLog::where('action', 'like', 'admin.abuse_%')->count())->toBe(4);
    $this->actingAs($this->admin)->get('/admin/abuse')->assertInertia(fn (Assert $p) => $p->has('restricted', 1));

    $this->actingAs(adminWith(['safety.view']))->post("/admin/abuse/{$this->ws->id}", ['action' => 'warn', 'message' => 'x'])->assertForbidden();
});

test('backups: super admins only; run is queued once; download needs the password and is for the same admin only', function () {
    Queue::fake();
    $dir = storage_path('framework/testing/backups');
    File::deleteDirectory($dir);
    File::ensureDirectoryExists("{$dir}/nightly/20261201-024000");
    File::put("{$dir}/nightly/20261201-024000/db-msgsaas.sql.gz", str_repeat('x', 2048));
    config(['msgsaas.backup_dir' => $dir, 'msgsaas.backup_staging_dir' => storage_path('framework/testing/staging')]);
    Backups::scan();

    $this->actingAs($this->admin)->get('/admin/backups')->assertInertia(fn (Assert $p) => $p->component('admin/backups')->where('backups.0.id', 'nightly/20261201-024000')->where('backups.0.db_bytes', 2048));
    $this->actingAs(adminWith(['system.manage', 'overview.view']))->get('/admin/backups')->assertForbidden();

    $this->actingAs($this->admin)->post('/admin/backups/run')->assertRedirect();
    $this->actingAs($this->admin)->post('/admin/backups/run')->assertRedirect();
    Queue::assertPushed(RunBackup::class, 1);

    $this->actingAs($this->admin)->post('/admin/backups/download', ['id' => 'nightly/20261201-024000', 'password' => 'wrong'])->assertSessionHasErrors('password');
    Queue::assertNotPushed(StageBackupDownload::class);
    $this->actingAs($this->admin)->post('/admin/backups/download', ['id' => 'nightly/20261201-024000', 'password' => 'admin-pass-1'])->assertRedirect();
    Queue::assertPushed(StageBackupDownload::class);

    (new StageBackupDownload($this->admin->id, 'nightly/20261201-024000'))->handle();
    $token = collect(File::files(storage_path('framework/testing/staging')))->first()->getBasename('.sql.gz');
    $other = User::factory()->superAdmin()->create();
    $this->actingAs($other)->withSession(['auth.password_confirmed_at' => time()])->get("/admin/backups/file/{$token}")->assertRedirect('/admin/backups');
    $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()])->get("/admin/backups/file/{$token}")->assertOk()->assertDownload('nightly-20261201-024000-db-msgsaas.sql.gz');
    expect(Cache::has("backup-download:{$token}"))->toBeFalse();
    File::deleteDirectory($dir);
    File::deleteDirectory(storage_path('framework/testing/staging'));
});
