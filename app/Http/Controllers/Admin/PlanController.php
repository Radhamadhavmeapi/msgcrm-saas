<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Support\Audit;
use App\Support\Settings\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Platform plans (limits). Prices are stored now; checkout and renewals arrive in M7. */
class PlanController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/plans', [
            'plans' => Plan::whereNull('reseller_id')->withCount('workspaces')->orderBy('sort')->orderBy('id')->get()->map(fn (Plan $p) => [
                ...$p->only(['id', 'name', 'price', 'price_yearly', 'currency', 'interval', 'max_numbers', 'max_messages_month', 'max_contacts', 'max_storage_mb', 'max_agents', 'max_campaigns_month', 'max_flows', 'max_api_calls_month', 'max_ai_tokens_month', 'is_public', 'is_active', 'sort']),
                'features' => $p->features ?? [],
                'workspaces' => $p->workspaces_count,
                'is_default' => (int) Settings::get('registration.default_plan_id') === $p->id,
            ]),
            'featureList' => Plan::FEATURES,
            'fallback' => ['max_numbers' => Settings::get('whatsapp.default_max_numbers'), 'max_messages_month' => Settings::get('whatsapp.default_max_messages')],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $plan = Plan::create($this->validated($request));
        Audit::log('admin.plan_created', $plan, ['name' => $plan->name]);
        $this->toast(__('Plan created.'));

        return back();
    }

    public function update(Request $request, Plan $plan): RedirectResponse
    {
        abort_unless($plan->reseller_id === null, 404);
        $data = $this->validated($request);
        $before = $plan->only(array_keys($data));
        $plan->update($data);
        Audit::log('admin.plan_updated', $plan, ['before' => $before, 'after' => $plan->only(array_keys($data))]);
        $this->toast(__('Plan saved.'));

        return back();
    }

    public function destroy(Plan $plan): RedirectResponse
    {
        abort_unless($plan->reseller_id === null, 404);

        if ($plan->workspaces()->exists()) {
            return back()->withErrors(['plan' => __('Workspaces use this plan. Move them to another plan or deactivate it instead.')]);
        }

        $plan->delete();
        Audit::log('admin.plan_deleted', null, ['plan_id' => $plan->id, 'name' => $plan->name]);
        $this->toast(__('Plan deleted.'));

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'price' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'price_yearly' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'interval' => ['required', 'in:month,year,lifetime'],
            'max_numbers' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'max_messages_month' => ['nullable', 'integer', 'min:0'],
            'max_contacts' => ['nullable', 'integer', 'min:0'],
            'max_storage_mb' => ['nullable', 'integer', 'min:0'],
            'max_ai_tokens_month' => ['nullable', 'integer', 'min:0'],
            'max_agents' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'max_campaigns_month' => ['nullable', 'integer', 'min:0'],
            'max_flows' => ['nullable', 'integer', 'min:0'],
            'max_api_calls_month' => ['nullable', 'integer', 'min:0'],
            'features' => ['array'],
            'features.*' => ['in:'.implode(',', Plan::FEATURES)],
            'is_public' => ['boolean'],
            'is_active' => ['boolean'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:1000'],
        ]) + ['currency' => 'INR'];
    }
}
