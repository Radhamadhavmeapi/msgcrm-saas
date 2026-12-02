<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AuditLogController extends Controller
{
    /** CSV / XLSX of the filtered log (large logs export in the background). */
    public function export(Request $request): \Symfony\Component\HttpFoundation\Response
    {
        return \App\Http\Controllers\ExportController::respond($request, 'audit_logs', [
            'action' => trim((string) $request->query('action')), 'search' => trim((string) $request->query('search')),
            'from' => $request->query('from'), 'to' => $request->query('to'),
        ]);
    }

    public function index(Request $request): Response
    {
        $action = trim((string) $request->query('action'));
        $search = trim((string) $request->query('search'));

        return Inertia::render('admin/audit-logs', [
            'logs' => AuditLog::query()
                ->with(['actor:id,name,email', 'impersonator:id,name,email'])
                ->when($action !== '', fn ($q) => $q->where('action', 'like', "{$action}%"))
                ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                    ->whereHas('actor', fn ($a) => $a->where('email', 'like', "%{$search}%"))
                    ->orWhere('ip', $search)))
                ->latest('id')
                ->paginate(50)->withQueryString()
                ->through(fn (AuditLog $l) => self::present($l)),
            'filters' => ['action' => $action, 'search' => $search],
            'actions' => AuditLog::query()->distinct()->orderBy('action')->pluck('action'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function present(AuditLog $l): array
    {
        return [
            'id' => $l->id,
            'action' => $l->action,
            'actor' => $l->actor?->only(['name', 'email']),
            'impersonator' => $l->impersonator?->only(['name', 'email']),
            'subject' => $l->subject_type ? "{$l->subject_type} #{$l->subject_id}" : null,
            'workspace_id' => $l->workspace_id,
            'metadata' => $l->metadata,
            'ip' => $l->ip,
            'created_at' => $l->created_at?->toIso8601String(),
        ];
    }
}
