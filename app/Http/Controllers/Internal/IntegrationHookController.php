<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Jobs\SendAbandonedCart;
use App\Models\Contact;
use App\Models\Integration;
use App\Models\IntegrationEvent;
use App\Models\MessageTemplate;
use App\Models\Tag;
use App\Models\WaNumber;
use App\Models\Workspace;
use App\Support\Automation\Automation;
use App\Support\Integrations\Normalizer;
use App\Support\Messaging\OutboundPayload;
use App\Support\Messaging\TemplateRenderer;
use App\Support\Phone;
use App\Support\Tenancy\CurrentWorkspace;
use App\Support\Usage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * POST /hooks/in/{token} from WooCommerce, Shopify, Zapier/Make/Pabbly or Google Sheets. The token
 * identifies the integration; Woo/Shopify signatures are verified when a secret is set.
 */
class IntegrationHookController extends Controller
{
    public function __invoke(Request $request, CurrentWorkspace $current, Automation $automation, string $token): JsonResponse
    {
        $i = Integration::withoutGlobalScopes()->where('token', $token)->where('is_active', true)->first();

        if (! $i) {
            return response()->json(['error' => 'not_found'], 404);
        }

        if (! $this->signatureOk($i, $request)) {
            $this->log($i, 'signature', 'failed', 'Signature check failed');

            return response()->json(['error' => 'invalid_signature'], 401);
        }

        // WooCommerce sends a "ping" with webhook_id when a webhook is created.
        if ($i->type === 'woocommerce' && $request->has('webhook_id') && ! $request->has('billing')) {
            return response()->json(['ok' => true]);
        }

        $n = match ($i->type) {
            'woocommerce' => Normalizer::woocommerce($request),
            'shopify' => Normalizer::shopify($request),
            'sheets' => Normalizer::generic($request, 'new_row'),
            default => Normalizer::generic($request, 'incoming'),
        };

        $workspace = Workspace::with('plan')->findOrFail($i->workspace_id);
        if ($workspace->plan && ! $workspace->plan->hasFeature('webhooks')) {
            $this->log($i, (string) ($n['event'] ?? 'unknown'), 'ignored', 'Plan does not include integrations');

            return response()->json(['error' => 'plan_feature_missing'], 403);
        }

        return $current->runAs($workspace, function () use ($i, $n, $automation) {
            $i->forceFill(['events_count' => $i->events_count + 1, 'last_event_at' => now()])->saveQuietly();
            $phone = Phone::normalize($n['phone'] ?? null, (string) ($i->settings['region'] ?? 'IN'));

            if (! $n['event']) {
                $this->log($i, 'unknown', 'ignored', 'Event not used');

                return response()->json(['ok' => true, 'ignored' => true]);
            }
            if (! $phone) {
                $this->log($i, $n['event'], 'ignored', 'No valid phone number');

                return response()->json(['ok' => true, 'ignored' => 'no_phone']);
            }

            try {
                $contact = $this->contact($i, $phone, $n);

                if ($n['event'] === 'order_created') {
                    Cache::put('cart-ordered:'.$i->id.':'.$phone, 1, now()->addDays(2)); // cancels a pending cart reminder
                }

                if ($n['event'] === 'abandoned_cart') {
                    if ($rule = $i->rule('abandoned_cart')) {
                        Cache::forget('cart-ordered:'.$i->id.':'.$phone);
                        if (Cache::add('cart-pending:'.$i->id.':'.$n['ref'], 1, now()->addHours(12))) {
                            SendAbandonedCart::dispatch($i->id, $phone, $n['vars'])->delay(now()->addMinutes(max(15, (int) ($rule['delay_minutes'] ?? 60))));
                        }
                    }
                    $this->log($i, $n['event'], 'processed', 'Reminder scheduled for +'.$phone);

                    return response()->json(['ok' => true]);
                }

                $rule = $i->rule($n['event']) ?? (($n['template_id'] ?? null) || filled($n['text'] ?? null) ? ['template_id' => $n['template_id'] ?? null, 'text' => $n['text'] ?? null] : null);
                $number = $i->wa_number_id ? WaNumber::find($i->wa_number_id) : WaNumber::where('status', 'connected')->orderBy('id')->first();

                if ($rule && $number) {
                    $tpl = ! empty($rule['template_id']) ? MessageTemplate::with('media')->find($rule['template_id']) : null;
                    $payload = $tpl ? OutboundPayload::fromTemplate($tpl, $contact, $n['vars']) : (filled($rule['text'] ?? null) ? ['type' => 'text', 'text' => TemplateRenderer::render((string) $rule['text'], TemplateRenderer::variables($contact, $n['vars']))] : null);
                    if ($payload) {
                        $automation->reply($number, $phone, $payload, 'integration');
                    }
                }

                $this->log($i, $n['event'], 'processed', ($rule ? 'Message queued' : 'Contact saved').' for +'.$phone);

                return response()->json(['ok' => true]);
            } catch (Throwable $e) {
                report($e);
                $this->log($i, $n['event'], 'failed', mb_substr($e->getMessage(), 0, 200));

                return response()->json(['error' => 'processing_failed'], 500);
            }
        });
    }

    private function contact(Integration $i, string $phone, array $n): ?Contact
    {
        $c = Contact::withTrashed()->where('phone', $phone)->first();

        if (! $c && ! ($i->settings['create_contacts'] ?? true)) {
            return null;
        }
        if (! $c) {
            $limit = Workspace::find($i->workspace_id)->planLimits()['max_contacts'] ?? null;
            if ($limit !== null && Usage::for(Workspace::find($i->workspace_id))['contacts'] >= $limit) {
                return null;
            }
            $c = new Contact(['phone' => $phone, 'source' => $i->type]);
        }

        $c->trashed() && $c->restore();
        $c->name ??= $n['name'] ? mb_substr((string) $n['name'], 0, 150) : null;
        $c->email ??= isset($n['email']) && filter_var($n['email'], FILTER_VALIDATE_EMAIL) ? $n['email'] : null;
        $c->save();

        $tags = array_filter([$i->settings['tag_id'] ?? null]);
        foreach ($n['tags'] ?? [] as $name) {
            $tags[] = Tag::firstOrCreate(['name' => mb_substr((string) $name, 0, 50)], ['color' => '#6366f1'])->id;
        }
        if ($tags) {
            DB::table('contact_tag')->insertOrIgnore(array_map(fn ($t) => ['contact_id' => $c->id, 'tag_id' => $t], array_unique($tags)));
        }

        return $c;
    }

    private function signatureOk(Integration $i, Request $r): bool
    {
        $secret = $i->secret;

        if (! $secret) {
            return true; // the secret token in the URL is the auth
        }

        $body = $r->getContent();

        return match ($i->type) {
            'woocommerce' => hash_equals(base64_encode(hash_hmac('sha256', $body, $secret, true)), (string) $r->header('X-WC-Webhook-Signature')),
            'shopify' => hash_equals(base64_encode(hash_hmac('sha256', $body, $secret, true)), (string) $r->header('X-Shopify-Hmac-Sha256')),
            default => hash_equals(hash_hmac('sha256', $body, $secret), (string) $r->header('X-Signature')),
        };
    }

    private function log(Integration $i, string $event, string $status, string $summary): void
    {
        IntegrationEvent::create(['integration_id' => $i->id, 'event' => mb_substr($event, 0, 40), 'status' => $status, 'summary' => mb_substr($summary, 0, 255)]);
    }
}
