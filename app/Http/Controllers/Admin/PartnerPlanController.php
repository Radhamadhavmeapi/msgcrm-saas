<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PartnerPlan;
use App\Models\Plan;
use App\Models\Reseller;
use App\Support\Audit;
use App\Support\Settings\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Admin → Partner plans: every price, term, allowance and condition, plus the programme-wide settings. */
class PartnerPlanController extends Controller
{
    public const SETTINGS = ['partners.volume_tiers', 'partners.referral_rate', 'partners.referral_months', 'partners.payout_min', 'partners.unpaid_grace_days',
        'partners.max_trials', 'partners.trial_days', 'partners.agreement_version', 'partners.agreement_url', 'partners.starter_plan_id', 'partners.premium_plan_id',
        'partners.addon_extra_number', 'partners.addon_extra_agent', 'partners.addon_android_setup', 'partners.addon_android_year', 'partners.addon_landing_page',
        'partners.addon_user_guide', 'partners.addon_landing_guide'];

    public function index(): Response
    {
        return Inertia::render('admin/partner-plans', [
            'plans' => PartnerPlan::orderBy('sort')->orderBy('id')->get()->map(fn (PartnerPlan $p) => [
                ...$p->toArray(), 'partners' => Reseller::where('partner_plan_id', $p->id)->count(),
            ]),
            'settings' => collect(self::SETTINGS)->mapWithKeys(fn ($k) => [$k => Settings::get($k)]),
            'platformPlans' => Plan::whereNull('reseller_id')->orderBy('sort')->get(['id', 'name', 'price']),
        ]);
    }

    public function store(Request $request, ?int $plan = null): RedirectResponse
    {
        $row = $plan ? PartnerPlan::findOrFail($plan) : new PartnerPlan;
        $money = ['nullable', 'numeric', 'min:0', 'max:10000000'];
        $data = $request->validate([
            'slug' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9-]+$/', Rule::unique('partner_plans', 'slug')->ignore($row->id)],
            'name' => ['required', 'string', 'max:80'],
            'type' => ['required', Rule::in(PartnerPlan::TYPES)],
            'fee' => ['required', 'numeric', 'min:0', 'max:10000000'],
            'term_months' => ['nullable', 'integer', 'min:1', 'max:120'],
            'included_accounts' => ['required', 'integer', 'min:0', 'max:10000'],
            'wholesale_starter_year' => $money, 'wholesale_premium_year' => $money, 'wholesale_starter_month' => $money, 'wholesale_premium_month' => $money,
            'conditions' => ['nullable', 'array'],
            'conditions.first_window_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'conditions.first_window_min_paid' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'conditions.min_live_paid' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'conditions.sleep_after_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'conditions.activation_on_first_paid' => ['nullable', 'boolean'],
            'conditions_summary' => ['nullable', 'string', 'max:500'],
            'priority_support' => ['boolean'], 'android_app_included' => ['boolean'], 'is_active' => ['boolean'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:1000'],
        ]);
        $cond = array_filter((array) ($data['conditions'] ?? []), fn ($v) => $v !== null && $v !== '' && $v !== 0 && $v !== '0' && $v !== false);
        $row->fill([...$data, 'conditions' => $cond ?: null, 'sort' => $data['sort'] ?? 0])->save();
        Cache::forget('public:partner-plans');
        Audit::log($plan ? 'admin.partner_plan_updated' : 'admin.partner_plan_created', $row, ['slug' => $row->slug]);
        $this->toast(__('Partner plan saved.'));

        return back();
    }

    public function destroy(int $plan): RedirectResponse
    {
        $row = PartnerPlan::findOrFail($plan);
        // Plans in use are switched off, never deleted.
        if (Reseller::where('partner_plan_id', $row->id)->orWhere('pending_partner_plan_id', $row->id)->exists()) {
            $row->update(['is_active' => false]);
            $this->toast(__('Plan is in use, so it was switched off instead.'));
        } else {
            $row->delete();
            $this->toast(__('Partner plan deleted.'));
        }
        Cache::forget('public:partner-plans');
        Audit::log('admin.partner_plan_deleted', null, ['slug' => $row->slug]);

        return back();
    }

    public function settings(Request $request): RedirectResponse
    {
        $int = fn (int $max) => ['nullable', 'integer', 'min:0', 'max:'.$max];
        $data = $request->validate([
            'partners.volume_tiers' => ['nullable', 'string', 'max:200', 'regex:/^[\d:,\s]*$/'],
            'partners.referral_rate' => ['required', 'integer', 'min:0', 'max:90'], 'partners.referral_months' => ['required', 'integer', 'min:1', 'max:120'],
            'partners.payout_min' => $int(1000000), 'partners.unpaid_grace_days' => $int(90), 'partners.max_trials' => $int(1000), 'partners.trial_days' => $int(90),
            'partners.agreement_version' => ['required', 'string', 'max:20'], 'partners.agreement_url' => ['required', 'url:https', 'max:255'],
            'partners.starter_plan_id' => ['nullable', 'integer'], 'partners.premium_plan_id' => ['nullable', 'integer'],
            'partners.addon_extra_number' => $int(1000000), 'partners.addon_extra_agent' => $int(1000000), 'partners.addon_android_setup' => $int(1000000),
            'partners.addon_android_year' => $int(1000000), 'partners.addon_landing_page' => $int(1000000), 'partners.addon_user_guide' => $int(1000000), 'partners.addon_landing_guide' => $int(1000000),
        ]);
        Settings::set(collect(Arr::dot($data))->only(self::SETTINGS)->all(), $request->user());
        $this->toast(__('Settings saved.'));

        return back();
    }
}
