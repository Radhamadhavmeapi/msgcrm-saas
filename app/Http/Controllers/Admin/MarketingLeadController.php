<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\ExportController;
use App\Jobs\SendMetaEvent;
use App\Models\MarketingLead;
use App\Models\MetaCapiEvent;
use App\Models\Workspace;
use App\Support\Audit;
use App\Support\Marketing\LeadFilters;
use App\Support\Marketing\MetaCapi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Admin → Marketing leads: leads from the marketing site, per-ad results and the Meta Conversions API log. */
class MarketingLeadController extends Controller
{
    public function index(Request $request): Response
    {
        $f = LeadFilters::from($request->query());
        $base = fn () => LeadFilters::query($f);
        $total = $base()->count();
        $qualified = $base()->where('status', 'qualified')->count();

        $leads = $base()->latest('id')->paginate(25)->withQueryString()->through(fn (MarketingLead $l) => [
            ...$l->only(['id', 'form', 'status', 'reasons', 'name', 'business_name', 'email', 'business_type', 'city', 'ad_name', 'contact_id', 'deal_id', 'workspace_id']),
            'phone' => '+'.$l->phone,
            'created_at' => $l->created_at?->toIso8601String(),
            'signed_up' => $l->signed_up_at !== null,
            'paid' => $l->paid_at !== null,
        ]);

        // Per ad: leads, qualified %, sign-ups, paying customers and revenue (same filters except "ad").
        $ads = LeadFilters::query([...$f, 'ad' => ''])
            ->select('ad_name', DB::raw('COUNT(*) as leads'), DB::raw("SUM(status = 'qualified') as qualified"), DB::raw('SUM(signed_up_at IS NOT NULL) as signups'),
                DB::raw('SUM(paid_at IS NOT NULL) as paid'), DB::raw('COALESCE(SUM(paid_amount), 0) as revenue'))
            ->groupBy('ad_name')->orderByDesc('leads')->limit(200)->get()
            ->map(fn ($r) => ['ad' => $r->ad_name, 'leads' => (int) $r->leads, 'qualified' => (int) $r->qualified, 'qualified_pct' => $r->leads ? round($r->qualified / $r->leads * 100) : 0,
                'signups' => (int) $r->signups, 'paid' => (int) $r->paid, 'revenue' => (float) $r->revenue]);

        $detail = null;
        if ($id = (int) $request->query('lead')) {
            $l = MarketingLead::with(['capiEvents' => fn ($q) => $q->latest('id'), 'user:id,name,email'])->find($id);
            $detail = $l ? [
                ...collect($l->toArray())->except(['capi_events', 'user'])->all(),
                'phone' => '+'.$l->phone,
                'user' => $l->user?->only(['id', 'name', 'email']),
                'events' => $l->capiEvents->map(fn (MetaCapiEvent $e) => self::event($e)),
                'card' => \App\Support\Marketing\LeadDetails::of($l),
            ] : null;
        }

        return Inertia::render('admin/marketing-leads', [
            'filters' => $f,
            'tab' => in_array($request->query('tab'), ['leads', 'ads', 'events'], true) ? $request->query('tab') : 'leads',
            'kpis' => [
                'leads' => $total, 'qualified' => $qualified, 'not_fit' => $total - $qualified,
                'qualified_pct' => $total ? round($qualified / $total * 100) : 0,
                'signups' => $base()->whereNotNull('signed_up_at')->count(),
                'paid' => $base()->whereNotNull('paid_at')->count(),
                'revenue' => (float) $base()->sum('paid_amount'),
            ],
            'leads' => $leads,
            'ads' => $ads,
            'options' => [
                'ads' => MarketingLead::whereNotNull('ad_name')->distinct()->orderBy('ad_name')->limit(300)->pluck('ad_name'),
                'business_types' => MarketingLead::distinct()->orderBy('business_type')->limit(100)->pluck('business_type'),
            ],
            'events' => MetaCapiEvent::latest('id')->limit(100)->get()->map(fn (MetaCapiEvent $e) => self::event($e)),
            'capi' => ['configured' => MetaCapi::configured()],
            'detail' => $detail,
        ]);
    }

    /**
     * "Open contact" on a lead whose contact lives in another workspace: make that workspace current (only if the admin
     * is a member of it), so the contact drawer loads and its edits work. Audited.
     */
    public function useWorkspace(Request $request, int $lead): RedirectResponse
    {
        $lead = MarketingLead::findOrFail($lead);
        $ws = $lead->workspace_id ? Workspace::withoutGlobalScopes()->find($lead->workspace_id) : null;
        $user = $request->user();
        if (! $ws || ! $user->belongsToWorkspace($ws)) {
            $this->toast(__('You are not a member of the workspace that holds this contact (#:w).', ['w' => (string) ($lead->workspace_id ?? '—')]), 'error');

            return back();
        }
        if ($user->current_workspace_id !== $ws->id) {
            $user->switchWorkspace($ws);
            Audit::log('workspace.switched', $ws, ['from' => 'marketing_leads', 'lead' => $lead->id], workspaceId: $ws->id);
            $this->toast(__('Switched to :workspace to open this contact.', ['workspace' => $ws->name]));
        }

        return back();
    }

    public function export(Request $request): \Symfony\Component\HttpFoundation\Response
    {
        return ExportController::respond($request, 'marketing_leads', LeadFilters::from($request->query()));
    }

    /** Send a failed event again (e.g. after fixing the token). */
    public function retry(int $event): RedirectResponse
    {
        $e = MetaCapiEvent::findOrFail($event);
        abort_unless(in_array($e->status, ['failed', 'skipped'], true), 422);
        if (! MetaCapi::configured()) {
            $this->toast(__('Set up the Conversions API in Admin → Settings → Marketing leads first.'), 'error');

            return back();
        }
        $e->update(['status' => 'pending', 'error' => null]);
        SendMetaEvent::dispatch($e->id);
        Audit::log('marketing.capi_retry', null, ['event' => $e->id, 'name' => $e->event_name]);
        $this->toast(__('Queued again.'));

        return back();
    }

    /** @return array<string, mixed> */
    private static function event(MetaCapiEvent $e): array
    {
        return [
            ...$e->only(['id', 'marketing_lead_id', 'event_name', 'event_id', 'status', 'attempts', 'http_status', 'events_received', 'fbtrace_id', 'error', 'test_event_code']),
            'created_at' => $e->created_at?->toIso8601String(),
            'sent_at' => $e->sent_at?->toIso8601String(),
        ];
    }
}
