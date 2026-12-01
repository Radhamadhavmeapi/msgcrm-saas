<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\Flow;
use App\Models\WaNumber;
use App\Support\Automation\FlowEngine;
use App\Support\Phone;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Webhook trigger: POST /hooks/flows/{token} {"phone": "...", "vars": {...}} starts the flow. */
class FlowWebhookController extends Controller
{
    public function __invoke(Request $request, CurrentWorkspace $current, FlowEngine $engine, string $token): JsonResponse
    {
        $flow = Flow::withoutGlobalScopes()->with('workspace')->where('webhook_token', $token)->first();

        if (! $flow || $flow->status !== 'active' || ! $flow->published_graph || ($flow->trigger['type'] ?? '') !== 'webhook') {
            return response()->json(['error' => 'not_found'], 404);
        }

        $data = $request->validate(['phone' => ['required', 'string', 'max:30'], 'vars' => ['nullable', 'array', 'max:30'], 'vars.*' => ['nullable', 'string', 'max:500']]);
        $phone = Phone::normalize($data['phone']);

        if (! $phone) {
            return response()->json(['error' => 'invalid_phone'], 422);
        }

        return $current->runAs($flow->workspace, function () use ($flow, $phone, $data, $engine) {
            $ids = $flow->trigger['number_ids'] ?? [];
            $number = WaNumber::where('status', 'connected')->when($ids, fn ($q) => $q->whereIn('id', $ids))->orderBy('id')->first();
            $contact = Contact::where('phone', $phone)->first();

            if (! $number) {
                return response()->json(['error' => 'no_connected_number'], 409);
            }
            if ($contact?->opted_out_at) {
                return response()->json(['error' => 'opted_out'], 409);
            }

            $session = $engine->start($flow, $number, $phone, $contact, array_map(fn ($v) => mb_substr((string) $v, 0, 500), $data['vars'] ?? []));

            return response()->json(['ok' => true, 'session_id' => $session->id], 202);
        });
    }
}
