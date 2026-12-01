<?php

namespace App\Http\Middleware;

use App\Support\Tenancy\CurrentWorkspace;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sets the signed-in user's current workspace for this request. Membership is re-checked on every
 * request, so a removed member can never keep acting in a workspace via a stale current_workspace_id.
 */
class ResolveWorkspace
{
    public function __construct(private CurrentWorkspace $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user) {
            $workspace = $user->current_workspace_id
                ? $user->workspaces()->whereKey($user->current_workspace_id)->first()
                : null;

            if (! $workspace) {
                $workspace = $user->workspaces()->orderBy('workspace_user.id')->first();
                $user->forceFill(['current_workspace_id' => $workspace?->id])->save();
            }

            $this->current->set($workspace);
        }

        return $next($request);
    }
}
