<?php

namespace App\Http\Middleware;

use App\Models\ExportLog;
use App\Support\Permissions\WorkspacePermissions;
use App\Support\Team\MemberAccess;
use App\Support\Team\PhoneMask;
use App\Support\Tenancy\CurrentWorkspace;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Customer-app routes need an active workspace.
 */
class EnsureWorkspace
{
    /** Routes that download customer data (contacts, chats, reports): export lock + export log. */
    public const EXPORT_ROUTES = ['contacts.export', 'numbers.export', 'pipeline.export', 'campaigns.export', 'groups.export', 'groups.export-all', 'reports.pdf', 'reports.csv', 'inbox.transcript'];

    public function __construct(private CurrentWorkspace $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $workspace = $this->current->get();

        if (! $workspace) {
            $user = $request->user();

            // Staff accounts usually have no workspace of their own: send them to their panel.
            return match (true) {
                $user->isPlatformAdmin() => redirect()->route('admin.overview'),
                $user->ownedReseller()->exists() => redirect()->route('reseller.overview'),
                default => redirect()->route('workspaces.create'),
            };
        }

        if ($workspace->isSuspended()) {
            return Inertia::render('workspace-suspended', [
                'workspaceName' => $workspace->name,
                'canSwitch' => $request->user()->workspaces()->count() > 1,
            ])->toResponse($request)->setStatusCode(403);
        }

        // Per-module role permissions (GET = view, changes = manage).
        if ($need = WorkspacePermissions::forRoute($request->route()?->getName(), $request->method())) {
            abort_unless(WorkspacePermissions::can($request->user(), $workspace, ...$need), 403, $need[1] === WorkspacePermissions::VIEW
                ? __('Your role cannot open this section.')
                : __('Your role can view this section but not change it.'));
        }

        // Export lock: owner/admin (manager when allowed). Every export is logged: who, what, when.
        if (in_array($request->route()?->getName(), self::EXPORT_ROUTES, true)) {
            abort_unless(MemberAccess::canExport($request->user(), $workspace), 403, __('Only the workspace owner or an admin can export.'));
            ExportLog::create([
                'workspace_id' => $workspace->id, 'user_id' => $request->user()->id, 'kind' => $request->route()->getName(),
                'details' => array_filter(['params' => $request->route()->parameters() ?: null, 'query' => collect($request->query())->except(['_token'])->map(fn ($v) => is_scalar($v) ? mb_substr((string) $v, 0, 100) : $v)->all() ?: null]),
                'ip' => $request->ip(),
            ]);
        }

        // Number access + masking for agents / viewers (Settings → Team).
        $access = app(MemberAccess::class);
        $access->set($workspace, $request->user());

        $response = $next($request);

        return $access->masks() ? PhoneMask::response($response, $workspace->id) : $response;
    }
}
