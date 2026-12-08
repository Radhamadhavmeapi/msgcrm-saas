<?php

namespace App\Http\Controllers\App\Messaging;

use App\Enums\WorkspaceRole;
use App\Http\Controllers\App\Crm\DealController;
use App\Http\Controllers\App\Crm\PipelineController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\ExportController;
use App\Jobs\SendChatPush;
use App\Jobs\SendCsatThanks;
use App\Models\ChatLabel;
use App\Models\Company;
use App\Models\Contact;
use App\Models\ContactNote;
use App\Models\ContactTask;
use App\Models\Conversation;
use App\Models\ConversationNote;
use App\Models\CustomField;
use App\Models\Deal;
use App\Models\LifecycleStage;
use App\Models\Media;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\Pipeline;
use App\Models\QuickReply;
use App\Models\SavedView;
use App\Models\Sticker;
use App\Models\Tag;
use App\Models\User;
use App\Models\WaNumber;
use App\Services\EngineException;
use App\Services\WhatsAppEngine;
use App\Support\Ai\Ai;
use App\Support\Audit;
use App\Support\Contacts\ContactIdentity;
use App\Support\Crm\Assignment;
use App\Support\Crm\ContactDeals;
use App\Support\Crm\CrmSettings;
use App\Support\Crm\LeadScore;
use App\Support\Inbox\Inbox;
use App\Support\Messaging\Interactive;
use App\Support\Messaging\OutboundPayload;
use App\Support\Messaging\Typing;
use App\Support\Permissions\WorkspacePermissions;
use App\Support\Safety\Safety;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Live Chat: shared inbox for every member. Labels and quick replies are managed by owners/admins;
 * any member can reply, assign, label, note and resolve.
 */
class InboxController extends Controller
{
    public function __construct(private readonly WhatsAppEngine $engine) {}

    public function index(Request $request, CurrentWorkspace $current): Response
    {
        $filters = $request->only(['view', 'status', 'number', 'label', 'q', 'assignee']);
        $filters['numbers'] = $this->numberFilter($request, $current);
        $q = Conversation::query()->with(['contact', 'number', 'assignee', 'labels']);
        $this->filter($q, $filters, $request->user());

        // Ticks for our last message, in one query for the whole page.
        $q->addSelect(['conversations.*', 'last_status' => Message::select('status')->whereColumn('messages.wa_number_id', 'conversations.wa_number_id')
            ->whereColumn('messages.remote_phone', 'conversations.phone')->where('direction', 'out')->latest('id')->limit(1)]);
        // Pinned chats sit on top of the first page (same filters), the rest by last message.
        $pinned = $request->filled('cursor') ? collect() : (clone $q)->whereNotNull('pinned_at')->orderByDesc('pinned_at')->limit(10)->get();
        $conversations = $q->whereNull('pinned_at')->orderByDesc('last_message_at')->orderByDesc('id')->cursorPaginate(40)->withQueryString();
        $active = $request->integer('c') ? Conversation::with(['contact.tags', 'contact.stage', 'number', 'assignee', 'labels'])->find($request->integer('c')) : null;

        return Inertia::render('inbox/index', [
            'conversations' => $conversations->through(fn (Conversation $c) => $c->toCard()),
            'pinned' => $pinned->map(fn (Conversation $c) => $c->toCard())->values(),
            'filters' => $filters,
            'counts' => [
                'mine' => Conversation::where('status', 'open')->where('assigned_to', $request->user()->id)->count(),
                'unassigned' => Conversation::where('status', 'open')->whereNull('assigned_to')->count(),
                'unread' => Conversation::where('unread_count', '>', 0)->count(),
                'open' => Conversation::where('status', 'open')->count(),
            ],
            'active' => $active ? $this->thread($active) : null,
            'numbers' => $this->numberChoices(),
            'labels' => ChatLabel::orderBy('name')->get(['id', 'name', 'color']),
            'members' => $current->get()->users()->orderBy('name')->get(['users.id', 'users.name'])->map->only(['id', 'name']),
            'quickReplies' => QuickReply::with('media')->orderBy('shortcut')->get()->map(fn (QuickReply $r) => ['id' => $r->id, 'shortcut' => $r->shortcut, 'title' => $r->title, 'body' => $r->body, 'media' => $r->media?->toCard()]),
            'templates' => MessageTemplate::orderBy('name')->get(['id', 'name', 'type']),
            'stages' => LifecycleStage::ordered()->map->only(['id', 'name', 'color']),
            'canManage' => $request->user()->can('update', $current->get()),
            'savedViews' => SavedView::forPage('inbox', $request->user()->id),
            'statusCounts' => Conversation::query()->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status'),
            'overdue' => $this->overdueQuery(Conversation::query(), $current)->count(),
            'me' => ['available' => (bool) ($current->get()->users()->whereKey($request->user()->id)->first()?->pivot->available ?? true)],
            'crmSettings' => Arr::only(CrmSettings::for($current->get()), ['sla', 'csat', 'round_robin']),
            'aiReady' => app(Ai::class)->unavailableReason($current->get()) === null,
            'tags' => Tag::orderBy('name')->get(['id', 'name', 'color']),
            'fields' => CustomField::orderBy('sort')->orderBy('id')->get(['id', 'key', 'label', 'type', 'options']),
            'companies' => Company::orderBy('name')->limit(300)->get(['id', 'name']),
            'pipeline' => $this->pipelineFor($request, $current),
        ]);
    }

    /**
     * Live Chat number filter (several numbers or all), remembered per user and workspace: ?numbers=3,5 saves it,
     * ?numbers=all clears it, a plain visit uses the saved one. Numbers deleted since are dropped.
     *
     * @return list<int>
     */
    private function numberFilter(Request $request, CurrentWorkspace $current): array
    {
        $ws = (int) $current->id();
        if ($request->has('numbers')) {
            $raw = (string) $request->query('numbers');
            $ids = $raw === 'all' ? [] : array_values(array_unique(array_filter(array_map('intval', explode(',', $raw)))));
            ContactDeals::setPref($request->user(), $ws, 'inbox_numbers', $ids);
        } else {
            $ids = (array) ContactDeals::pref($request->user(), $ws, 'inbox_numbers', []);
        }

        return $ids === [] ? [] : WaNumber::whereIn('id', $ids)->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
    }

    /** Numbers for the filter and badges, with the number of unread chats on each. */
    private function numberChoices(): array
    {
        $unread = Conversation::where('unread_count', '>', 0)->selectRaw('wa_number_id, count(*) as c')->groupBy('wa_number_id')->pluck('c', 'wa_number_id');

        return WaNumber::orderBy('id')->get()->map(fn (WaNumber $n) => [...$n->badge(), 'name' => $n->name, 'status' => $n->status, 'unread' => (int) ($unread[$n->id] ?? 0)])->values()->all();
    }

    /** Default pipeline stages for "create deal / move stage" in the chat panel (when the plan and role allow). */
    private function pipelineFor(Request $request, CurrentWorkspace $current): ?array
    {
        $ws = $current->get();
        if (! $ws->hasFeature('crm_pipeline') || ! WorkspacePermissions::can($request->user(), $ws, 'pipeline')) {
            return null;
        }
        $p = Pipeline::ensureDefault()->load('stages');

        return ['id' => $p->id, 'stages' => $p->stages->map->only(['id', 'name', 'color', 'probability', 'type']), 'currency' => CrmSettings::get($ws, 'currency'), 'sources' => PipelineController::SOURCES];
    }

    /** Chat transcript as PDF (default) or TXT; very long chats are built in the background. */
    public function transcript(Request $request, int $conversation): \Symfony\Component\HttpFoundation\Response
    {
        $c = Conversation::findOrFail($conversation);
        Audit::log('conversation.exported', $c, ['format' => $request->query('format', 'pdf')]);

        return ExportController::respond($request, 'transcript', ['conversation_id' => $c->id]);
    }

    /** Older messages (infinite scroll). */
    public function messages(Request $request, int $conversation): JsonResponse
    {
        $c = Conversation::findOrFail($conversation);
        $before = $request->integer('before');
        $rows = $c->messages()->whereNull('hidden_at')->when($before, fn ($q) => $q->where('id', '<', $before))->latest('id')->limit(50)->get();

        return response()->json(['data' => $rows->reverse()->values()->map(fn (Message $m) => Inbox::messageCard($m)), 'more' => $rows->count() === 50]);
    }

    public function send(Request $request, CurrentWorkspace $current, int $conversation): RedirectResponse|JsonResponse
    {
        $c = Conversation::with(['contact', 'number'])->findOrFail($conversation);
        $data = $request->validate([
            'text' => ['nullable', 'string', 'max:4096'],
            'media_id' => ['nullable', 'integer'],
            'voice' => ['nullable', 'boolean'], // recorded in Live Chat: send as a voice note when it is Ogg/Opus
            'sticker_id' => ['nullable', 'integer'],
            'template_id' => ['nullable', 'integer'],
            'reply_to' => ['nullable', 'integer'],
            // Composer → Interactive: buttons (≤ 3), list, or CTA (URL / copy code). Experimental on QR-connected numbers.
            'location' => ['nullable', 'array'],
            'location.lat' => ['required_with:location', 'numeric', 'between:-90,90'],
            'location.lng' => ['required_with:location', 'numeric', 'between:-180,180'],
            'location.name' => ['nullable', 'string', 'max:200'],
            'location.address' => ['nullable', 'string', 'max:300'],
            'contact_card' => ['nullable', 'array'],
            'contact_card.name' => ['required_with:contact_card', 'string', 'max:100'],
            'contact_card.phone' => ['required_with:contact_card', 'string', 'regex:/^\+?[\d\s\-()]{8,20}$/'],
            'interactive' => ['nullable', 'array'],
            'interactive.kind' => ['required_with:interactive', Rule::in(Interactive::TYPES)],
            'interactive.body' => ['required_with:interactive', 'string', 'max:1024'],
            'confirm_sensitive' => ['nullable', 'boolean'],
            'dont_ask_30d' => ['nullable', 'boolean'],
        ]);
        // Settings → Safety: payment / OTP details need a confirmation first ("is this the right customer?").
        // Owner/Admin may tick "Don't ask again for 30 days"; Agents (and everyone else) always confirm.
        $ws = $current->get();
        $role = $request->user()->roleIn($ws);
        $canSnooze = in_array($role, [WorkspaceRole::Owner, WorkspaceRole::Admin], true);
        $pivot = fn () => DB::table('workspace_user')->where('workspace_id', $ws->id)->where('user_id', $request->user()->id);
        if ($canSnooze && $request->boolean('confirm_sensitive') && $request->boolean('dont_ask_30d')) {
            $pivot()->update(['sensitive_confirm_until' => now()->addDays(30)]);
        }
        $snoozed = $canSnooze && ($until = $pivot()->value('sensitive_confirm_until')) && now()->lt($until);
        if (! $request->boolean('confirm_sensitive') && ! $snoozed && Safety::on($ws, 'agent_prompt') && ($kind = Safety::sensitiveOutgoing($data['text'] ?? null))) {
            return response()->json(['message' => __('You are sending payment/OTP details – confirm this is the right customer.'), 'errors' => ['sensitive' => [__('You are sending payment/OTP details – confirm this is the right customer.')]], 'sensitive' => $kind, 'can_snooze' => $canSnooze], 422);
        }
        $interactive = null;
        if (! empty($data['interactive'])) {
            $kind = $data['interactive']['kind'];
            $rules = collect(Interactive::rules($kind))->mapWithKeys(fn ($r, $k) => ['interactive.'.$k => array_map(fn ($x) => is_string($x) ? preg_replace('/^required_if:/', 'required_if:interactive.', $x) : $x, $r)])->all();
            $extra = $request->validate($rules)['interactive'] ?? [];
            $interactive = Interactive::payload($kind, trim($data['interactive']['body']), Interactive::normalise($kind, $extra));
        }

        if ($c->contact?->opted_out_at) {
            throw ValidationException::withMessages(['text' => __('This contact opted out. Opt them back in from their profile only if they asked you to.')]);
        }
        if (! $c->number || $c->number->status !== 'connected') {
            throw ValidationException::withMessages(['text' => __('This number is not connected. Reconnect it to reply.')]);
        }

        $payload = match (true) {
            $interactive !== null => $interactive,
            ! empty($data['sticker_id']) => OutboundPayload::sticker(($sticker = Sticker::with('media')->findOrFail($data['sticker_id']))->media ?? abort(404)),
            ! empty($data['location']) => ['type' => 'location', 'location' => ['lat' => (float) $data['location']['lat'], 'lng' => (float) $data['location']['lng'], 'name' => $data['location']['name'] ?? null, 'address' => $data['location']['address'] ?? null]],
            ! empty($data['contact_card']) => ['type' => 'contact', 'contact' => ['name' => $data['contact_card']['name'], 'phone' => preg_replace('/\D/', '', $data['contact_card']['phone'])]],
            ! empty($data['template_id']) => OutboundPayload::fromTemplate(MessageTemplate::with('media')->findOrFail($data['template_id']), $c->contact),
            filled($data['text'] ?? null) || ! empty($data['media_id']) => OutboundPayload::voice(OutboundPayload::text((string) ($data['text'] ?? ''), $c->contact, ! empty($data['media_id']) ? Media::findOrFail($data['media_id']) : null), ! empty($data['voice'])),
            default => throw ValidationException::withMessages(['text' => __('Write a message.')]),
        };

        $quote = ! empty($data['reply_to']) ? $c->messages()->whereKey($data['reply_to'])->first() : null;
        if ($quote?->wa_message_id) {
            $payload['quote'] = ['id' => $quote->wa_message_id, 'from_me' => $quote->direction === 'out', 'text' => mb_substr((string) $quote->body, 0, 1000)];
        }

        try {
            $waId = $this->engine->send($c->number, $c->phone, $payload, human: true);
        } catch (EngineException $e) {
            throw ValidationException::withMessages(['text' => $e->getCode() === 409 ? __('This number is not connected. Reconnect it to reply.') : __('WhatsApp did not accept the message (:reason).', ['reason' => $e->getMessage()])]);
        }

        $response = $c->awaiting_since ? (int) $c->awaiting_since->diffInSeconds(now()) : null;
        $message = Message::create([
            'wa_number_id' => $c->wa_number_id,
            'contact_id' => $c->contact_id,
            'direction' => 'out',
            'type' => $payload['type'],
            'body' => mb_substr(OutboundPayload::summary($payload), 0, 4096),
            'media_id' => isset($sticker) ? $sticker->media_id : (! empty($data['media_id']) ? (int) $data['media_id'] : null),
            'wa_message_id' => $waId,
            'remote_phone' => $c->phone,
            'status' => 'sent',
            'source' => 'inbox',
            'sent_by' => $request->user()->id,
            'reply_to_message_id' => $quote?->id,
            'meta' => match ($payload['type']) {
                'location' => array_filter($payload['location'], fn ($v) => $v !== null),
                'contact' => $payload['contact'],
                default => null,
            },
            'response_seconds' => $response,
            'sent_at' => now(),
        ]);
        if ($c->opened_at && ! $c->first_response_at) {
            $c->forceFill(['first_response_at' => now(), 'first_response_seconds' => max(0, (int) $c->opened_at->diffInSeconds(now()))]);
        }
        $c->forceFill([
            'awaiting_since' => null,
            'unread_count' => 0,
            'assigned_to' => $c->assigned_to ?? $request->user()->id, // replying claims an unassigned chat
            'status' => 'open',
        ])->save();
        Inbox::outgoing($message);
        if (isset($sticker)) {
            $sticker->forceFill(['use_count' => $sticker->use_count + 1, 'last_used_at' => now()])->save(); // "Recent" in the tray
        }
        Cache::forget('agent-typing:'.$c->id); // WhatsApp ends "typing…" when the message lands

        return $request->wantsJson() ? response()->json(['message' => Inbox::messageCard($message)]) : back();
    }

    /** Agent opened the chat: clear unread and send blue ticks (best effort). */
    /**
     * Agent opened the chat: clear unread, send blue ticks (Settings → WhatsApp, default on) and ask WhatsApp for the
     * contact's online / typing presence (shown in the chat header when they share it). Returns the last known presence.
     */
    public function read(CurrentWorkspace $current, int $conversation): JsonResponse
    {
        $c = Conversation::with('number')->findOrFail($conversation);
        $connected = $c->number?->status === 'connected';

        if ($c->unread_count > 0) {
            $ids = $c->messages()->where('direction', 'in')->latest('id')->limit(min(50, $c->unread_count))->pluck('wa_message_id')->filter()->values()->all();
            $c->forceFill(['unread_count' => 0])->save();

            try {
                $connected && $ids && Typing::enabled($current->get(), 'read_receipts') && $this->engine->markRead($c->number, $c->phone, $ids);
            } catch (Throwable) {
            }
            Inbox::push($c);
        }

        if ($connected && Cache::add('presence-sub:'.$c->id, 1, 60)) {
            try {
                $this->engine->presence($c->number, $c->phone, 'subscribe');
            } catch (Throwable) {
            }
        }

        return response()->json(['ok' => true, 'presence' => Cache::get('presence:'.$c->id)]);
    }

    /** React to a message (WhatsApp shows it to the customer); an empty emoji removes our reaction. */
    public function react(Request $request, int $conversation, int $message): JsonResponse
    {
        [$c, $m] = $this->messageIn($conversation, $message);
        $emoji = (string) ($request->validate(['emoji' => ['nullable', 'string', 'max:16']])['emoji'] ?? '');
        if (! $m->wa_message_id || $c->number?->status !== 'connected') {
            throw ValidationException::withMessages(['emoji' => __('This number is not connected. Reconnect it to reply.')]);
        }
        try {
            $this->engine->send($c->number, $c->phone, ['type' => 'reaction', 'reaction' => ['id' => $m->wa_message_id, 'from_me' => $m->direction === 'out', 'emoji' => $emoji]], human: true);
        } catch (EngineException $e) {
            throw ValidationException::withMessages(['emoji' => __('WhatsApp did not accept the message (:reason).', ['reason' => $e->getMessage()])]);
        }
        $m->forceFill(['reactions' => array_filter([...($m->reactions ?? []), 'me' => $emoji !== '' ? $emoji : null]) ?: null])->save();
        Inbox::push($c, $m);

        return response()->json(['message' => Inbox::messageCard($m)]);
    }

    /** Star / unstar a message (for the team, in this workspace). */
    public function star(int $conversation, int $message): JsonResponse
    {
        [, $m] = $this->messageIn($conversation, $message);
        $m->forceFill(['starred_at' => $m->starred_at ? null : now()])->save();

        return response()->json(['message' => Inbox::messageCard($m)]);
    }

    /** "Delete for me": hide the message in Live Chat (the customer still has it; exports keep it). */
    public function hide(int $conversation, int $message): JsonResponse
    {
        [, $m] = $this->messageIn($conversation, $message);
        $m->forceFill(['hidden_at' => now()])->save();
        Audit::log('inbox.message_hidden', $m, ['conversation_id' => $conversation]);

        return response()->json(['ok' => true]);
    }

    /** Forward a message's text / media to up to 5 other chats (each one a normal reply from that chat's number). */
    public function forward(Request $request, int $conversation, int $message): JsonResponse
    {
        [, $m] = $this->messageIn($conversation, $message);
        $data = $request->validate(['to' => ['required', 'array', 'min:1', 'max:5'], 'to.*' => ['integer']]);
        $media = $m->media;
        $caption = $m->body && $m->body !== '['.$m->type.']' ? $m->body : null;
        $payload = $media ? OutboundPayload::forMedia($media, $caption) : ['type' => 'text', 'text' => (string) $m->body];
        if (! $media && trim((string) $m->body) === '') {
            throw ValidationException::withMessages(['to' => __('Nothing to forward.')]);
        }
        $sent = 0;
        $errors = [];
        foreach (Conversation::with(['contact', 'number'])->whereKey($data['to'])->get() as $target) {
            $who = $target->contact?->name ?: $target->name ?: '+'.$target->phone;
            if ($target->contact?->opted_out_at || $target->number?->status !== 'connected') {
                $errors[] = $who.': '.__('not possible (opted out or number not connected)');

                continue;
            }
            try {
                $waId = $this->engine->send($target->number, $target->phone, $payload, human: true);
            } catch (EngineException $e) {
                $errors[] = $who.': '.$e->getMessage();

                continue;
            }
            $out = Message::create(['wa_number_id' => $target->wa_number_id, 'contact_id' => $target->contact_id, 'direction' => 'out', 'type' => $payload['type'],
                'body' => mb_substr(OutboundPayload::summary($payload), 0, 4096), 'media_id' => $media?->id, 'wa_message_id' => $waId, 'remote_phone' => $target->phone,
                'status' => 'sent', 'source' => 'inbox', 'sent_by' => $request->user()->id, 'sent_at' => now()]);
            Inbox::outgoing($out);
            $sent++;
        }

        return response()->json(['sent' => $sent, 'errors' => $errors], $sent > 0 || $errors === [] ? 200 : 422);
    }

    /** @return array{0: Conversation, 1: Message} */
    private function messageIn(int $conversation, int $message): array
    {
        $c = Conversation::with('number')->findOrFail($conversation);
        $m = Message::where('wa_number_id', $c->wa_number_id)->where('remote_phone', $c->phone)->whereKey($message)->firstOrFail();

        return [$c, $m];
    }

    /**
     * The agent is typing (or stopped): "typing…" on the customer's phone. At most one update per chat every 4 s
     * (Typing::AGENT_THROTTLE_SECONDS); the browser sends "paused" after 6 s idle. Off: Settings → WhatsApp.
     */
    public function typing(Request $request, CurrentWorkspace $current, int $conversation): JsonResponse
    {
        $c = Conversation::with('number')->findOrFail($conversation);
        $state = $request->input('state') === 'paused' ? 'paused' : 'composing';
        if ($c->number?->status !== 'connected' || ! Typing::enabled($current->get(), 'typing_agents')) {
            return response()->json(['ok' => true, 'sent' => false]);
        }
        $key = 'agent-typing:'.$c->id;
        $send = $state === 'paused' ? Cache::pull($key) !== null : Cache::add($key, 1, Typing::AGENT_THROTTLE_SECONDS);
        if ($send) {
            try {
                $this->engine->presence($c->number, $c->phone, $state);
            } catch (Throwable) {
            }
        }

        return response()->json(['ok' => true, 'sent' => $send]);
    }

    public function update(Request $request, CurrentWorkspace $current, int $conversation): RedirectResponse|JsonResponse
    {
        $c = Conversation::findOrFail($conversation);
        $data = $request->validate([
            'assigned_to' => ['sometimes', 'nullable', 'integer'],
            'note' => ['sometimes', 'nullable', 'string', 'max:500'], // transfer note
            'status' => ['sometimes', Rule::in(Conversation::STATUSES)],
            'snoozed_until' => ['required_if:status,snoozed', 'nullable', 'date', 'after:now'],
            'starred' => ['sometimes', 'boolean'],
            'pinned' => ['sometimes', 'boolean'],
            'muted' => ['sometimes', 'nullable', Rule::in(['8h', '1w', 'always'])], // null = unmute
            'labels' => ['sometimes', 'array'],
            'labels.*' => ['integer'],
        ]);

        if (array_key_exists('assigned_to', $data)) {
            abort_if($data['assigned_to'] && ! $current->get()->users()->whereKey($data['assigned_to'])->exists(), 422);
            $from = $c->assigned_to;
            $c->forceFill(['assigned_to' => $data['assigned_to'], 'assigned_at' => $data['assigned_to'] ? now() : null]);
            Audit::log('conversation.assigned', $c, ['to' => $data['assigned_to'], 'from' => $from]);
            if ($data['assigned_to'] && $data['assigned_to'] !== $request->user()->id) {
                $note = trim((string) ($data['note'] ?? ''));
                $note !== '' && ConversationNote::create(['conversation_id' => $c->id, 'user_id' => $request->user()->id, 'body' => __('Transferred: :note', ['note' => $note])]);
                SendChatPush::dispatch($c->id, 'mention', __(':name transferred a chat to you', ['name' => $request->user()->name]).($note !== '' ? ': '.$note : ''), [(int) $data['assigned_to']], $request->user()->id);
            }
        }
        if (isset($data['status'])) {
            $this->applyStatus($c, $data['status'], $data['snoozed_until'] ?? null, $request->user(), $current);
        }
        if (array_key_exists('pinned', $data)) {
            $c->pinned_at = $data['pinned'] ? now() : null;
        }
        if (array_key_exists('muted', $data)) {
            $c->muted_until = match ($data['muted']) {
                '8h' => now()->addHours(8), '1w' => now()->addWeek(), 'always' => now()->addYears(50), default => null,
            };
        }
        if (array_key_exists('starred', $data)) {
            $c->starred = $data['starred'];
        }
        $c->save();
        if (isset($data['labels'])) {
            $c->labels()->sync(ChatLabel::whereIn('id', $data['labels'])->pluck('id'));
        }
        Inbox::push($c->fresh());

        return $request->wantsJson() ? response()->json(['conversation' => [...$c->fresh(['number', 'contact', 'assignee', 'labels'])->toCard(), 'number_status' => $c->number?->status]]) : back();
    }

    /** open / pending (waiting on the customer) / snoozed (until a time) / resolved (+ CSAT question). */
    private function applyStatus(Conversation $c, string $status, ?string $until, User $user, CurrentWorkspace $current): void
    {
        $was = $c->status;
        match ($status) {
            'resolved' => $c->forceFill(['status' => 'resolved', 'resolved_at' => now(), 'resolved_by' => $user->id, 'unread_count' => 0, 'snoozed_until' => null,
                'resolution_seconds' => $c->opened_at ? max(0, (int) $c->opened_at->diffInSeconds(now())) : null]),
            'snoozed' => $c->forceFill(['status' => 'snoozed', 'snoozed_until' => Carbon::parse($until, $current->get()->timezone ?: 'Asia/Kolkata')->utc()]),
            'pending' => $c->forceFill(['status' => 'pending', 'snoozed_until' => null]),
            default => $c->forceFill(['status' => 'open', 'resolved_at' => null, 'resolved_by' => null, 'snoozed_until' => null, 'opened_at' => $was === 'resolved' ? now() : ($c->opened_at ?? now())]),
        };
        Audit::log('conversation.'.($status === 'open' ? 'reopened' : $status), $c);

        if ($status === 'resolved' && $was !== 'resolved' && CrmSettings::get($current->get(), 'csat.enabled') && ! $c->csat_requested_at
            && $c->messages()->where('direction', 'in')->exists()) {
            $c->forceFill(['csat_requested_at' => now(), 'csat_score' => null, 'csat_at' => null]);
            SendCsatThanks::dispatch($c->id, 'ask')->afterCommit();
        }
    }

    /** Bulk: assign, resolve / reopen / pending, label, star. */
    public function bulk(Request $request, CurrentWorkspace $current): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:200'], 'ids.*' => ['integer'],
            'action' => ['required', Rule::in(['assign', 'status', 'label', 'unlabel', 'star', 'unstar'])],
            'value' => ['nullable'],
        ]);
        $data['value'] ??= null;
        if ($data['action'] === 'assign' && $data['value']) {
            abort_unless($current->get()->users()->whereKey((int) $data['value'])->exists(), 422);
        }
        $rows = Conversation::whereIn('id', $data['ids'])->get();
        foreach ($rows as $c) {
            match ($data['action']) {
                'assign' => $c->forceFill(['assigned_to' => $data['value'] ? (int) $data['value'] : null, 'assigned_at' => now()])->save(),
                'status' => in_array($data['value'], ['open', 'pending', 'resolved'], true) && tap($c, fn () => $this->applyStatus($c, $data['value'], null, $request->user(), $current))->save(),
                'label' => ChatLabel::whereKey((int) $data['value'])->exists() && $c->labels()->syncWithoutDetaching([(int) $data['value']]),
                'unlabel' => $c->labels()->detach((int) $data['value']),
                'star', 'unstar' => $c->forceFill(['starred' => $data['action'] === 'star'])->save(),
            };
            Inbox::push($c->fresh());
        }
        Audit::log('conversation.bulk_'.$data['action'], null, ['count' => $rows->count(), 'value' => $data['value'] ?? null]);

        return back()->with('success', trans_choice(':count chat updated.|:count chats updated.', $rows->count(), ['count' => $rows->count()]));
    }

    /** My availability for round-robin assignment (and the team list). */
    public function availability(Request $request, CurrentWorkspace $current): RedirectResponse
    {
        $data = $request->validate(['available' => ['required', 'boolean']]);
        $current->get()->users()->updateExistingPivot($request->user()->id, ['available' => $data['available']]);

        return back();
    }

    /** Working hours of a member (self, or anyone for owners/admins). null = always available. */
    public function hours(Request $request, CurrentWorkspace $current, int $user): RedirectResponse
    {
        abort_unless($user === $request->user()->id || $request->user()->can('update', $current->get()), 403);
        abort_unless($current->get()->users()->whereKey($user)->exists(), 404);
        $data = $request->validate(['hours' => ['nullable', 'array'], 'hours.*' => ['nullable', 'array', 'size:2'], 'hours.*.*' => ['nullable', 'date_format:H:i']]);
        $hours = collect($data['hours'] ?? [])->only(Assignment::DAYS)->filter(fn ($h) => is_array($h) && $h[0] && $h[1] && $h[0] < $h[1])->all();
        $current->get()->users()->updateExistingPivot($user, ['working_hours' => $data['hours'] === null ? null : json_encode($hours)]);

        return back()->with('success', __('Working hours saved.'));
    }

    /** Live Chat service settings: SLA targets, CSAT survey, round robin (owners/admins). */
    public function settings(Request $request, CurrentWorkspace $current): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $rules = Arr::only(CrmSettings::rules(), ['sla.first_response_minutes', 'sla.resolution_hours', 'csat.enabled', 'csat.message', 'csat.thanks', 'round_robin.enabled']);
        $data = $request->validate($rules);
        $ws = $current->get();
        $ws->forceFill(['crm_settings' => array_replace_recursive($ws->crm_settings ?? [], $data)])->save();
        Audit::log('crm.settings_updated', $ws, ['keys' => array_keys(Arr::dot($data))], workspaceId: $ws->id);

        return back()->with('success', __('Live Chat settings saved.'));
    }

    /** AI: suggest a reply from the conversation (and the knowledge base when set up). */
    public function aiSuggest(CurrentWorkspace $current, Ai $ai, int $conversation): JsonResponse
    {
        $c = Conversation::with('contact')->findOrFail($conversation);
        if ($why = $ai->unavailableReason($current->get())) {
            return response()->json(['message' => $why], 422);
        }
        $history = $c->messages()->latest('id')->limit(14)->get()->reverse()->values();
        $last = $history->where('direction', 'in')->last();
        $context = $last ? collect($ai->retrieve($current->get(), (string) $last->body, 3))->join("\n---\n") : '';
        $system = 'You help a support/sales agent of "'.$current->get()->name.'" reply on WhatsApp. Write ONE short, friendly reply in the customer\'s language (Hinglish if they use it). '
            .'No greetings like "Dear customer". Never invent prices, dates or policies that are not in the knowledge below; if unsure, ask a clarifying question.'
            .($context ? "\n\nKnowledge:\n".$context : '');
        $messages = $history->map(fn (Message $m) => ['role' => $m->direction === 'in' ? 'user' : 'assistant', 'content' => (string) ($m->body ?: '['.$m->type.']')])->values()->all();
        if (! $messages || end($messages)['role'] !== 'user') {
            $messages[] = ['role' => 'user', 'content' => '(Suggest the agent\'s next message.)'];
        }
        try {
            return response()->json(['text' => trim($ai->complete($current->get(), $system, $messages, 'inbox_suggest', 400))]);
        } catch (Throwable $e) {
            return response()->json(['message' => __('AI could not answer right now.')], 422);
        }
    }

    /** AI: translate one message (incoming or a draft) into the agent's language or a chosen one. */
    public function translate(Request $request, CurrentWorkspace $current, Ai $ai, int $conversation): JsonResponse
    {
        $c = Conversation::findOrFail($conversation);
        $data = $request->validate(['message_id' => ['nullable', 'integer'], 'text' => ['nullable', 'string', 'max:4000'], 'language' => ['nullable', 'string', 'max:40']]);
        $text = ! empty($data['message_id']) ? (string) $c->messages()->whereKey($data['message_id'])->value('body') : (string) ($data['text'] ?? '');
        if ($text === '') {
            return response()->json(['message' => __('Nothing to translate.')], 422);
        }
        if ($why = $ai->unavailableReason($current->get())) {
            return response()->json(['message' => $why], 422);
        }
        $language = $data['language'] ?: ($request->user()->locale === 'hi' ? 'Hindi' : 'English');
        try {
            return response()->json(['text' => trim($ai->assist($current->get(), 'translate', $text, $language)), 'language' => $language]);
        } catch (Throwable) {
            return response()->json(['message' => __('AI could not answer right now.')], 422);
        }
    }

    /** Open chats with unread messages (tab title / favicon badge). */
    public function unread(): JsonResponse
    {
        return response()->json(['unread' => Conversation::where('status', 'open')->where('unread_count', '>', 0)->count()]);
    }

    public function note(Request $request, CurrentWorkspace $current, int $conversation): RedirectResponse
    {
        $c = Conversation::findOrFail($conversation);
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);
        ConversationNote::create(['conversation_id' => $c->id, 'user_id' => $request->user()->id, 'body' => $data['body']]);

        // @mentions ("@Diya" or "@Diya Patel") alert those members, whatever their alert scope.
        $mentioned = $current->get()->users()->get()->filter(function (User $u) use ($data) {
            $first = strtok($u->name, ' ');

            return preg_match('/@'.preg_quote($u->name, '/').'\b/iu', $data['body']) || ($first && preg_match('/@'.preg_quote($first, '/').'\b/iu', $data['body']));
        })->pluck('id')->reject(fn ($id) => $id === $request->user()->id)->values()->all();
        if ($mentioned) {
            SendChatPush::dispatch($c->id, 'mention', $request->user()->name.': '.$data['body'], $mentioned, $request->user()->id);
        }

        return back();
    }

    /** The chat with a contact as JSON (chat drawer on the pipeline board, contact page): opened if needed. */
    /**
     * The chat with a contact for chat drawers and the deal drawer's Chat tab: conversation (status, assignee),
     * last 50 messages, and with ?composer=1 the reply-box lookups (quick replies, templates, members). Replies go
     * through the normal Live Chat send endpoint, on the conversation's own number.
     */
    public function forContact(Request $request, CurrentWorkspace $current, int $contact): JsonResponse
    {
        $row = Contact::visible()->findOrFail($contact);
        $c = Conversation::where('contact_id', $row->id)->orWhere('phone', $row->phone)->with(['number', 'contact'])->latest('last_message_at')->first();
        if (! $c) {
            $number = WaNumber::where('status', 'connected')->orderBy('id')->first() ?? WaNumber::orderBy('id')->first();
            abort_unless($number, 422, __('Connect a WhatsApp number first.'));
            $c = Conversation::create(['wa_number_id' => $number->id, 'phone' => $row->phone, 'contact_id' => $row->id, 'name' => $row->name, 'status' => 'open', 'last_message_at' => now()]);
            $c->load(['number', 'contact']);
        }
        $messages = $c->messages()->whereNull('hidden_at')->with(['media', 'sender:id,name'])->latest('id')->limit(50)->get()->reverse()->values();

        return response()->json([
            'conversation' => [...$c->toCard(), 'number_status' => $c->number?->status],
            'messages' => $messages->map(fn (Message $m) => Inbox::messageCard($m)),
            'opted_out' => $row->opted_out_at !== null,
            ...($request->boolean('composer') ? [
                'quick_replies' => QuickReply::with('media')->orderBy('shortcut')->get()->map(fn (QuickReply $r) => ['id' => $r->id, 'shortcut' => $r->shortcut, 'title' => $r->title, 'body' => $r->body, 'media' => $r->media?->toCard()]),
                'templates' => MessageTemplate::orderBy('name')->get(['id', 'name', 'type']),
                'members' => $current->get()->users()->orderBy('name')->get(['users.id', 'users.name'])->map->only(['id', 'name']),
            ] : []),
        ]);
    }

    /** Start a chat with a contact (from their profile). */
    public function start(Request $request, int $contact): RedirectResponse
    {
        $row = Contact::visible()->findOrFail($contact);
        $number = WaNumber::where('status', 'connected')->orderBy('id')->first() ?? WaNumber::orderBy('id')->first();
        abort_unless($number, 422, __('Connect a WhatsApp number first.'));

        $c = Conversation::firstOrCreate(['wa_number_id' => $number->id, 'phone' => $row->phone], ['contact_id' => $row->id, 'name' => $row->name, 'status' => 'open', 'last_message_at' => now()]);

        return redirect()->route('inbox', ['c' => $c->id]);
    }

    public function storeLabel(Request $request, CurrentWorkspace $current): RedirectResponse
    {
        $this->authorize('update', $current->get());
        ChatLabel::create($request->validate([
            'name' => ['required', 'string', 'max:40', Rule::unique('chat_labels', 'name')->where('workspace_id', $current->id())],
            'color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ]));

        return back();
    }

    public function destroyLabel(CurrentWorkspace $current, int $label): RedirectResponse
    {
        $this->authorize('update', $current->get());
        ChatLabel::findOrFail($label)->delete();

        return back();
    }

    public function storeQuickReply(Request $request, CurrentWorkspace $current): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $data = $request->validate([
            'shortcut' => ['required', 'string', 'max:30', 'regex:/^[a-z0-9_-]+$/', Rule::unique('quick_replies', 'shortcut')->where('workspace_id', $current->id())->ignore($request->integer('id') ?: null)],
            'title' => ['required', 'string', 'max:80'],
            'body' => ['required', 'string', 'max:4096'],
            'media_id' => ['nullable', 'integer'],
            'id' => ['nullable', 'integer'],
        ]);
        $data['media_id'] = ! empty($data['media_id']) ? Media::findOrFail($data['media_id'])->id : null;
        $row = ! empty($data['id']) ? QuickReply::findOrFail($data['id']) : new QuickReply;
        $row->fill(collect($data)->except('id')->all())->save();

        return back()->with('success', __('Quick reply saved.'));
    }

    public function destroyQuickReply(CurrentWorkspace $current, int $reply): RedirectResponse
    {
        $this->authorize('update', $current->get());
        QuickReply::findOrFail($reply)->delete();

        return back();
    }

    /** Agent performance (last 30 days). */
    public function stats(Request $request, CurrentWorkspace $current): Response
    {
        $since = now()->subDays(30);
        $members = $current->get()->users()->orderBy('name')->get(['users.id', 'users.name', 'workspace_user.available', 'workspace_user.working_hours']);
        $sent = Message::where('source', 'inbox')->where('created_at', '>=', $since)->whereNotNull('sent_by')
            ->selectRaw('sent_by, count(*) as sent, avg(response_seconds) as avg_response, count(response_seconds) as responses')->groupBy('sent_by')->get()->keyBy('sent_by');
        $resolved = Conversation::where('resolved_at', '>=', $since)->whereNotNull('resolved_by')->selectRaw('resolved_by, count(*) as c')->groupBy('resolved_by')->pluck('c', 'resolved_by');
        $open = Conversation::where('status', 'open')->whereNotNull('assigned_to')->selectRaw('assigned_to, count(*) as c')->groupBy('assigned_to')->pluck('c', 'assigned_to');
        $sla = CrmSettings::get($current->get(), 'sla');
        $perf = Conversation::where('resolved_at', '>=', $since)->whereNotNull('resolved_by')
            ->selectRaw('resolved_by, avg(first_response_seconds) as frt, avg(resolution_seconds) as res, avg(csat_score) as csat, count(csat_score) as ratings,
                sum(case when first_response_seconds is not null and first_response_seconds <= ? then 1 else 0 end) as frt_ok, count(first_response_seconds) as frt_n', [(int) $sla['first_response_minutes'] * 60])
            ->groupBy('resolved_by')->get()->keyBy('resolved_by');
        $handled = Message::where('source', 'inbox')->where('created_at', '>=', $since)->whereNotNull('sent_by')->selectRaw('sent_by, count(distinct remote_phone) as c')->groupBy('sent_by')->pluck('c', 'sent_by');

        return Inertia::render('inbox/stats', [
            'agents' => $members->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'sent' => (int) ($sent[$u->id]->sent ?? 0),
                'avg_response' => isset($sent[$u->id]) && $sent[$u->id]->responses > 0 ? (int) round((float) $sent[$u->id]->avg_response) : null,
                'resolved' => (int) ($resolved[$u->id] ?? 0),
                'open' => (int) ($open[$u->id] ?? 0),
                'handled' => (int) ($handled[$u->id] ?? 0),
                'frt' => isset($perf[$u->id]) && $perf[$u->id]->frt !== null ? (int) round((float) $perf[$u->id]->frt) : null,
                'resolution' => isset($perf[$u->id]) && $perf[$u->id]->res !== null ? (int) round((float) $perf[$u->id]->res) : null,
                'csat' => isset($perf[$u->id]) && $perf[$u->id]->ratings > 0 ? round((float) $perf[$u->id]->csat, 1) : null,
                'ratings' => (int) ($perf[$u->id]->ratings ?? 0),
                'sla_pct' => isset($perf[$u->id]) && $perf[$u->id]->frt_n > 0 ? (int) round($perf[$u->id]->frt_ok / $perf[$u->id]->frt_n * 100) : null,
                'available' => (bool) ($u->pivot->available ?? true),
                'working_hours' => Assignment::hours($u->pivot->working_hours ?? null),
            ]),
            'totals' => [
                'conversations' => Conversation::where('last_message_at', '>=', $since)->count(),
                'waiting' => Conversation::where('status', 'open')->whereNotNull('awaiting_since')->count(),
                'avg_response' => ($avg = Message::where('source', 'inbox')->where('created_at', '>=', $since)->avg('response_seconds')) ? (int) round((float) $avg) : null,
                'resolved' => Conversation::where('resolved_at', '>=', $since)->count(),
                'frt' => ($v = Conversation::where('resolved_at', '>=', $since)->avg('first_response_seconds')) ? (int) round((float) $v) : null,
                'resolution' => ($v = Conversation::where('resolved_at', '>=', $since)->avg('resolution_seconds')) ? (int) round((float) $v) : null,
                'csat' => ($v = Conversation::where('csat_at', '>=', $since)->avg('csat_score')) ? round((float) $v, 1) : null,
                'ratings' => Conversation::where('csat_at', '>=', $since)->count(),
                'csat_dist' => Conversation::where('csat_at', '>=', $since)->selectRaw('csat_score as s, count(*) as c')->groupBy('csat_score')->pluck('c', 's'),
                'overdue' => $this->overdueQuery(Conversation::query(), $current)->count(),
            ],
            'crmSettings' => Arr::only(CrmSettings::for($current->get()), ['sla', 'csat', 'round_robin']),
            'meId' => $request->user()->id,
            'labels' => ChatLabel::orderBy('name')->get(['id', 'name', 'color']),
            'quickReplies' => QuickReply::with('media')->orderBy('shortcut')->get()->map(fn (QuickReply $r) => ['id' => $r->id, 'shortcut' => $r->shortcut, 'title' => $r->title, 'body' => $r->body, 'media' => $r->media?->toCard()]),
            'canManage' => $request->user()->can('update', $current->get()),
        ]);
    }

    /** @return array<string, mixed> */
    private function thread(Conversation $c): array
    {
        $messages = $c->messages()->whereNull('hidden_at')->with(['media', 'sender:id,name'])->latest('id')->limit(50)->get()->reverse()->values();
        $contact = $c->contact;

        ContactIdentity::queue($c, profile: true);

        return [
            ...$c->toCard(),
            'messages' => $messages->map(fn (Message $m) => Inbox::messageCard($m)),
            'more' => $c->messages()->whereNull('hidden_at')->count() > 50,
            'notes' => $c->notes()->with('user:id,name')->latest()->limit(50)->get()->map(fn (ConversationNote $n) => ['id' => $n->id, 'body' => $n->body, 'user' => $n->user?->name, 'created_at' => $n->created_at->toIso8601String()]),
            'number_status' => $c->number?->status,
            'safety' => Safety::card($contact, $c),
            // The same person on the workspace's other numbers ("Also chatting on").
            'other_chats' => Conversation::with('number')->whereKeyNot($c->id)->where('wa_number_id', '!=', $c->wa_number_id)
                ->where(fn ($w) => $w->where('phone', $c->phone)->when($c->contact_id, fn ($x) => $x->orWhere('contact_id', $c->contact_id)))
                ->orderByDesc('last_message_at')->limit(10)->get()
                ->map(fn (Conversation $o) => ['id' => $o->id, 'status' => $o->status, 'unread' => (int) $o->unread_count, 'number_badge' => $o->number?->badge()])->values(),
            'contact' => $contact ? [
                'id' => $contact->id, 'name' => $contact->name, 'phone' => $contact->phone, 'email' => $contact->email, 'company' => $contact->company, 'company_id' => $contact->company_id,
                'tags' => $contact->tags->map->only(['id', 'name', 'color']), 'stage' => $contact->stage?->only(['id', 'name', 'color']),
                'owner_id' => $contact->owner_id, 'custom_fields' => (object) ($contact->custom_fields ?? []), 'source' => $contact->source,
                'score' => (int) $contact->score, 'heat' => LeadScore::label((int) $contact->score, CrmSettings::get($c->workspace ?? $c->workspace()->first(), 'score')),
                'opted_out' => $contact->opted_out_at !== null, 'created_at' => $contact->created_at?->toIso8601String(),
                'wa_name' => $contact->wa_name ?: $c->name, 'wa_about' => $contact->wa_about, 'wa_business' => (bool) $contact->wa_business,
                'wa_business_info' => $contact->wa_business ? ($contact->wa_business_info ?: (object) []) : null,
                'first_messaged_at' => ($first = Message::where('contact_id', $contact->id)->where('direction', 'in')->min('created_at')) ? Carbon::parse($first)->toIso8601String() : null,
                'conversations' => Conversation::where('contact_id', $contact->id)->count(),
                'deals' => Deal::where('contact_id', $contact->id)->where(fn ($q) => $q->where('status', 'open')->orWhere('closed_at', '>=', now()->subDays(30)))->with(['stage', 'owner:id,name', 'tags'])->latest('id')->limit(5)->get()->map->toCard(),
                'tasks' => $contact->tasks()->whereNull('done_at')->with('assignee:id,name')->orderBy('due_at')->limit(10)->get()->map(fn (ContactTask $t) => DealController::taskCard($t)),
                'notes' => $contact->notes()->with('user:id,name')->latest()->limit(5)->get()->map(fn (ContactNote $n) => ['id' => $n->id, 'body' => $n->body, 'user' => $n->user?->name, 'created_at' => $n->created_at->toIso8601String()]),
            ] : null,
        ];
    }

    /**
     * Identity for the chats the list shows: queues a (throttled) photo lookup for the ones that are due
     * and returns what is known now. Never bulk: at most 40 chats per call, only existing chats.
     */
    public function identity(Request $request): JsonResponse
    {
        $ids = array_slice(array_map('intval', (array) $request->input('ids', [])), 0, 40);
        $queued = 0;
        $out = Conversation::with(['contact', 'number'])->whereKey($ids)->get()->map(function (Conversation $c) use (&$queued) {
            $queued += (int) ContactIdentity::queue($c);

            return ['id' => $c->id, 'saved_name' => $c->contact?->savedName(), ...ContactIdentity::card($c->contact, $c->name)];
        });

        return response()->json(['chats' => $out->values(), 'queued' => $queued]);
    }

    /** The contact's cached WhatsApp photo (this workspace only). */
    public function contactPhoto(int $contact): \Symfony\Component\HttpFoundation\Response
    {
        $c = Contact::visible()->findOrFail($contact);
        abort_unless($c->wa_photo_path && Storage::disk('local')->exists($c->wa_photo_path), 404);

        return Storage::disk('local')->response($c->wa_photo_path, null, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, max-age=604800']);
    }

    /** Open chats past their SLA (first response not given in time, or not resolved in time). */
    private function overdueQuery(Builder $q, CurrentWorkspace $current): Builder
    {
        $t = CrmSettings::get($current->get(), 'sla');

        return $q->where('status', 'open')->whereNotNull('opened_at')->where(fn ($w) => $w
            ->where('opened_at', '<', now()->subHours((int) $t['resolution_hours']))
            ->orWhere(fn ($x) => $x->whereNull('first_response_at')->where('opened_at', '<', now()->subMinutes((int) $t['first_response_minutes']))));
    }

    private function filter(Builder $q, array $f, User $user): void
    {
        match ($f['view'] ?? 'all') {
            'mine' => $q->where('assigned_to', $user->id),
            'unassigned' => $q->whereNull('assigned_to'),
            'unread' => $q->where('unread_count', '>', 0),
            'starred' => $q->where('starred', true),
            'overdue' => $this->overdueQuery($q, app(CurrentWorkspace::class)),
            default => null,
        };
        $status = in_array($f['status'] ?? null, Conversation::STATUSES, true) ? $f['status'] : 'open';
        $q->where('status', $status);
        ! empty($f['assignee']) && ($f['assignee'] === 'none' ? $q->whereNull('assigned_to') : $q->where('assigned_to', (int) $f['assignee']));
        ! empty($f['number']) && $q->where('wa_number_id', (int) $f['number']);
        ! empty($f['numbers']) && $q->whereIn('wa_number_id', $f['numbers']);
        ! empty($f['label']) && $q->whereIn('id', fn ($s) => $s->select('conversation_id')->from('chat_label_conversation')->where('chat_label_id', (int) $f['label']));

        if (($term = trim((string) ($f['q'] ?? ''))) !== '') {
            $digits = preg_replace('/\D/', '', $term);
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';
            $q->where(fn ($w) => $w->where('name', 'like', $like)
                ->orWhereIn('contact_id', Contact::visible()->select('id')->where('name', 'like', $like))
                ->when(strlen($digits) >= 3, fn ($x) => $x->orWhere('phone', 'like', '%'.$digits.'%')));
        }
    }
}
