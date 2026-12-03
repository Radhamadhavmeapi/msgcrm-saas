<?php

namespace App\Http\Controllers\Api\PublicApi;

use App\Http\Controllers\Controller;
use App\Models\PartnerPlan;
use App\Support\Marketing\LeadIntake;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** POST /api/public/leads: demo / partner forms on the marketing site (contract: docs/MARKETING_LEADS.md). */
class LeadController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        [$status, $body] = LeadIntake::handle($request);

        return response()->json($body, $status)->header('Cache-Control', 'no-store');
    }

    /** GET /api/public/partner-plans: active partner plans with their public fields. */
    public function partnerPlans(): JsonResponse
    {
        $plans = Cache::remember('public:partner-plans', 600, fn () => PartnerPlan::where('is_active', true)
            ->orderBy('sort')->orderBy('id')->get()->map->publicFields()->values()->all());

        return response()->json(['ok' => true, 'plans' => $plans, 'gst_note' => 'All prices in INR, before 18% GST.'])->header('Cache-Control', 'public, max-age=600');
    }
}
