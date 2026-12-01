<?php

namespace App\Http\Controllers\Reseller;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\Reseller;
use App\Models\Workspace;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** A reseller's own plans for its customers, capped by the limits the platform admin set for the reseller. */
class PlanController extends Controller
{
    public const FEATURES = ['api', 'webhooks', 'chatbot', 'flow_builder', 'ai', 'group_tools'];

    public function index(Reseller $reseller): Response
    {
        return Inertia::render('reseller/plans', [
            'plans' => Plan::where('reseller_id', $reseller->id)->orderBy('sort')->orderBy('price')->get()
                ->map(fn (Plan $p) => [...$p->only(['id', 'name', 'price', 'price_yearly', 'max_numbers', 'max_messages_month', 'max_contacts', 'max_storage_mb', 'max_agents', 'max_flows', 'max_campaigns_month', 'max_api_calls_month', 'max_ai_tokens_month', 'features', 'is_public', 'is_active', 'sort']), 'customers' => Workspace::where('plan_id', $p->id)->count()]),
            'caps' => $reseller->only(['max_numbers', 'monthly_message_pool']),
            'features' => self::FEATURES,
        ]);
    }

    public function store(Request $request, Reseller $reseller, ?int $plan = null): RedirectResponse
    {
        $row = $plan ? Plan::where('reseller_id', $reseller->id)->findOrFail($plan) : new Plan(['reseller_id' => $reseller->id, 'currency' => 'INR', 'interval' => 'month']);
        $capNumbers = $reseller->max_numbers;
        $capMessages = $reseller->monthly_message_pool;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'price' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'price_yearly' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            // Unlimited is only possible when the reseller itself is unlimited.
            'max_numbers' => [$capNumbers !== null ? 'required' : 'nullable', 'integer', 'min:0', 'max:'.($capNumbers ?? 100000)],
            'max_messages_month' => [$capMessages !== null ? 'required' : 'nullable', 'integer', 'min:0', 'max:'.($capMessages ?? PHP_INT_MAX)],
            'max_contacts' => ['nullable', 'integer', 'min:0'],
            'max_storage_mb' => ['nullable', 'integer', 'min:0'],
            'max_agents' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'max_flows' => ['nullable', 'integer', 'min:0'],
            'max_campaigns_month' => ['nullable', 'integer', 'min:0'],
            'max_api_calls_month' => ['nullable', 'integer', 'min:0'],
            'max_ai_tokens_month' => ['nullable', 'integer', 'min:0'],
            'features' => ['array'],
            'features.*' => [Rule::in(self::FEATURES)],
            'is_public' => ['boolean'],
            'is_active' => ['boolean'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:1000'],
        ], [
            'max_numbers.max' => __('Your account allows at most :max numbers per customer plan.', ['max' => $capNumbers]),
            'max_messages_month.max' => __('Your message pool is :max per month.', ['max' => number_format((int) $capMessages)]),
        ]);
        $row->fill($data + ['sort' => 0])->save();
        Audit::log($plan ? 'reseller.plan_updated' : 'reseller.plan_created', $row, ['name' => $row->name], resellerId: $reseller->id);
        $this->toast(__('Plan saved.'));

        return back();
    }

    public function destroy(Reseller $reseller, int $plan): RedirectResponse
    {
        $row = Plan::where('reseller_id', $reseller->id)->findOrFail($plan);
        if (Workspace::where('plan_id', $row->id)->exists()) {
            return back()->withErrors(['plan' => __('Customers are on this plan. Move them first, or switch the plan off.')]);
        }
        $row->delete();
        Audit::log('reseller.plan_deleted', $row, ['name' => $row->name], resellerId: $reseller->id);
        $this->toast(__('Plan deleted.'));

        return back();
    }
}
