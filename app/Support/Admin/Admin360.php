<?php

namespace App\Support\Admin;

use App\Models\AdminNote;
use App\Models\Campaign;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use App\Models\UserSession;
use App\Models\WaNumber;
use App\Models\Workspace;
use App\Support\Usage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

/** Shared pieces of the admin 360° pages (user, workspace, reseller). */
class Admin360
{
    public const USER_TAGS = ['VIP', 'Risky', 'Partner', 'Enterprise', 'Churn risk', 'Do not contact', 'Beta tester'];

    /** @return list<array<string, mixed>> */
    public static function notes(Model $model): array
    {
        return AdminNote::with('author:id,name')->where('notable_type', $model->getMorphClass())->where('notable_id', $model->getKey())
            ->orderByDesc('pinned')->latest('id')->limit(50)->get()->map(fn (AdminNote $n) => $n->toCard())->all();
    }

    public static function addNote(Model $model, User $by, string $body, bool $pinned = false): AdminNote
    {
        return AdminNote::create(['notable_type' => $model->getMorphClass(), 'notable_id' => $model->getKey(), 'user_id' => $by->id, 'body' => $body, 'pinned' => $pinned]);
    }

    /** Usage vs limits of a workspace (this month), with API calls and AI tokens. @return list<array{key: string, used: int, limit: ?int}> */
    public static function usage(Workspace $ws): array
    {
        $u = Usage::for($ws);
        $api = (int) Cache::get('api-calls:'.$ws->id.':'.now()->format('Ym'), 0);
        $campaigns = Campaign::withoutGlobalScopes()->where('workspace_id', $ws->id)->where('created_at', '>=', now()->startOfMonth())->count();
        $agents = $ws->users()->count();

        return [
            ['key' => 'messages', 'used' => $u['messages'], 'limit' => $ws->limit('max_messages_month')],
            ['key' => 'numbers', 'used' => $u['numbers'], 'limit' => $ws->limit('max_numbers')],
            ['key' => 'contacts', 'used' => $u['contacts'], 'limit' => $ws->limit('max_contacts')],
            ['key' => 'members', 'used' => $agents, 'limit' => $ws->limit('max_agents')],
            ['key' => 'campaigns', 'used' => $campaigns, 'limit' => $ws->limit('max_campaigns_month')],
            ['key' => 'api_calls', 'used' => $api, 'limit' => $ws->limit('max_api_calls_month')],
        ];
    }

    /** @param Collection<int, int> $workspaceIds */
    public static function payments(Collection $workspaceIds, int $limit = 30): array
    {
        return Payment::withoutGlobalScopes()->with('plan:id,name')->whereIn('workspace_id', $workspaceIds)->latest('id')->limit($limit)->get()
            ->map(fn (Payment $p) => [...$p->only(['id', 'workspace_id', 'purpose', 'method', 'status', 'reference', 'reject_reason']), 'total' => (float) $p->total, 'label' => $p->describe(), 'created_at' => $p->created_at?->toIso8601String()])->all();
    }

    /** @param Collection<int, int> $workspaceIds */
    public static function invoices(Collection $workspaceIds, int $limit = 30): array
    {
        return Invoice::withoutGlobalScopes()->whereIn('workspace_id', $workspaceIds)->latest('id')->limit($limit)->get(['id', 'workspace_id', 'number', 'total', 'issued_at'])
            ->map(fn (Invoice $i) => ['id' => $i->id, 'workspace_id' => $i->workspace_id, 'number' => $i->number, 'total' => (float) $i->total, 'issued_at' => $i->issued_at?->toIso8601String()])->all();
    }

    /** @param Collection<int, int> $workspaceIds */
    public static function numbers(Collection $workspaceIds): array
    {
        return WaNumber::withoutGlobalScopes()->whereIn('workspace_id', $workspaceIds)->whereNull('deleted_at')->orderBy('id')->get()
            ->map(fn (WaNumber $n) => [...$n->only(['id', 'workspace_id', 'name', 'phone', 'status', 'health_score', 'last_error', 'daily_cap', 'hourly_cap']), 'last_seen_at' => $n->last_seen_at?->toIso8601String()])->all();
    }

    /**
     * Signs a session out: drops it from Redis, marks it revoked (checked on the next request) and
     * rotates the remember-me token so the browser cannot sign itself back in.
     */
    public static function revokeSession(UserSession $s): void
    {
        $s->forceFill(['revoked_at' => now()])->save();
        Cache::put("session-revoked:{$s->session_id}", 1, now()->addDays(30));
        try {
            app('session')->driver()->getHandler()->destroy($s->session_id);
        } catch (Throwable) {
            // the revoked flag still signs it out on the next request
        }
        $s->user?->forceFill(['remember_token' => Str::random(60)])->saveQuietly();
    }
}
