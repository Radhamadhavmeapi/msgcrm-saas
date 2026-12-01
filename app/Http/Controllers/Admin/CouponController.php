<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Models\Plan;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CouponController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/coupons', [
            'coupons' => Coupon::whereNull('reseller_id')->latest('id')->get(),
            'plans' => Plan::whereNull('reseller_id')->orderBy('sort')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request, ?int $coupon = null): RedirectResponse
    {
        $row = $coupon ? Coupon::whereNull('reseller_id')->findOrFail($coupon) : new Coupon;
        $data = $request->validate([
            'code' => ['required', 'string', 'max:32', 'regex:/^[A-Za-z0-9_-]+$/', Rule::unique('coupons', 'code')->whereNull('reseller_id')->ignore($row->id)],
            'type' => ['required', Rule::in(['percent', 'fixed'])],
            'value' => ['required', 'numeric', 'min:0.01', $request->input('type') === 'percent' ? 'max:100' : 'max:1000000'],
            'plan_ids' => ['nullable', 'array'],
            'plan_ids.*' => ['integer', Rule::exists('plans', 'id')->whereNull('reseller_id')],
            'max_uses' => ['nullable', 'integer', 'min:1'],
            'valid_until' => ['nullable', 'date'],
            'is_active' => ['boolean'],
        ]);
        $data['code'] = strtoupper($data['code']);
        $data['plan_ids'] = array_values(array_map('intval', $data['plan_ids'] ?? [])) ?: null;
        $row->fill($data)->save();
        Audit::log($coupon ? 'billing.coupon_updated' : 'billing.coupon_created', $row, ['code' => $row->code]);

        return back()->with('success', __('Coupon saved.'));
    }

    public function destroy(int $coupon): RedirectResponse
    {
        $row = Coupon::whereNull('reseller_id')->findOrFail($coupon);
        $row->delete();
        Audit::log('billing.coupon_deleted', $row, ['code' => $row->code]);

        return back()->with('success', __('Coupon deleted.'));
    }
}
