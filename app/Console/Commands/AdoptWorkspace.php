<?php

namespace App\Console\Commands;

use App\Enums\WorkspaceRole;
use App\Models\PartnerCharge;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Audit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Move a workspace directly under the platform (no reseller / partner) and make a super admin its owner.
 * Nothing is deleted or re-created: numbers, contacts, chats, deals, campaigns and settings stay as they are.
 * The affected rows are written to storage/app/private/workspace-adoptions/ first (backup), then changed in one
 * transaction:
 *  - workspaces: reseller_id → null, owner_id → the super admin, partner billing fields cleared
 *    (tier, interval, paid-until, trial, read-only from unpaid partner charges);
 *  - workspace_user: the super admin becomes owner; the previous owner stays as admin, other members unchanged;
 *  - users: members tied to the old reseller (users.reseller_id) with no other workspace under it are released
 *    from it, so they log in under the platform brand;
 *  - the old reseller is left as it is (never deleted).
 *
 *   php artisan platform:adopt-workspace 1 --owner=1 --dry-run
 */
class AdoptWorkspace extends Command
{
    protected $signature = 'platform:adopt-workspace {workspace : Workspace id} {--owner= : Super admin user id} {--dry-run : Show the changes, change nothing}';

    protected $description = 'Move a workspace under the platform (no reseller) with a super admin as owner (backs up the rows first)';

    public function handle(): int
    {
        $ws = Workspace::withoutGlobalScopes()->find((int) $this->argument('workspace'));
        $owner = User::find((int) $this->option('owner'));
        if (! $ws || ! $owner || ! $owner->is_super_admin) {
            $this->error('Need an existing workspace and --owner=<super admin user id>.');

            return self::FAILURE;
        }
        if (PartnerCharge::where('workspace_id', $ws->id)->where('status', 'pending')->exists()) {
            $this->error('The workspace has pending partner charges; settle or waive them first.');

            return self::FAILURE;
        }

        $resellerId = $ws->reseller_id;
        $members = DB::table('workspace_user')->where('workspace_id', $ws->id)->get();
        $release = $resellerId ? User::whereIn('id', $members->pluck('user_id'))->where('reseller_id', $resellerId)->get()
            ->filter(fn (User $u) => ! DB::table('workspace_user')->join('workspaces', 'workspaces.id', '=', 'workspace_user.workspace_id')
                ->where('workspace_user.user_id', $u->id)->where('workspaces.id', '!=', $ws->id)->where('workspaces.reseller_id', $resellerId)->exists()) : collect();

        $plan = [
            'workspace' => $ws->id, 'name' => $ws->name, 'reseller_id' => "{$resellerId} → null", 'owner_id' => "{$ws->owner_id} → {$owner->id}",
            'members' => $members->map(fn ($m) => $m->user_id.':'.$m->role.($m->user_id === $ws->owner_id && $m->user_id !== $owner->id ? ' → admin' : ''))->implode(', '),
            'add_owner_membership' => $members->contains('user_id', $owner->id) ? 'role → owner' : "insert {$owner->id}:owner",
            'release_users_from_reseller' => $release->pluck('id')->implode(', ') ?: 'none',
        ];
        foreach ($plan as $k => $v) {
            $this->line(str_pad($k, 28).$v);
        }
        if ($this->option('dry-run')) {
            $this->info('Dry run: nothing changed.');

            return self::SUCCESS;
        }

        // Backup of every row this touches.
        $file = 'workspace-adoptions/workspace-'.$ws->id.'-'.now()->format('Ymd-His').'.json';
        Storage::disk('local')->put($file, json_encode([
            'at' => now()->toIso8601String(),
            'workspace' => DB::table('workspaces')->where('id', $ws->id)->first(),
            'workspace_user' => $members,
            'users' => DB::table('users')->whereIn('id', $members->pluck('user_id')->push($owner->id))->get(['id', 'reseller_id', 'current_workspace_id']),
            'reseller' => $resellerId ? DB::table('resellers')->where('id', $resellerId)->first() : null,
        ], JSON_PRETTY_PRINT));
        $this->line('Backup: '.Storage::disk('local')->path($file));

        DB::transaction(function () use ($ws, $owner, $members, $release, $resellerId) {
            $previousOwner = $ws->owner_id;
            $ws->forceFill([
                'reseller_id' => null, 'owner_id' => $owner->id,
                'partner_tier' => null, 'partner_interval' => null, 'partner_paid_until' => null, 'partner_trial_ends_at' => null,
                ...($ws->read_only_reason === 'partner_unpaid' ? ['read_only_at' => null, 'read_only_reason' => null] : []),
            ])->save();

            if ($previousOwner && $previousOwner !== $owner->id) {
                DB::table('workspace_user')->where('workspace_id', $ws->id)->where('user_id', $previousOwner)->where('role', WorkspaceRole::Owner->value)
                    ->update(['role' => WorkspaceRole::Admin->value, 'updated_at' => now()]);
            }
            if ($members->contains('user_id', $owner->id)) {
                DB::table('workspace_user')->where('workspace_id', $ws->id)->where('user_id', $owner->id)->update(['role' => WorkspaceRole::Owner->value, 'updated_at' => now()]);
            } else {
                DB::table('workspace_user')->insert(['workspace_id' => $ws->id, 'user_id' => $owner->id, 'role' => WorkspaceRole::Owner->value, 'created_at' => now(), 'updated_at' => now()]);
            }
            foreach ($release as $u) {
                $u->forceFill(['reseller_id' => null])->save();
            }
            if (! $owner->current_workspace_id) {
                $owner->forceFill(['current_workspace_id' => $ws->id])->save();
            }
            Audit::log('admin.workspace_adopted', $ws, ['from_reseller' => $resellerId, 'owner' => $owner->id, 'previous_owner' => $previousOwner,
                'released_users' => $release->pluck('id')->all()], actor: $owner, workspaceId: $ws->id);
        });

        $this->info("Workspace {$ws->id} now belongs to the platform, owner {$owner->email}.");
        if ($resellerId) {
            $this->line('Old reseller #'.$resellerId.' now has '.Workspace::withoutGlobalScopes()->where('reseller_id', $resellerId)->count().' customer workspace(s); left as it is.');
        }

        return self::SUCCESS;
    }
}
