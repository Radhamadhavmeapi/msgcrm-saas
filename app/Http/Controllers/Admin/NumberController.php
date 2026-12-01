<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\WaNumber;
use App\Services\EngineException;
use App\Services\WhatsAppEngine;
use App\Support\Audit;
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
                ->orderByRaw("status = 'connected' desc")->latest('updated_at')
                ->paginate(30)->withQueryString()
                ->through(fn (WaNumber $n) => [...$n->toCard(), 'workspace' => $n->workspace?->only(['id', 'name'])]),
            'filters' => ['search' => $search, 'status' => $status],
            'counts' => [
                'all' => $base()->count(),
                ...$base()->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status')->map(fn ($c) => (int) $c)->all(),
            ],
        ]);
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
