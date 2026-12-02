<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminRole;
use App\Models\Reseller;
use App\Models\User;
use App\Support\Audit;
use App\Support\Permissions\AdminPermissions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Platform roles (super admin only): custom sub-admin roles with per-module checkboxes, promoting
 * users to super admin / sub-admin, revoking, and turning a user into a reseller (or revoking it).
 * The last super admin can never be demoted. Every change is audit-logged.
 */
class RoleController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/roles', [
            'roles' => AdminRole::withCount('users')->orderBy('name')->get()->map(fn (AdminRole $r) => [
                'id' => $r->id, 'name' => $r->name, 'description' => $r->description, 'permissions' => $r->permissions, 'users' => $r->users_count,
            ]),
            'modules' => collect(AdminPermissions::MODULES)->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values(),
            'admins' => User::where('is_super_admin', true)->orWhereNotNull('admin_role_id')->with('adminRole:id,name')->orderBy('name')->get()
                ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'super' => $u->is_super_admin, 'role' => $u->adminRole?->name]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $role = AdminRole::create($this->validated($request));
        Audit::log('admin.role_created', $role, ['name' => $role->name, 'permissions' => $role->permissions]);

        return back()->with('success', __('Role ":name" created.', ['name' => $role->name]));
    }

    public function update(Request $request, int $adminRole): RedirectResponse
    {
        $role = AdminRole::findOrFail($adminRole);
        $before = $role->permissions;
        $role->update($this->validated($request, $role));
        Audit::log('admin.role_updated', $role, ['name' => $role->name, 'added' => array_values(array_diff($role->permissions, $before)), 'removed' => array_values(array_diff($before, $role->permissions))]);

        return back()->with('success', __('Role ":name" saved.', ['name' => $role->name]));
    }

    public function destroy(int $adminRole): RedirectResponse
    {
        $role = AdminRole::findOrFail($adminRole);
        $users = $role->users()->count();
        $role->delete(); // users.admin_role_id -> null: those sub-admins lose admin access
        Audit::log('admin.role_deleted', $role, ['name' => $role->name, 'users_revoked' => $users]);

        return back()->with('success', __('Role deleted.'));
    }

    /** Set a user's platform role: super_admin, sub_admin (with role) or none. */
    public function platformRole(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'role' => ['required', Rule::in(['super_admin', 'sub_admin', 'none'])],
            'admin_role_id' => ['required_if:role,sub_admin', 'nullable', 'integer', Rule::exists('admin_roles', 'id')],
        ]);

        $before = $user->is_super_admin ? 'super_admin' : ($user->admin_role_id ? 'sub_admin' : 'none');
        if ($user->is_super_admin && $data['role'] !== 'super_admin') {
            self::guardLastSuperAdmin($user);
        }
        abort_if($user->isSuspended() && $data['role'] !== 'none', 422, __('Unsuspend this user first.'));

        DB::transaction(fn () => $user->forceFill([
            'is_super_admin' => $data['role'] === 'super_admin',
            'admin_role_id' => $data['role'] === 'sub_admin' ? $data['admin_role_id'] : null,
        ])->save());

        Audit::log('admin.platform_role_changed', $user, ['email' => $user->email, 'from' => $before, 'to' => $data['role'], 'admin_role' => $user->adminRole?->name]);

        return back()->with('success', match ($data['role']) {
            'super_admin' => __(':name is now a super admin.', ['name' => $user->name]),
            'sub_admin' => __(':name is now a sub-admin (:role).', ['name' => $user->name, 'role' => $user->adminRole?->name]),
            default => __('Admin access revoked for :name.', ['name' => $user->name]),
        });
    }

    /** Make the user a reseller: creates (or re-activates) their reseller record. */
    public function makeReseller(Request $request, User $user): RedirectResponse
    {
        abort_if($user->is_super_admin, 422, __('Super admins cannot own a reseller account.'));

        if ($existing = $user->ownedReseller) {
            $existing->forceFill(['status' => Reseller::STATUS_ACTIVE])->save();
            Audit::log('admin.reseller_granted', $existing, ['email' => $user->email, 'reactivated' => true]);

            return back()->with('success', __(':name is a reseller again.', ['name' => $user->name]));
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:63', 'regex:/^[a-z0-9]([a-z0-9-]*[a-z0-9])?$/', Rule::unique(Reseller::class), Rule::notIn(config('msgsaas.reserved_subdomains'))],
        ]);
        $slug = $data['slug'] ?? null;
        if (! $slug) {
            $base = Str::slug($data['name']) ?: 'reseller';
            $slug = $base;
            for ($i = 2; Reseller::where('slug', $slug)->exists() || in_array($slug, config('msgsaas.reserved_subdomains'), true); $i++) {
                $slug = $base.'-'.$i;
            }
        }

        $reseller = DB::transaction(function () use ($user, $data, $slug) {
            $reseller = Reseller::create(['owner_user_id' => $user->id, 'name' => $data['name'], 'slug' => $slug]);
            $reseller->branding()->create(['app_name' => $data['name']]);
            $user->forceFill(['reseller_id' => $reseller->id])->save();

            return $reseller;
        });
        Audit::log('admin.reseller_granted', $reseller, ['email' => $user->email, 'slug' => $slug]);

        return back()->with('success', __(':name is now a reseller (:slug).', ['name' => $user->name, 'slug' => $slug]));
    }

    /** Revoke reseller access: the reseller record is suspended (customers and data are kept). */
    public function revokeReseller(User $user): RedirectResponse
    {
        $reseller = $user->ownedReseller;
        abort_unless($reseller, 404);
        $reseller->forceFill(['status' => Reseller::STATUS_SUSPENDED])->save();
        Audit::log('admin.reseller_revoked', $reseller, ['email' => $user->email]);

        return back()->with('success', __('Reseller access revoked for :name. Their customers keep working.', ['name' => $user->name]));
    }

    /** Throws when $user is the only super admin left (demote, suspend or delete would lock the panel). */
    public static function guardLastSuperAdmin(User $user): void
    {
        if ($user->is_super_admin && User::where('is_super_admin', true)->whereNull('suspended_at')->whereKeyNot($user->id)->doesntExist()) {
            throw ValidationException::withMessages(['role' => __('This is the last super admin. Promote someone else first.')]);
        }
    }

    /** @return array{name: string, description: ?string, permissions: list<string>} */
    private function validated(Request $request, ?AdminRole $role = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('admin_roles', 'name')->ignore($role?->id)],
            'description' => ['nullable', 'string', 'max:255'],
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', Rule::in(AdminPermissions::all())],
        ]);
        $data['permissions'] = array_values(array_unique($data['permissions']));

        return $data;
    }
}
