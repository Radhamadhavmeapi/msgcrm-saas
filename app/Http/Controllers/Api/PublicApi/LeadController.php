<?php

namespace App\Http\Controllers\Api\PublicApi;

use App\Http\Controllers\Controller;
use App\Support\Marketing\LeadIntake;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** POST /api/public/leads: demo / partner forms on the marketing site (contract: docs/MARKETING_LEADS.md). */
class LeadController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        [$status, $body] = LeadIntake::handle($request);

        return response()->json($body, $status)->header('Cache-Control', 'no-store');
    }
}
