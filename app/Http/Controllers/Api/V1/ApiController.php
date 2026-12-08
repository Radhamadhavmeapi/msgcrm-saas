<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Internal\EngineEventController;
use App\Jobs\SendGroupPost;
use App\Models\Campaign;
use App\Models\Contact;
use App\Models\CustomField;
use App\Models\Flow;
use App\Models\GroupPost;
use App\Models\Media;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\Segment;
use App\Models\Tag;
use App\Models\WaGroup;
use App\Models\WaNumber;
use App\Services\Campaigns\AudienceBuilder;
use App\Services\Campaigns\CampaignLifecycle;
use App\Services\Campaigns\CampaignRunner;
use App\Support\Audit;
use App\Support\Automation\FlowEngine;
use App\Support\Flows\SafeHttp;
use App\Support\Messaging\DirectSender;
use App\Support\Messaging\OutboundPayload;
use App\Support\Messaging\SendRefused;
use App\Support\Messaging\TemplateRenderer;
use App\Support\Numbers\NumberSafety;
use App\Support\Phone;
use App\Support\Tenancy\CurrentWorkspace;
use App\Support\Time;
use App\Support\Usage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** REST API v1 (loginapi.msgcrm.in/api/v1). Everything is scoped to the key's workspace. */
class ApiController extends Controller
{
    public function me(Request $request, CurrentWorkspace $current): JsonResponse
    {
        $ws = $current->get();

        return response()->json(['data' => ['workspace' => ['id' => $ws->id, 'name' => $ws->name, 'plan' => $ws->planLimits()['name'] ?? null], 'usage' => Usage::for($ws), 'key' => ['name' => $request->attributes->get('api_key')->name, 'scopes' => $request->attributes->get('api_key')->scopes]]]);
    }

    public function numbers(): JsonResponse
    {
        return response()->json(['data' => WaNumber::orderBy('id')->get()->map(fn (WaNumber $n) => $this->number($n))]);
    }

    public function showNumber(int $number): JsonResponse
    {
        return response()->json(['data' => $this->number(WaNumber::findOrFail($number))]);
    }

    /** Current QR / pairing code while the number is linking (scan within ~20 s). */
    public function numberQr(int $number): JsonResponse
    {
        $n = WaNumber::findOrFail($number);
        $l = Cache::get(EngineEventController::linkingKey($n->id)) ?? [];

        return response()->json(['data' => ['status' => $n->status, 'qr' => $l['qr'] ?? null, 'pairing_code' => $l['pairing_code'] ?? null]]);
    }

    public function sendMessage(Request $request, DirectSender $sender): JsonResponse
    {
        $data = $request->validate([
            'number_id' => ['required', 'integer'],
            'to' => ['required', 'string', 'max:30'],
            'type' => ['required', Rule::in(['text', 'image', 'video', 'audio', 'document', 'location', 'contact', 'poll', 'template', 'buttons'])],
            'text' => ['nullable', 'string', 'max:4096'],
            'caption' => ['nullable', 'string', 'max:1024'],
            'media_id' => ['nullable', 'integer'],
            'media_url' => ['nullable', 'url:https', 'max:1000'],
            'template_id' => ['nullable', 'integer'],
            'variables' => ['nullable', 'array'],
            'buttons' => ['nullable', 'array', 'max:10'],
            'buttons.*' => ['string', 'max:60'],
            'location' => ['nullable', 'array'],
            'contact' => ['nullable', 'array'],
            'poll' => ['nullable', 'array'],
        ]);

        $number = WaNumber::findOrFail($data['number_id']);
        $to = Phone::normalize($data['to']) ?? throw ValidationException::withMessages(['to' => 'Invalid phone number.']);
        $contact = Contact::where('phone', $to)->first();
        $vars = TemplateRenderer::variables($contact, array_map(fn ($v) => is_scalar($v) ? (string) $v : '', $data['variables'] ?? []));

        $payload = match ($data['type']) {
            'text' => ['type' => 'text', 'text' => TemplateRenderer::render($this->need($data, 'text'), $vars)],
            'buttons' => ['type' => 'text', 'text' => trim(TemplateRenderer::render($this->need($data, 'text'), $vars)."\n\n".collect($data['buttons'] ?? [])->values()->map(fn ($b, $i) => ($i + 1).'. '.$b)->implode("\n"))],
            'template' => OutboundPayload::fromTemplate(MessageTemplate::with('media')->findOrFail($this->need($data, 'template_id')), $contact, $data['variables'] ?? []),
            'image', 'video', 'audio', 'document' => OutboundPayload::forMedia($this->media($data), isset($data['caption']) ? TemplateRenderer::render($data['caption'], $vars) : null),
            'location' => ['type' => 'location', 'location' => validator($data['location'] ?? [], ['lat' => 'required|numeric|between:-90,90', 'lng' => 'required|numeric|between:-180,180', 'name' => 'nullable|string|max:200', 'address' => 'nullable|string|max:300'])->validate()],
            'contact' => ['type' => 'contact', 'contact' => validator($data['contact'] ?? [], ['name' => 'required|string|max:100', 'phone' => 'required|string|max:30'])->validate()],
            'poll' => ['type' => 'poll', 'poll' => validator($data['poll'] ?? [], ['name' => 'required|string|max:255', 'options' => 'required|array|min:2|max:12', 'options.*' => 'string|max:100', 'selectable' => 'nullable|integer|min:0'])->validate() + ['selectable' => 1]],
        };

        // Single API sends follow the owner's sending-safety settings (Settings -> WhatsApp -> Sending safety).
        // A send to someone who wrote in the last 24 h (a reply, order update, OTP) is never held by sending hours.
        $e = NumberSafety::effective($number);
        $recent = fn () => Message::where('remote_phone', $to)->where('direction', 'in')->where('created_at', '>=', now()->subDay())->exists();
        $refuse = match (true) {
            $number->safety_paused_at !== null => ['number_paused', 'This number is paused for safety: '.NumberSafety::reasonText($number->safety_reason).' Resume it on the number\'s page.'],
            NumberSafety::remainingToday($number) <= 0 => ['daily_limit_reached', 'This number reached its daily sending limit (Settings → WhatsApp → Sending safety).'],
            CampaignRunner::waitFor($e['window_start'], $e['window_end'], Time::zone($number->workspace)) !== null && ! $recent() => ['outside_sending_hours', "Outside your sending hours ({$e['window_start']}–{$e['window_end']}, set in Settings → WhatsApp → Sending safety). Messages to someone who wrote in the last 24 hours are always allowed."],
            default => null,
        };
        if ($refuse) {
            return response()->json(['error' => ['code' => $refuse[0], 'message' => $refuse[1]]], 422);
        }

        try {
            $m = $sender->send($number, $to, $payload, 'api');
        } catch (SendRefused $e) {
            return response()->json(['error' => ['code' => $e->reason, 'message' => $e->getMessage()]], 422);
        }

        return response()->json(['data' => $this->message($m)], 201);
    }

    public function showMessage(int $message): JsonResponse
    {
        return response()->json(['data' => $this->message(Message::findOrFail($message))]);
    }

    /** Same message to many people via the safe campaign pipeline. */
    public function bulk(Request $request, AudienceBuilder $audience, CampaignLifecycle $lifecycle): JsonResponse
    {
        $data = $request->validate([
            'number_ids' => ['required', 'array', 'min:1', 'max:20'], 'number_ids.*' => ['integer'],
            'to' => ['required', 'array', 'min:1', 'max:10000'], 'to.*' => ['string', 'max:30'],
            'template_id' => ['nullable', 'integer'], 'text' => ['nullable', 'string', 'max:4096'],
            'name' => ['nullable', 'string', 'max:150'], 'min_delay' => ['nullable', 'integer', 'min:3', 'max:600'], 'max_delay' => ['nullable', 'integer', 'min:3', 'max:900'],
        ]);

        return $this->launch($data + ['audience' => ['phones' => [implode("\n", $data['to'])]]], $audience, $lifecycle);
    }

    public function createCampaign(Request $request, AudienceBuilder $audience, CampaignLifecycle $lifecycle): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'number_ids' => ['required', 'array', 'min:1', 'max:20'], 'number_ids.*' => ['integer'],
            'template_id' => ['required', 'integer'],
            'segment_id' => ['nullable', 'integer'], 'tag_ids' => ['nullable', 'array'], 'tag_ids.*' => ['integer'], 'to' => ['nullable', 'array', 'max:10000'], 'to.*' => ['string', 'max:30'],
            'min_delay' => ['nullable', 'integer', 'min:3', 'max:600'], 'max_delay' => ['nullable', 'integer', 'min:3', 'max:900'], 'schedule_at' => ['nullable', 'date'],
        ]);
        $spec = match (true) {
            ! empty($data['segment_id']) => ['segment_id' => Segment::findOrFail($data['segment_id'])->id],
            ! empty($data['tag_ids']) => ['filters' => ['tags' => Tag::whereIn('id', $data['tag_ids'])->pluck('id')->all()]],
            ! empty($data['to']) => ['phones' => [implode("\n", $data['to'])]],
            default => throw ValidationException::withMessages(['segment_id' => 'Give segment_id, tag_ids or to.']),
        };

        return $this->launch($data + ['audience' => $spec], $audience, $lifecycle);
    }

    public function showCampaign(int $campaign): JsonResponse
    {
        return response()->json(['data' => Campaign::findOrFail($campaign)->toCard()]);
    }

    public function contacts(Request $request): JsonResponse
    {
        $q = Contact::with('tags')->orderByDesc('id');
        $request->filled('search') && $q->where(fn ($w) => $w->where('name', 'like', '%'.$request->query('search').'%')->orWhere('phone', 'like', '%'.preg_replace('/\D/', '', (string) $request->query('search')).'%'));
        $request->filled('tag') && $q->whereHas('tags', fn ($t) => $t->where('name', $request->query('tag')));
        $page = $q->paginate(min(100, max(1, $request->integer('per_page', 50))));

        return response()->json(['data' => collect($page->items())->map(fn (Contact $c) => $this->contact($c)), 'meta' => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()]]);
    }

    public function storeContact(Request $request, CurrentWorkspace $current): JsonResponse
    {
        $data = $this->contactData($request, true);
        $limit = $current->get()->planLimits()['max_contacts'] ?? null;

        if (Contact::withTrashed()->where('phone', $data['phone'])->whereNull('deleted_at')->exists()) {
            return response()->json(['error' => ['code' => 'duplicate', 'message' => 'A contact with this phone already exists.']], 409);
        }
        if ($limit !== null && Usage::for($current->get())['contacts'] >= $limit) {
            return response()->json(['error' => ['code' => 'contact_limit_reached', 'message' => 'The plan contact limit is reached.']], 422);
        }

        $c = Contact::withTrashed()->where('phone', $data['phone'])->first() ?? new Contact;
        $c->trashed() && $c->restore();
        $c->fill(collect($data)->except('tags')->all() + ['source' => 'api'])->save();
        $this->syncTags($c, $data['tags'] ?? null);

        return response()->json(['data' => $this->contact($c->fresh('tags'))], 201);
    }

    public function showContact(int $contact): JsonResponse
    {
        return response()->json(['data' => $this->contact(Contact::with('tags')->findOrFail($contact))]);
    }

    public function updateContact(Request $request, int $contact): JsonResponse
    {
        $c = Contact::findOrFail($contact);
        $data = $this->contactData($request, false);
        $c->fill(collect($data)->except(['tags', 'phone'])->all())->save();
        if (array_key_exists('tags', $data)) {
            $this->syncTags($c, $data['tags'], true);
        }

        return response()->json(['data' => $this->contact($c->fresh('tags'))]);
    }

    public function destroyContact(int $contact): JsonResponse
    {
        Contact::findOrFail($contact)->delete();

        return response()->json(null, 204);
    }

    public function addTags(Request $request, int $contact): JsonResponse
    {
        $c = Contact::findOrFail($contact);
        $this->syncTags($c, $request->validate(['tags' => ['required', 'array', 'max:20'], 'tags.*' => ['string', 'max:50']])['tags']);

        return response()->json(['data' => $this->contact($c->fresh('tags'))]);
    }

    public function removeTag(int $contact, string $tag): JsonResponse
    {
        $c = Contact::findOrFail($contact);
        $c->tags()->detach(Tag::where('name', $tag)->pluck('id'));

        return response()->json(['data' => $this->contact($c->fresh('tags'))]);
    }

    public function groups(int $number): JsonResponse
    {
        $n = WaNumber::findOrFail($number);

        return response()->json(['data' => WaGroup::where('wa_number_id', $n->id)->orderBy('subject')->get(['id', 'jid', 'subject', 'size', 'is_admin'])]);
    }

    public function sendGroup(Request $request, int $group): JsonResponse
    {
        $g = WaGroup::findOrFail($group);
        $data = $request->validate(['text' => ['nullable', 'required_without:template_id', 'string', 'max:4096'], 'template_id' => ['nullable', 'integer']]);
        $post = GroupPost::create(['wa_number_id' => $g->wa_number_id, 'name' => 'API '.now()->format('d M H:i'), 'group_jids' => [$g->jid], 'text' => $data['text'] ?? null,
            'template_id' => ! empty($data['template_id']) ? MessageTemplate::findOrFail($data['template_id'])->id : null, 'repeat' => 'none', 'scheduled_at' => now(), 'status' => 'sending']);
        SendGroupPost::dispatch($post->id);

        return response()->json(['data' => ['post_id' => $post->id, 'status' => 'queued']], 202);
    }

    public function triggerFlow(Request $request, FlowEngine $engine, int $flow): JsonResponse
    {
        $f = Flow::where('status', 'active')->whereNotNull('published_graph')->findOrFail($flow);
        $data = $request->validate(['phone' => ['required', 'string', 'max:30'], 'number_id' => ['nullable', 'integer'], 'vars' => ['nullable', 'array', 'max:30'], 'vars.*' => ['nullable', 'string', 'max:500']]);
        $phone = Phone::normalize($data['phone']) ?? throw ValidationException::withMessages(['phone' => 'Invalid phone number.']);
        $number = ! empty($data['number_id']) ? WaNumber::findOrFail($data['number_id']) : WaNumber::where('status', 'connected')->orderBy('id')->firstOrFail();
        $contact = Contact::where('phone', $phone)->first();

        if (NumberSafety::blocksOptOut($number, $phone)) {
            return response()->json(['error' => ['code' => 'contact_opted_out', 'message' => 'This contact opted out of messages (do-not-message list).']], 422);
        }

        $s = $engine->start($f, $number, $phone, $contact, $data['vars'] ?? []);

        return response()->json(['data' => ['session_id' => $s->id, 'status' => $s->fresh()->status]], 202);
    }

    // ------------------------------------------------------------------

    private function launch(array $data, AudienceBuilder $audience, CampaignLifecycle $lifecycle): JsonResponse
    {
        // Same as the launch screen: the contacts must have agreed to receive messages.
        if (request()->input('consent') !== true && ! in_array(request()->input('consent'), ['true', 1, '1'], true)) {
            return response()->json(['error' => ['code' => 'consent_required', 'message' => 'Send "consent": true to confirm these contacts agreed to receive messages from your business.']], 422);
        }
        $numbers = WaNumber::whereIn('id', $data['number_ids'])->pluck('id');
        abort_if($numbers->isEmpty(), 404);
        $tpl = ! empty($data['template_id']) ? MessageTemplate::findOrFail($data['template_id']) : null;

        if (! $tpl && blank($data['text'] ?? null)) {
            throw ValidationException::withMessages(['text' => 'Give template_id or text.']);
        }

        $min = (int) ($data['min_delay'] ?? 8);
        $c = Campaign::create([
            'name' => $data['name'] ?? 'API '.now()->format('d M H:i'), 'kind' => 'bulk', 'status' => 'draft', 'template_id' => $tpl?->id,
            'content' => $tpl ? null : ['text' => $data['text']], 'number_ids' => $numbers->all(),
            'settings' => ['min_delay' => $min, 'max_delay' => max($min, (int) ($data['max_delay'] ?? 20)), 'batch_size' => 50, 'batch_pause' => 5],
            'audience' => $data['audience'], 'scheduled_at' => ! empty($data['schedule_at']) ? Carbon::parse($data['schedule_at']) : null,
        ]);
        $r = $audience->build($c, $data['audience']);

        if ($r['total'] - $r['skipped'] <= 0) {
            $c->recipients()->delete();
            $c->forceDelete();

            return response()->json(['error' => ['code' => 'empty_audience', 'message' => 'No one to message (invalid numbers or all opted out).']], 422);
        }

        $lifecycle->start($c);
        Audit::log('api.campaign_created', $c, ['recipients' => $r['total'], 'consent' => true]);

        return response()->json(['data' => $c->fresh()->toCard() + ['invalid_numbers' => $r['invalid']]], 202);
    }

    private function media(array $data): Media
    {
        if (! empty($data['media_id'])) {
            return Media::findOrFail($data['media_id']);
        }

        $url = (string) ($data['media_url'] ?? '');
        if ($url === '' || ! SafeHttp::allowed($url)) {
            throw ValidationException::withMessages(['media_url' => 'Give media_id or a public https media_url.']);
        }

        // Pinned to the vetted address and read with a size cap (never buffered past the largest allowed kind).
        try {
            $res = SafeHttp::fetch($url, max(array_column(Media::KINDS, 'max')), 20, 'Media-Fetcher/1.0');
        } catch (\Throwable) {
            throw ValidationException::withMessages(['media_url' => 'The file could not be fetched or is not a supported type/size.']);
        }
        $mime = $res['type'];
        $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'video/mp4' => 'mp4', 'audio/mpeg' => 'mp3', 'audio/ogg' => 'ogg', 'application/pdf' => 'pdf'][$mime] ?? null;
        $kind = $ext ? Media::kindFor($ext) : null;

        if ($res['status'] !== 200 || ! $kind || strlen($res['body']) > Media::KINDS[$kind]['max']) {
            throw ValidationException::withMessages(['media_url' => 'The file could not be fetched or is not a supported type/size.']);
        }

        $path = 'media/'.app(CurrentWorkspace::class)->id().'/api/'.Str::uuid().'.'.$ext;
        Storage::disk('local')->put($path, $res['body']);

        return Media::create(['disk' => 'local', 'path' => $path, 'original_name' => mb_substr(basename(parse_url($url, PHP_URL_PATH) ?: 'file').'', 0, 191) ?: 'file.'.$ext, 'mime' => $mime, 'kind' => $kind, 'size' => strlen($res['body'])]);
    }

    private function need(array $data, string $key): mixed
    {
        return filled($data[$key] ?? null) ? $data[$key] : throw ValidationException::withMessages([$key => "The {$key} field is required for this type."]);
    }

    /** @return array<string, mixed> */
    private function contactData(Request $request, bool $create): array
    {
        $data = $request->validate([
            'phone' => [$create ? 'required' : 'sometimes', 'string', 'max:30'],
            'name' => ['nullable', 'string', 'max:150'], 'email' => ['nullable', 'email', 'max:191'], 'company' => ['nullable', 'string', 'max:150'],
            'custom_fields' => ['nullable', 'array'], 'tags' => ['nullable', 'array', 'max:20'], 'tags.*' => ['string', 'max:50'],
        ]);
        if (isset($data['phone'])) {
            $data['phone'] = Phone::normalize($data['phone']) ?? throw ValidationException::withMessages(['phone' => 'Invalid phone number.']);
        }
        if (isset($data['custom_fields'])) {
            $defs = CustomField::all()->keyBy('key');
            $data['custom_fields'] = collect($data['custom_fields'])->filter(fn ($v, $k) => $defs->has($k))->map(fn ($v, $k) => $defs[$k]->cast($v))->filter(fn ($v) => $v !== null)->all() ?: null;
        }

        return $data;
    }

    private function syncTags(Contact $c, ?array $names, bool $replace = false): void
    {
        if ($names === null) {
            return;
        }

        $ids = collect($names)->map(fn ($n) => Tag::firstOrCreate(['name' => mb_substr(trim($n), 0, 50)], ['color' => '#6366f1'])->id);
        $replace ? $c->tags()->sync($ids) : $c->tags()->syncWithoutDetaching($ids);
    }

    /** @return array<string, mixed> */
    private function number(WaNumber $n): array
    {
        return ['id' => $n->id, 'name' => $n->name, 'phone' => $n->phone, 'status' => $n->status, 'connected_at' => $n->connected_at?->toIso8601String(), 'last_seen_at' => $n->last_seen_at?->toIso8601String()];
    }

    /** @return array<string, mixed> */
    private function message(Message $m): array
    {
        return ['id' => $m->id, 'number_id' => $m->wa_number_id, 'to' => $m->remote_phone, 'direction' => $m->direction, 'type' => $m->type, 'status' => $m->status, 'wa_message_id' => $m->wa_message_id,
            'created_at' => $m->created_at?->toIso8601String(), 'delivered_at' => $m->delivered_at?->toIso8601String(), 'read_at' => $m->read_at?->toIso8601String()];
    }

    /** @return array<string, mixed> */
    private function contact(Contact $c): array
    {
        return ['id' => $c->id, 'phone' => $c->phone, 'name' => $c->name, 'email' => $c->email, 'company' => $c->company, 'custom_fields' => (object) ($c->custom_fields ?? []),
            'tags' => $c->tags->pluck('name'), 'opted_out' => $c->opted_out_at !== null, 'created_at' => $c->created_at?->toIso8601String()];
    }
}
