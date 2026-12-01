<?php

namespace App\Http\Middleware;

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
    public function __construct(private CurrentWorkspace $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $workspace = $this->current->get();

        if (! $workspace) {
            $user = $request->user();

            // Staff accounts usually have no workspace of their own: send them to their panel.
            return match (true) {
                (bool) $user->is_super_admin => redirect()->route('admin.overview'),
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

        return $next($request);
    }
}
