<?php

namespace App\Http\Controllers\Admin;

use App\Concerns\PasswordValidationRules;
use App\Http\Controllers\Controller;
use App\Models\AdminNote;
use App\Models\AdminRole;
use App\Models\AuditLog;
use App\Models\LoginEvent;
use App\Models\Plan;
use App\Models\Reseller;
use App\Models\User;
use App\Models\UserSession;
use App\Models\Wallet;
use App\Models\Workspace;
use App\Notifications\WelcomeNotification;
use App\Support\Admin\Admin360;
use App\Support\Audit;
use App\Support\Billing\Expiry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin -> Users. Every action is audit-logged. Super admins (and yourself) are protected from
 * suspend / delete / impersonate / password changes from this panel.
 */
class UserController extends Controller
{
    use PasswordValidationRules;

    public function index(Request $request): Response
    {
        $f = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:active,suspended,verified,unverified,admins,expiring,expired'],
            'reseller' => ['nullable', 'string', 'max:20'],
            'plan' => ['nullable', 'string', 'max:20'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        return Inertia::render('admin/users/index', [
            'users' => $this->filtered($f)
                ->with(['reseller:id,name', 'workspaces' => fn ($q) => $q->with('plan:id,name')->orderBy('workspace_user.id')])
                ->withCount('workspaces')
                ->latest()
                ->paginate(25)->withQueryString()
                ->through(fn (User $u) => $this->row($u, $request->user())),
            'filters' => ['search' => $f['search'] ?? '', 'status' => $f['status'] ?? null, 'reseller' => $f['reseller'] ?? null, 'plan' => $f['plan'] ?? null, 'from' => $f['from'] ?? null, 'to' => $f['to'] ?? null],
            'counts' => [
                'all' => User::count(),
                'active' => User::whereNull('suspended_at')->count(),
                'suspended' => User::whereNotNull('suspended_at')->count(),
                'verified' => User::whereNotNull('email_verified_at')->count(),
                'unverified' => User::whereNull('email_verified_at')->count(),
                'admins' => User::where('is_super_admin', true)->count(),
                'expiring' => User::whereHas('workspaces', fn ($w) => $w->whereBetween('plan_expires_at', [now(), now('Asia/Kolkata')->addDays(7)->endOfDay()]))->count(),
                'expired' => User::whereHas('workspaces', fn ($w) => $w->where('plan_expires_at', '<', now()))->count(),
            ],
            'resellers' => Reseller::orderBy('name')->get(['id', 'name']),
            'plans' => Plan::whereNull('reseller_id')->orderBy('sort')->get(['id', 'name']),
        ]);
    }

    /**
     * @param  array<string, mixed>  $f
     */
    private function filtered(array $f): Builder
    {
        $search = trim((string) ($f['search'] ?? ''));

        return User::query()
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%")))
            ->when(($f['status'] ?? null) === 'active', fn ($q) => $q->whereNull('suspended_at'))
            ->when(($f['status'] ?? null) === 'suspended', fn ($q) => $q->whereNotNull('suspended_at'))
            ->when(($f['status'] ?? null) === 'verified', fn ($q) => $q->whereNotNull('email_verified_at'))
            ->when(($f['status'] ?? null) === 'unverified', fn ($q) => $q->whereNull('email_verified_at'))
            ->when(($f['status'] ?? null) === 'admins', fn ($q) => $q->where('is_super_admin', true))
            ->when(($f['status'] ?? null) === 'expiring', fn ($q) => $q->whereHas('workspaces', fn ($w) => $w->whereBetween('plan_expires_at', [now(), now('Asia/Kolkata')->addDays(7)->endOfDay()])))
            ->when(($f['status'] ?? null) === 'expired', fn ($q) => $q->whereHas('workspaces', fn ($w) => $w->where('plan_expires_at', '<', now())))
            ->when(($f['reseller'] ?? null) === 'direct', fn ($q) => $q->whereNull('reseller_id'))
            ->when(ctype_digit((string) ($f['reseller'] ?? '')), fn ($q) => $q->where('reseller_id', (int) $f['reseller']))
            ->when(($f['plan'] ?? null) === 'none', fn ($q) => $q->whereDoesntHave('workspaces', fn ($w) => $w->whereNotNull('plan_id')))
            ->when(ctype_digit((string) ($f['plan'] ?? '')), fn ($q) => $q->whereHas('workspaces', fn ($w) => $w->where('plan_id', (int) $f['plan'])))
            ->when($f['from'] ?? null, fn ($q, $d) => $q->where('created_at', '>=', $d))
            ->when($f['to'] ?? null, fn ($q, $d) => $q->where('created_at', '<', now()->parse($d)->addDay()));
    }

    /**
     * @return array<string, mixed>
     */
    private function row(User $u, User $me): array
    {
        $ws = $u->workspaces->first();

        return [
            'id' => $u->id,
            'name' => $u->name,
            'email' => $u->email,
            'phone' => $u->phone,
            'reseller' => $u->reseller?->name,
            'workspaces' => $u->workspaces_count ?? $u->workspaces->count(),
            'plan' => $ws?->plan?->name,
            'plan_expires_at' => $ws?->plan_expires_at?->toIso8601String(),
            'days_left' => Expiry::daysLeft($ws?->plan_expires_at),
            'is_super_admin' => $u->is_super_admin,
            'admin_role_id' => $u->admin_role_id,
            'admin_role' => $u->adminRole?->name,
            'is_reseller' => $u->ownedReseller?->isActive() ?? false,
            'two_factor' => $u->two_factor_confirmed_at !== null,
            'verified' => $u->email_verified_at !== null,
            'suspended' => $u->isSuspended(),
            'created_at' => $u->created_at->toIso8601String(),
            'can_act' => $this->canAct($u, $me),
            'tags' => $u->admin_tags ?? [],
        ];
    }

    private function canAct(User $target, User $me): bool
    {
        // Nobody acts on themselves or on super admins here; sub-admins also leave other admins alone.
        return ! $target->is_super_admin && ! $target->is($me) && ($me->is_super_admin || $target->admin_role_id === null);
    }

    public function show(Request $request, User $user): Response
    {
        $user->load(['reseller:id,name', 'workspaces' => fn ($q) => $q->with('plan:id,name')]);

        return Inertia::render('admin/users/show', [
            'user' => [
                ...$this->row($user, $request->user()),
                'locale' => $user->locale,
                'last_login_at' => AuditLog::where('action', 'auth.login')->where('actor_id', $user->id)->latest('id')->value('created_at')?->toIso8601String(),
            ],
            'workspaces' => $user->workspaces->map(fn (Workspace $w) => [
                'id' => $w->id,
                'name' => $w->name,
                'role' => $w->pivot->role,
                'status' => $w->status,
                'plan_id' => $w->plan_id,
                'plan' => $w->plan?->name,
                'plan_expires_at' => $w->plan_expires_at?->toDateString(),
                'is_owner' => $w->owner_id === $user->id,
                'wallet' => Wallet::where('workspace_id', $w->id)->value('balance') ?? '0.00',
            ]),
            'activity' => AuditLog::with('actor:id,name,email')
                ->where(fn ($q) => $q->where('actor_id', $user->id)->orWhere(fn ($q) => $q->where('subject_type', 'User')->where('subject_id', $user->id)))
                ->latest('id')->limit(20)->get()->map(fn (AuditLog $l) => AuditLogController::present($l)),
            'plans' => Plan::whereNull('reseller_id')->orderBy('sort')->get(['id', 'name']),
            'adminRoles' => $request->user()->is_super_admin ? AdminRole::orderBy('name')->get(['id', 'name']) : [],
            // 360°: billing, numbers, usage, security, notes, tags.
            'payments' => Admin360::payments($user->workspaces->pluck('id')),
            'invoices' => Admin360::invoices($user->workspaces->pluck('id')),
            'numbers' => Admin360::numbers($user->workspaces->pluck('id')),
            'usage' => $user->workspaces->mapWithKeys(fn (Workspace $w) => [$w->id => Admin360::usage($w)]),
            'logins' => LoginEvent::where('user_id', $user->id)->latest('id')->limit(30)->get()->map(fn (LoginEvent $l) => [
                ...$l->only(['id', 'ip', 'device', 'location', 'success']), 'impersonated' => $l->impersonated_by !== null, 'created_at' => $l->created_at?->toIso8601String(),
            ]),
            'sessions' => UserSession::where('user_id', $user->id)->whereNull('revoked_at')->latest('last_activity')->limit(20)->get()->map(fn (UserSession $s) => [
                ...$s->only(['id', 'ip', 'device', 'location']), 'last_activity' => $s->last_activity?->toIso8601String(), 'created_at' => $s->created_at?->toIso8601String(),
                'current' => $request->hasSession() && $s->session_id === $request->session()->getId(),
            ]),
            'notes' => Admin360::notes($user),
            'tags' => $user->admin_tags ?? [],
            'tagOptions' => Admin360::USER_TAGS,
            'isLastSuperAdmin' => $user->is_super_admin && User::where('is_super_admin', true)->whereNull('suspended_at')->count() <= 1,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique(User::class, 'email')],
            'phone' => ['nullable', 'string', 'max:32'],
            'password' => ['nullable', ...array_filter($this->passwordRules(), fn ($r) => $r !== 'required' && $r !== 'confirmed')],
            'workspace_name' => ['required', 'string', 'max:100'],
            'plan_id' => ['nullable', 'integer', Rule::exists('plans', 'id')],
            'mark_verified' => ['boolean'],
            'send_welcome' => ['boolean'],
        ]);

        $generated = empty($data['password']) ? Str::password(16, symbols: false) : null;

        $user = DB::transaction(function () use ($data, $generated) {
            $user = User::create([
                'name' => $data['name'],
                'email' => Str::lower($data['email']),
                'phone' => $data['phone'] ?? null,
                'password' => $generated ?? $data['password'],
            ]);
            $user->forceFill(['email_verified_at' => ($data['mark_verified'] ?? true) ? now() : null])->save();

            $workspace = Workspace::createFor($user, $data['workspace_name']);
            $workspace->forceFill(['plan_id' => $data['plan_id'] ?? null])->save();
            $user->switchWorkspace($workspace);

            return $user;
        });

        if ($data['send_welcome'] ?? false) {
            $user->notify(new WelcomeNotification($data['workspace_name']));
        }

        Audit::log('admin.user_created', $user, ['email' => $user->email, 'verified' => $user->email_verified_at !== null, 'welcome' => (bool) ($data['send_welcome'] ?? false)]);
        $this->toast(__('User created.'));

        return redirect()->route('admin.users.show', $user)->with('generatedPassword', $generated);
    }

    public function verify(User $user): RedirectResponse
    {
        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
            Audit::log('admin.email_verified', $user, ['email' => $user->email]);
        }

        $this->toast(__('Email marked as verified.'));

        return back();
    }

    public function setPassword(Request $request, User $user): RedirectResponse
    {
        $this->guard($request, $user);

        $data = $request->validate([
            'password' => ['nullable', 'required_unless:generate,true', ...array_filter($this->passwordRules(), fn ($r) => $r !== 'required' && $r !== 'confirmed')],
            'generate' => ['boolean'],
        ]);

        $password = ($data['generate'] ?? false) ? Str::password(16, symbols: false) : $data['password'];
        $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();

        Audit::log('admin.password_set', $user, ['email' => $user->email, 'generated' => (bool) ($data['generate'] ?? false)]);
        $this->toast(__('Password changed.'));

        // Shown once on the next page, never stored or logged.
        return back()->with('generatedPassword', ($data['generate'] ?? false) ? $password : null);
    }

    public function sendReset(User $user): RedirectResponse
    {
        $status = Password::broker()->sendResetLink(['email' => $user->email]);
        Audit::log('admin.password_reset_sent', $user, ['email' => $user->email, 'status' => $status]);

        $this->toast($status === Password::RESET_LINK_SENT ? __('Password reset email sent.') : __($status), $status === Password::RESET_LINK_SENT ? 'success' : 'error');

        return back();
    }

    public function resetTwoFactor(Request $request, User $user): RedirectResponse
    {
        $this->guard($request, $user);

        $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();
        Audit::log('admin.two_factor_reset', $user, ['email' => $user->email]);
        $this->toast(__('Two-factor authentication removed. The user can set it up again.'));

        return back();
    }

    public function suspend(Request $request, User $user): RedirectResponse
    {
        $this->guard($request, $user);

        $user->forceFill(['suspended_at' => now()])->save();
        Audit::log('user.suspended', $user, ['email' => $user->email]);
        $this->toast(__(':name is suspended and will be signed out.', ['name' => $user->name]));

        return back();
    }

    public function unsuspend(Request $request, User $user): RedirectResponse
    {
        $this->guard($request, $user);

        $user->forceFill(['suspended_at' => null])->save();
        Audit::log('user.unsuspended', $user, ['email' => $user->email]);
        $this->toast(__(':name can sign in again.', ['name' => $user->name]));

        return back();
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $this->guard($request, $user);

        abort_if($user->ownedReseller()->exists(), 422, __('This user owns a reseller account. Move or close the reseller first.'));

        $user->delete(); // soft delete: data kept, sign-in impossible
        Audit::log('admin.user_deleted', $user, ['email' => $user->email]);
        $this->toast(__('User deleted.'));

        return redirect()->route('admin.users.index');
    }

    /** Add wallet credit to one of the user's owned workspaces. */
    /** Sign one browser out (and rotate remember-me so it cannot sign back in). */
    public function revokeSession(Request $request, User $user, UserSession $session): RedirectResponse
    {
        abort_unless($session->user_id === $user->id, 404);
        abort_if($user->is_super_admin && ! $request->user()->is_super_admin, 403);
        Admin360::revokeSession($session);
        Audit::log('admin.session_revoked', $user, ['device' => $session->device, 'ip' => $session->ip]);
        $this->toast(__('Signed out of :device.', ['device' => $session->device]));

        return back();
    }

    public function revokeAllSessions(Request $request, User $user): RedirectResponse
    {
        abort_if($user->is_super_admin && ! $request->user()->is_super_admin, 403);
        $n = 0;
        foreach (UserSession::where('user_id', $user->id)->whereNull('revoked_at')->get() as $s) {
            Admin360::revokeSession($s);
            $n++;
        }
        Audit::log('admin.sessions_revoked', $user, ['count' => $n]);
        $this->toast(trans_choice('Signed out of :count device.|Signed out of :count devices.', $n, ['count' => $n]));

        return back();
    }

    public function storeNote(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:5000'], 'pinned' => ['boolean']]);
        Admin360::addNote($user, $request->user(), $data['body'], (bool) ($data['pinned'] ?? false));
        Audit::log('admin.note_added', $user);

        return back();
    }

    public function destroyNote(User $user, AdminNote $note): RedirectResponse
    {
        abort_unless($note->notable_type === $user->getMorphClass() && (int) $note->notable_id === $user->id, 404);
        $note->delete();
        Audit::log('admin.note_deleted', $user, ['excerpt' => Str::limit($note->body, 60)]);

        return back();
    }

    public function tags(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate(['tags' => ['array', 'max:12'], 'tags.*' => ['string', 'max:30']]);
        $tags = collect($data['tags'] ?? [])->map(fn ($t) => trim($t))->filter()->unique()->values()->all();
        $user->forceFill(['admin_tags' => $tags ?: null])->save();
        Audit::log('admin.user_tagged', $user, ['tags' => $tags]);

        return back();
    }

    public function walletCredit(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'workspace_id' => ['required', 'integer'],
            'amount' => ['required', 'numeric', 'min:1', 'max:1000000'],
            'note' => ['required', 'string', 'max:200'],
        ]);
        $workspace = $user->ownedWorkspaces()->findOrFail($data['workspace_id']);

        $tx = Wallet::for($workspace)->post('credit', (float) $data['amount'], $data['note'], $request->user(), 'admin');
        Audit::log('admin.wallet_credit', $workspace, ['amount' => $tx->amount, 'balance_after' => $tx->balance_after, 'note' => $data['note']], workspaceId: $workspace->id);
        $this->toast(__('₹:amount added. New balance ₹:balance.', ['amount' => $tx->amount, 'balance' => $tx->balance_after]));

        return back();
    }

    public function bulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'max:200'],
            'ids.*' => ['integer'],
            'action' => ['required', 'in:suspend,unsuspend,verify'],
        ]);

        $count = 0;
        $query = User::whereIn('id', $data['ids']);

        if ($data['action'] !== 'verify') {
            // Super admins and yourself are never touched by bulk suspend.
            $query->where('is_super_admin', false)->whereKeyNot($request->user()->id);
            // Same rule as single actions (canAct): sub-admins leave other admins alone.
            if (! $request->user()->is_super_admin) {
                $query->whereNull('admin_role_id');
            }
        }

        $query->each(function (User $user) use ($data, &$count) {
            if ($data['action'] === 'verify') {
                if (! $user->hasVerifiedEmail()) {
                    $user->markEmailAsVerified();
                    Audit::log('admin.email_verified', $user, ['email' => $user->email, 'bulk' => true]);
                    $count++;
                }

                return;
            }

            $suspend = $data['action'] === 'suspend';

            if ($user->isSuspended() !== $suspend) {
                $user->forceFill(['suspended_at' => $suspend ? now() : null])->save();
                Audit::log($suspend ? 'user.suspended' : 'user.unsuspended', $user, ['email' => $user->email, 'bulk' => true]);
                $count++;
            }
        });

        $this->toast(trans_choice(':count user updated.|:count users updated.', $count, ['count' => $count]));

        return back();
    }

    private function guard(Request $request, User $user): void
    {
        abort_unless($this->canAct($user, $request->user()), 403);
    }
}
