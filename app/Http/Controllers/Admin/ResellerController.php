<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminNote;
use App\Models\AuditLog;
use App\Models\Message;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Reseller;
use App\Models\ResellerLedgerEntry;
use App\Models\WaNumber;
use App\Models\Workspace;
use App\Support\Admin\Admin360;
use App\Support\Admin\PlatformStats;
use App\Support\Branding\Brand;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ResellerController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search'));
        $status = $request->query('status');

        return Inertia::render('admin/resellers/index', [
            'resellers' => Reseller::query()
                ->with('owner:id,name,email')
                ->withCount('workspaces')
                ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('slug', 'like', "%{$search}%")))
                ->when(in_array($status, [Reseller::STATUS_ACTIVE, Reseller::STATUS_SUSPENDED], true), fn ($q) => $q->where('status', $status))
                ->latest()
                ->paginate(20)->withQueryString()
                ->through(fn (Reseller $r) => [...$this->present($r), 'stats' => self::stats($r),
                    'revenue_month' => round((float) Payment::withoutGlobalScopes()->whereIn('workspace_id', Workspace::where('reseller_id', $r->id)->select('id'))->where('status', 'approved')->where('method', '!=', 'wallet')->whereRaw(PlatformStats::paidAt().' >= ?', [now()->startOfMonth()])->sum('total'), 2),
                    'balance' => (float) (ResellerLedgerEntry::where('reseller_id', $r->id)->latest('id')->value('balance_after') ?? 0)]),
            'filters' => ['search' => $search, 'status' => $status],
            'counts' => [
                'all' => Reseller::count(),
                'active' => Reseller::where('status', Reseller::STATUS_ACTIVE)->count(),
                'suspended' => Reseller::where('status', Reseller::STATUS_SUSPENDED)->count(),
            ],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('admin/resellers/form', ['reseller' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:63', 'regex:/^[a-z0-9]([a-z0-9-]*[a-z0-9])?$/', Rule::unique(Reseller::class), Rule::notIn(config('msgsaas.reserved_subdomains'))],
            'owner_name' => ['required', 'string', 'max:255'],
            'owner_email' => ['required', 'email', 'max:255'],
            ...$this->limitRules(),
        ]);

        $email = Str::lower($data['owner_email']);
        $existing = User::where('email', $email)->first();

        if ($existing && ($existing->ownedReseller()->exists() || $existing->is_super_admin)) {
            return back()->withErrors(['owner_email' => __('This user cannot own a reseller account.')]);
        }

        $reseller = DB::transaction(function () use ($data, $email, $existing) {
            $owner = $existing;

            if (! $owner) {
                // New owner sets their password from the emailed link.
                $owner = User::create(['name' => $data['owner_name'], 'email' => $email, 'password' => Str::password(32)]);
                $owner->forceFill(['email_verified_at' => now()])->save();
            }

            $reseller = Reseller::create([
                'owner_user_id' => $owner->id,
                'name' => $data['name'],
                'slug' => $data['slug'],
                ...collect($data)->only(['max_workspaces', 'max_numbers', 'monthly_message_pool', 'credits', 'commission_rate'])->filter(fn ($v) => $v !== null)->all(),
            ]);
            $reseller->branding()->create(['app_name' => $data['name']]);
            $owner->forceFill(['reseller_id' => $reseller->id])->save();

            return $reseller;
        });

        if (! $existing) {
            Password::broker()->sendResetLink(['email' => $email]);
        }

        Audit::log('reseller.created', $reseller, ['name' => $reseller->name, 'owner' => $email], resellerId: $reseller->id);
        $this->toast(__('Reseller created.'));

        return redirect()->route('admin.resellers.index');
    }

    public function edit(Reseller $reseller): Response
    {
        return Inertia::render('admin/resellers/form', ['reseller' => $this->present($reseller->load('owner'))]);
    }

    public function update(Request $request, Reseller $reseller): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            ...$this->limitRules(),
        ]);

        $before = $reseller->only(array_keys($data));
        $reseller->update($data);

        Audit::log('reseller.updated', $reseller, ['before' => $before, 'after' => $reseller->only(array_keys($data))], resellerId: $reseller->id);
        $this->toast(__('Reseller saved.'));

        return redirect()->route('admin.resellers.index');
    }

    /**
     * Suspend: the reseller loses their panel. Customers either keep working (domain stays up), or
     * their domain shows "unavailable" and their workspaces' sending is paused until reactivation.
     */
    public function suspend(Request $request, Reseller $reseller): RedirectResponse
    {
        $data = $request->validate(['customers_keep_working' => ['required', 'boolean'], 'reason' => ['required', 'string', 'min:3', 'max:200']]);
        $keep = (bool) $data['customers_keep_working'];
        $paused = 0;
        DB::transaction(function () use ($reseller, $keep, $data, &$paused) {
            $reseller->update(['status' => Reseller::STATUS_SUSPENDED, 'customers_keep_working' => $keep]);
            if (! $keep) {
                $paused = Workspace::where('reseller_id', $reseller->id)->whereNull('sending_suspended_at')
                    ->update(['sending_suspended_at' => now(), 'sending_suspended_reason' => self::RESELLER_PAUSE.': '.mb_substr($data['reason'], 0, 150)]);
            }
        });
        Audit::log('reseller.suspended', $reseller, ['customers_keep_working' => $keep, 'reason' => $data['reason'], 'customers_paused' => $paused], resellerId: $reseller->id);
        $this->toast($keep ? __('Reseller suspended. Their customers keep working.') : __('Reseller suspended. :n customer workspaces paused.', ['n' => $paused]));

        return back();
    }

    public const RESELLER_PAUSE = 'Reseller suspended';

    public function activate(Reseller $reseller): RedirectResponse
    {
        $resumed = 0;
        DB::transaction(function () use ($reseller, &$resumed) {
            $reseller->update(['status' => Reseller::STATUS_ACTIVE]);
            // Only the pauses this suspension created; other admin pauses stay.
            $resumed = Workspace::where('reseller_id', $reseller->id)->where('sending_suspended_reason', 'like', self::RESELLER_PAUSE.'%')
                ->update(['sending_suspended_at' => null, 'sending_suspended_reason' => null]);
        });
        Audit::log('reseller.activated', $reseller, ['customers_resumed' => $resumed], resellerId: $reseller->id);
        $this->toast(__('Reseller reactivated.'));

        return back();
    }

    /** Reseller 360°: customers, plans, payments, domains, branding, limits, commission ledger, notes. */
    public function show(Reseller $reseller): Response
    {
        $reseller->load(['owner:id,name,email', 'branding', 'domains']);
        $ws = Workspace::where('reseller_id', $reseller->id);
        $ids = (clone $ws)->pluck('id');
        $paid = Payment::withoutGlobalScopes()->whereIn('workspace_id', $ids)->where('status', 'approved')->where('method', '!=', 'wallet');

        return Inertia::render('admin/resellers/show', [
            'reseller' => [...$this->present($reseller), 'commission_rate' => (float) $reseller->commission_rate, 'customers_keep_working' => $reseller->customers_keep_working],
            'stats' => self::stats($reseller),
            'customers' => (clone $ws)->with('owner:id,name,email', 'plan:id,name')->withCount(['numbers' => fn ($q) => $q->withoutGlobalScopes()->whereNull('deleted_at')])->latest('id')->limit(100)->get()
                ->map(fn (Workspace $w) => ['id' => $w->id, 'name' => $w->name, 'owner' => $w->owner?->email, 'plan' => $w->plan?->name, 'expires_at' => $w->plan_expires_at?->toIso8601String(),
                    'billing' => $w->billingState(), 'sending' => $w->sendingBlock(), 'status' => $w->status, 'numbers' => $w->numbers_count]),
            'plans' => Plan::where('reseller_id', $reseller->id)->orderBy('sort')->get(['id', 'name', 'price', 'interval', 'is_active'])->map(fn (Plan $p) => [...$p->only(['id', 'name', 'interval', 'is_active']), 'price' => (float) $p->price,
                'customers' => Workspace::where('plan_id', $p->id)->count()]),
            'payments' => Admin360::payments($ids, 40),
            'revenue' => ['month' => round((float) (clone $paid)->whereRaw(PlatformStats::paidAt().' >= ?', [now()->startOfMonth()])->sum('total'), 2), 'total' => round((float) (clone $paid)->sum('total'), 2),
                'collected_by_reseller' => round((float) (clone $paid)->where('collected_by_reseller', true)->sum('total'), 2)],
            'domains' => $reseller->domains->map(fn ($d) => [...$d->only(['id', 'domain', 'ssl_status', 'last_error']), 'verified' => $d->verified_at !== null, 'verified_at' => $d->verified_at?->toIso8601String(), 'last_checked_at' => $d->last_checked_at?->toIso8601String()]),
            'branding' => Brand::forReseller($reseller)->toArray(),
            'ledger' => ResellerLedgerEntry::with('author:id,name')->where('reseller_id', $reseller->id)->latest('id')->limit(50)->get()
                ->map(fn (ResellerLedgerEntry $e) => [...$e->only(['id', 'type', 'description', 'payment_id']), 'amount' => (float) $e->amount, 'balance_after' => (float) $e->balance_after, 'by' => $e->author?->name, 'created_at' => $e->created_at?->toIso8601String()]),
            'balance' => (float) (ResellerLedgerEntry::where('reseller_id', $reseller->id)->latest('id')->value('balance_after') ?? 0),
            'notes' => Admin360::notes($reseller),
            'activity' => AuditLog::with('actor:id,name,email')->where('reseller_id', $reseller->id)->latest('id')->limit(25)->get()->map(fn (AuditLog $l) => AuditLogController::present($l)),
        ]);
    }

    /** Usage vs limits: customers, numbers, messages this month (pool). */
    public static function stats(Reseller $r): array
    {
        $ids = Workspace::where('reseller_id', $r->id)->pluck('id');
        $numbers = WaNumber::withoutGlobalScopes()->whereIn('workspace_id', $ids)->whereNull('deleted_at')->count();
        $messages = Message::withoutGlobalScopes()->whereIn('workspace_id', $ids)->where('direction', 'out')->where('created_at', '>=', now()->startOfMonth())->count();

        return [
            ['key' => 'customers', 'used' => $ids->count(), 'limit' => $r->max_workspaces],
            ['key' => 'numbers', 'used' => $numbers, 'limit' => $r->max_numbers],
            ['key' => 'messages', 'used' => $messages, 'limit' => $r->monthly_message_pool],
        ];
    }

    /** Commission / credit ledger: credit, debit or payout (super admins only). */
    public function ledger(Request $request, Reseller $reseller): RedirectResponse
    {
        $data = $request->validate(['type' => ['required', Rule::in(['credit', 'debit', 'payout'])], 'amount' => ['required', 'numeric', 'min:0.01', 'max:10000000'], 'description' => ['required', 'string', 'min:3', 'max:200']]);
        $signed = $data['type'] === 'credit' ? (float) $data['amount'] : -(float) $data['amount'];
        $e = ResellerLedgerEntry::record($reseller, $data['type'], $signed, $data['description'], null, $request->user()->id);
        Audit::log('reseller.ledger_'.$data['type'], $reseller, ['amount' => $signed, 'balance_after' => (float) $e->balance_after, 'description' => $data['description']], resellerId: $reseller->id);
        $this->toast(__('Ledger updated. Balance ₹:b.', ['b' => number_format((float) $e->balance_after, 2)]));

        return back();
    }

    public function storeNote(Request $request, Reseller $reseller): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:5000'], 'pinned' => ['boolean']]);
        Admin360::addNote($reseller, $request->user(), $data['body'], (bool) ($data['pinned'] ?? false));
        Audit::log('admin.note_added', $reseller, resellerId: $reseller->id);

        return back();
    }

    public function destroyNote(Reseller $reseller, AdminNote $note): RedirectResponse
    {
        abort_unless($note->notable_type === $reseller->getMorphClass() && (int) $note->notable_id === $reseller->id, 404);
        $note->delete();
        Audit::log('admin.note_deleted', $reseller, resellerId: $reseller->id);

        return back();
    }

    /**
     * @return array<string, list<string>>
     */
    private function limitRules(): array
    {
        return [
            'max_workspaces' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'max_numbers' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'monthly_message_pool' => ['nullable', 'integer', 'min:0'],
            'credits' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'commission_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Reseller $r): array
    {
        return [
            ...$r->only(['id', 'name', 'slug', 'status', 'max_workspaces', 'max_numbers', 'monthly_message_pool', 'credits', 'customers_keep_working']),
            'commission_rate' => (float) $r->commission_rate,
            'owner' => $r->owner?->only(['name', 'email']),
            'customers' => $r->workspaces_count ?? $r->workspaces()->count(),
            'created_at' => $r->created_at->toIso8601String(),
        ];
    }
}
