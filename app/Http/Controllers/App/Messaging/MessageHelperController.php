<?php

namespace App\Http\Controllers\App\Messaging;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\WaNumber;
use App\Support\Messaging\TemplateRenderer;
use App\Support\Messaging\Variables;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Backs the shared message box: the variables catalog, a server-side preview (the same renderer
 * that sends) and a contact picker for the preview. Nothing here sends anything.
 */
class MessageHelperController extends Controller
{
    public function catalog(CurrentWorkspace $current): JsonResponse
    {
        return response()->json([
            'groups' => Variables::catalog($current->get()),
            'keys' => Variables::keys($current->get()),
        ]);
    }

    public function preview(Request $request, CurrentWorkspace $current): JsonResponse
    {
        $data = $request->validate([
            'text' => ['nullable', 'string', 'max:8000'],
            'contact_id' => ['nullable', 'integer'],
            'number_id' => ['nullable', 'integer'],
            'campaign' => ['nullable', 'array'],
            'campaign.coupon_code' => ['nullable', 'string', 'max:60'],
            'campaign.offer_end_date' => ['nullable', 'date'],
            'extra_keys' => ['nullable', 'array', 'max:50'],
            'extra_keys.*' => ['string', 'max:60'],
        ]);
        $text = (string) ($data['text'] ?? '');
        $contact = ! empty($data['contact_id']) ? Contact::find($data['contact_id']) : null;
        $number = ! empty($data['number_id']) ? WaNumber::find($data['number_id']) : null;
        $vars = TemplateRenderer::variables($contact, [], array_filter(['number' => $number, 'campaign' => $data['campaign'] ?? null]));

        return response()->json([
            'text' => TemplateRenderer::render($text, $vars),
            'variants' => TemplateRenderer::variants($text, $vars, 5),
            'spin_count' => TemplateRenderer::spinCount($text),
            'unknown' => Variables::unknown($text, $current->get(), $data['extra_keys'] ?? []),
            'contact' => $contact?->only(['id', 'name', 'phone']),
        ]);
    }

    public function contacts(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $digits = (string) preg_replace('/\D/', '', $q);
        $rows = Contact::query()
            ->when($q !== '', fn ($w) => $w->where(fn ($w) => $w->where('name', 'like', '%'.addcslashes($q, '%_').'%')->when($digits !== '', fn ($w) => $w->orWhere('phone', 'like', '%'.$digits.'%'))))
            ->orderByDesc('last_message_at')->orderByDesc('id')->limit(20)->get(['id', 'name', 'phone']);

        return response()->json($rows);
    }
}
