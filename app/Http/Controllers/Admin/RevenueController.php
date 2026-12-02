<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\ExportController;
use App\Models\Coupon;
use App\Models\Payment;
use App\Support\Admin\PlatformStats;
use App\Support\Exports\GstSummaryExport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Revenue reports: by plan, reseller, method and month; GST summary for filing; invoice register; coupons. */
class RevenueController extends Controller
{
    public function index(Request $request): Response
    {
        $r = PlatformStats::range($request->query('from'), $request->query('to') ?? null);
        if (! $request->query('from')) {
            $r = PlatformStats::range(now()->subMonths(11)->startOfMonth()->toDateString(), now()->toDateString());
        }
        $base = fn () => Payment::withoutGlobalScopes()->where('payments.status', 'approved')->where('payments.method', '!=', 'wallet')
            ->whereRaw(PlatformStats::paidAt().' between ? and ?', [$r->from, $r->to]);
        $months = $base()->selectRaw(self::monthExpr().' as m, sum(total) as t, sum(tax) as tax, count(*) as c')->groupBy('m')->orderBy('m')->get();

        return Inertia::render('admin/revenue', [
            'range' => ['from' => $r->from->toDateString(), 'to' => $r->to->toDateString()],
            'totals' => ['revenue' => round((float) $base()->sum('total'), 2), 'tax' => round((float) $base()->sum('tax'), 2), 'payments' => $base()->count(), 'discounts' => round((float) $base()->sum('discount'), 2)],
            'byMonth' => $months->map(fn ($m) => ['month' => $m->m, 'revenue' => round((float) $m->t, 2), 'tax' => round((float) $m->tax, 2), 'payments' => (int) $m->c]),
            'byPlan' => $base()->leftJoin('plans', 'plans.id', '=', 'payments.plan_id')->selectRaw("COALESCE(plans.name, CASE payments.purpose WHEN 'addon' THEN 'Add-ons' WHEN 'wallet' THEN 'Wallet top-ups' ELSE 'Other' END) as label, sum(payments.total) as t, count(*) as c")
                ->groupBy('label')->orderByDesc('t')->get()->map(fn ($x) => ['label' => $x->label, 'revenue' => round((float) $x->t, 2), 'payments' => (int) $x->c]),
            'byReseller' => $base()->leftJoin('resellers', 'resellers.id', '=', 'payments.reseller_id')->selectRaw("COALESCE(resellers.name, 'Direct') as label, payments.collected_by_reseller as by_reseller, sum(payments.total) as t, count(*) as c")
                ->groupBy('label', 'by_reseller')->orderByDesc('t')->get()->map(fn ($x) => ['label' => $x->label, 'collected_by_reseller' => (bool) $x->by_reseller, 'revenue' => round((float) $x->t, 2), 'payments' => (int) $x->c]),
            'byMethod' => $base()->selectRaw('payments.method as label, sum(payments.total) as t, count(*) as c')->groupBy('label')->orderByDesc('t')->get()
                ->map(fn ($x) => ['label' => strtoupper((string) $x->label), 'revenue' => round((float) $x->t, 2), 'payments' => (int) $x->c]),
            'gst' => GstSummaryExport::summary(['from' => $r->from->toDateString(), 'to' => $r->to->toDateString(), 'seller' => 'platform']),
            'coupons' => Coupon::query()->orderByDesc('used')->limit(20)->get(['id', 'code', 'type', 'value', 'used', 'max_uses', 'is_active', 'reseller_id'])->map(fn (Coupon $c) => [
                ...$c->only(['id', 'code', 'type', 'value', 'used', 'max_uses', 'is_active']),
                'revenue' => round((float) Payment::withoutGlobalScopes()->where('coupon_id', $c->id)->where('status', 'approved')->sum('total'), 2),
                'discount' => round((float) Payment::withoutGlobalScopes()->where('coupon_id', $c->id)->where('status', 'approved')->sum('discount'), 2),
                'reseller' => $c->reseller_id !== null,
            ]),
        ]);
    }

    /** Y-m of the paid date in MariaDB and SQLite (tests). */
    private static function monthExpr(): string
    {
        return DB::getDriverName() === 'sqlite' ? "strftime('%Y-%m', ".PlatformStats::paidAt().')' : "DATE_FORMAT(".PlatformStats::paidAt().", '%Y-%m')";
    }

    public function export(Request $request, string $kind): HttpResponse
    {
        abort_unless(in_array($kind, ['gst_summary', 'invoice_register'], true), 404);

        return ExportController::respond($request, $kind, ['from' => $request->query('from'), 'to' => $request->query('to'), 'seller' => $request->query('seller', 'platform')]);
    }
}
