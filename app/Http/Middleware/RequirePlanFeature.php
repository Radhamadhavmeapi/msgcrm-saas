<?php

namespace App\Http\Middleware;

use App\Support\Tenancy\CurrentWorkspace;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Plan feature gate (e.g. "plan-feature:crm_pipeline"). Workspaces without a plan keep everything
 * (same rule as the other features). Pages show an upgrade screen; other requests get 403 JSON.
 */
class RequirePlanFeature
{
    public function __construct(private readonly CurrentWorkspace $current) {}

    public function handle(Request $request, Closure $next, string $feature): Response
    {
        $ws = $this->current->get();
        $plan = $ws?->plan;
        if (! $ws || $ws->hasFeature($feature)) {
            return $next($request);
        }
        if ($request->isMethod('GET') && ! $request->expectsJson()) {
            return Inertia::render('plan-locked', ['feature' => $feature, 'plan' => $plan->name])->toResponse($request)->setStatusCode(403);
        }

        abort(403, __('Your plan does not include this feature.'));
    }
}
