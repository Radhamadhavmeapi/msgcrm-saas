<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Reseller;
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
                ->through(fn (Reseller $r) => $this->present($r)),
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
                ...collect($data)->only(['max_workspaces', 'max_numbers', 'monthly_message_pool', 'credits'])->all(),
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

    public function suspend(Reseller $reseller): RedirectResponse
    {
        $reseller->update(['status' => Reseller::STATUS_SUSPENDED]);
        Audit::log('reseller.suspended', $reseller, resellerId: $reseller->id);
        $this->toast(__('Reseller suspended.'));

        return back();
    }

    public function activate(Reseller $reseller): RedirectResponse
    {
        $reseller->update(['status' => Reseller::STATUS_ACTIVE]);
        Audit::log('reseller.activated', $reseller, resellerId: $reseller->id);
        $this->toast(__('Reseller reactivated.'));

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
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Reseller $r): array
    {
        return [
            ...$r->only(['id', 'name', 'slug', 'status', 'max_workspaces', 'max_numbers', 'monthly_message_pool', 'credits']),
            'owner' => $r->owner?->only(['name', 'email']),
            'customers' => $r->workspaces_count ?? $r->workspaces()->count(),
            'created_at' => $r->created_at->toIso8601String(),
        ];
    }
}
