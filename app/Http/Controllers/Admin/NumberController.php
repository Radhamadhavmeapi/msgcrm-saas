<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\WaNumber;
use App\Services\EngineException;
use App\Services\WhatsAppEngine;
use App\Support\Audit;
use App\Support\Notify;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Platform-wide number health (all workspaces). */
class NumberController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search'));
        $status = $request->query('status');
        $base = fn () => WaNumber::withoutGlobalScopes()->whereNull('deleted_at');

        return Inertia::render('admin/numbers', [
            'numbers' => $base()
                ->with('workspace:id,name')
                ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('phone', 'like', '%'.preg_replace('/\D/', '', $search).'%')->orWhere('name', 'like', "%{$search}%")
                    ->orWhereHas('workspace', fn ($w) => $w->where('name', 'like', "%{$search}%"))))
                ->when(in_array($status, WaNumber::STATUSES, true), fn ($q) => $q->where('status', $status))
                // At risk: low health score, or connected numbers that have not been seen for 15 minutes.
                ->when($status === 'waiting', fn ($q) => $q->whereIn('status', self::WAITING))
                ->when($status === 'at_risk', fn ($q) => $q->where(fn ($w) => $w->where('health_score', '<', self::AT_RISK)->orWhere(fn ($x) => $x->where('status', 'connected')->where('last_seen_at', '<', now()->subMinutes(15)))))
                ->when($request->filled('reason'), fn ($q) => $q->where('last_error', $request->query('reason')))
                ->orderByRaw("CASE status WHEN 'disconnected' THEN 0 WHEN 'logged_out' THEN 0 WHEN 'connecting' THEN 1 ELSE 2 END")->orderBy('health_score')->latest('updated_at')
                ->paginate(30)->withQueryString()
                ->through(fn (WaNumber $n) => [...$n->toCard(), 'workspace' => $n->workspace?->only(['id', 'name'])]),
            'filters' => ['search' => $search, 'status' => $status, 'reason' => $request->query('reason')],
            'reasons' => $base()->whereIn('status', ['disconnected', 'logged_out'])->whereNotNull('last_error')->selectRaw('last_error, count(*) as c')->groupBy('last_error')->orderByDesc('c')->limit(12)->pluck('c', 'last_error'),
            'counts' => [
                'all' => $base()->count(),
                'waiting' => $base()->whereIn('status', self::WAITING)->count(),
                'at_risk' => $base()->where(fn ($w) => $w->where('health_score', '<', self::AT_RISK)->orWhere(fn ($x) => $x->where('status', 'connected')->where('last_seen_at', '<', now()->subMinutes(15))))->count(),
                ...$base()->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status')->map(fn ($c) => (int) $c)->all(),
            ],
        ]);
    }

    public const AT_RISK = 60;

    /** "Waiting for QR": added or unlinked, nobody has scanned yet. */
    public const WAITING = ['pending', 'qr', 'pairing', 'waiting_qr'];

    /** Tell the owners / admins of the selected numbers' workspaces (in-app + email), e.g. "please reconnect". */
    public function notify(Request $request): RedirectResponse
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:500'], 'ids.*' => ['integer'], 'title' => ['required', 'string', 'max:120'], 'message' => ['required', 'string', 'max:1000']]);
        $numbers = WaNumber::withoutGlobalScopes()->whereNull('deleted_at')->with('workspace')->whereIn('id', $data['ids'])->get();
        $sent = 0;
        foreach ($numbers->groupBy('workspace_id') as $rows) {
            $ws = $rows->first()->workspace;
            if (! $ws) {
                continue;
            }
            $list = $rows->map(fn ($n) => $n->name ?: '+'.$n->phone)->join(', ');
            Notify::managers($ws, 'number_disconnected', fn () => [$data['title'], $data['message']."\n\n".__('Numbers: :list', ['list' => $list])], '/numbers');
            $sent++;
        }
        Audit::log('admin.numbers_owners_notified', null, ['numbers' => $numbers->count(), 'workspaces' => $sent, 'title' => $data['title']]);
        $this->toast(trans_choice('Owners of :count workspace notified.|Owners of :count workspaces notified.', $sent, ['count' => $sent]));

        return back();
    }

    /** Close a number's connection from the admin side (session kept; owner can reconnect). */
    public function disconnect(WhatsAppEngine $engine, int $number): RedirectResponse
    {
        $row = WaNumber::withoutGlobalScopes()->whereNull('deleted_at')->findOrFail($number);

        try {
            $engine->disconnect($row);
        } catch (EngineException $e) {
            if ($e->getCode() !== 404) {
                $this->toast(__('The WhatsApp engine could not do that (:error).', ['error' => $e->getMessage()]), 'error');

                return back();
            }
        }

        $row->forceFill(['status' => 'disconnected', 'last_error' => 'admin_disconnect'])->save();
        Audit::log('admin.number_disconnected', $row, ['phone' => $row->phone], workspaceId: $row->workspace_id);
        $this->toast(__('Number disconnected. The owner can reconnect it.'));

        return back();
    }
}
