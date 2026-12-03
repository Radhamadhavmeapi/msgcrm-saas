<?php

use App\Models\Reseller;
use App\Models\User;
use App\Models\WaNumber;
use App\Models\Workspace;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

test('a reseller workspace moves under the platform with a super admin owner; data and number untouched; backup first', function () {
    Storage::fake('local');
    $reseller = Reseller::factory()->create(['partner_status' => 'legacy']);
    $customer = User::factory()->withWorkspace('My shop')->create(['reseller_id' => $reseller->id]);
    $ws = $customer->fresh()->currentWorkspace;
    $ws->forceFill(['reseller_id' => $reseller->id, 'partner_tier' => 'starter', 'partner_paid_until' => now()->addYear()])->save();
    $agent = User::factory()->create(['reseller_id' => $reseller->id]);
    $ws->users()->attach($agent->id, ['role' => 'agent']);
    $number = app(CurrentWorkspace::class)->runAs($ws, fn () => WaNumber::factory()->create(['workspace_id' => $ws->id, 'status' => 'connected']));
    $admin = User::factory()->create(['is_super_admin' => true]);

    $this->artisan('platform:adopt-workspace', ['workspace' => $ws->id, '--owner' => $customer->id])->assertFailed(); // not a super admin
    $this->artisan('platform:adopt-workspace', ['workspace' => $ws->id, '--owner' => $admin->id, '--dry-run' => true])->assertSuccessful();
    expect($ws->fresh()->reseller_id)->toBe($reseller->id);

    $this->artisan('platform:adopt-workspace', ['workspace' => $ws->id, '--owner' => $admin->id])
        ->expectsOutputToContain('now has 0 customer workspace(s)')->assertSuccessful();

    $ws = Workspace::withoutGlobalScopes()->find($ws->id);
    expect($ws)->reseller_id->toBeNull()->owner_id->toBe($admin->id)->name->toBe('My shop')->partner_tier->toBeNull()->partner_paid_until->toBeNull();
    expect(DB::table('workspace_user')->where('workspace_id', $ws->id)->orderBy('user_id')->pluck('role', 'user_id')->all())
        ->toBe([$customer->id => 'admin', $agent->id => 'agent', $admin->id => 'owner']);
    expect($customer->fresh()->reseller_id)->toBeNull()->and($agent->fresh()->reseller_id)->toBeNull()
        ->and($admin->fresh()->current_workspace_id)->toBe($ws->id)
        ->and($number->fresh()->status)->toBe('connected')->and($number->fresh()->workspace_id)->toBe($ws->id)
        ->and(Reseller::find($reseller->id))->not->toBeNull();
    $backup = Storage::disk('local')->files('workspace-adoptions');
    expect($backup)->toHaveCount(1)->and(json_decode(Storage::disk('local')->get($backup[0]), true)['workspace']['reseller_id'])->toBe($reseller->id);
});
