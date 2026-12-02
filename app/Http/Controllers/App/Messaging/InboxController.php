<?php

namespace App\Http\Controllers\App\Messaging;

use App\Http\Controllers\Controller;
use App\Models\ChatLabel;
use App\Jobs\SendChatPush;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\ConversationNote;
use App\Models\LifecycleStage;
use App\Models\Media;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\QuickReply;
use App\Models\User;
use App\Models\WaNumber;
use App\Services\EngineException;
use App\Services\WhatsAppEngine;
use App\Support\Audit;
use App\Support\Inbox\Inbox;
use App\Support\Messaging\OutboundPayload;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
        $filters = $request->only(['view', 'status', 'number', 'label', 'q']);
        $q = Conversation::query()->with(['contact', 'number', 'assignee', 'labels']);
        $this->filter($q, $filters, $request->user());

        $conversations = $q->orderByDesc('last_message_at')->orderByDesc('id')->cursorPaginate(40)->withQueryString();
        $active = $request->integer('c') ? Conversation::with(['contact.tags', 'contact.stage', 'number', 'assignee', 'labels'])->find($request->integer('c')) : null;

        return Inertia::render('inbox/index', [
            'conversations' => $conversations->through(fn (Conversation $c) => $c->toCard()),
            'filters' => $filters,
            'counts' => [
                'mine' => Conversation::where('status', 'open')->where('assigned_to', $request->user()->id)->count(),
                'unassigned' => Conversation::where('status', 'open')->whereNull('assigned_to')->count(),
                'unread' => Conversation::where('unread_count', '>', 0)->count(),
                'open' => Conversation::where('status', 'open')->count(),
            ],
            'active' => $active ? $this->thread($active) : null,
            'numbers' => WaNumber::get(['id', 'name', 'phone', 'status'])->map->only(['id', 'name', 'phone', 'status']),
            'labels' => ChatLabel::orderBy('name')->get(['id', 'name', 'color']),
            'members' => $current->get()->users()->orderBy('name')->get(['users.id', 'users.name'])->map->only(['id', 'name']),
            'quickReplies' => QuickReply::with('media')->orderBy('shortcut')->get()->map(fn (QuickReply $r) => ['id' => $r->id, 'shortcut' => $r->shortcut, 'title' => $r->title, 'body' => $r->body, 'media' => $r->media?->toCard()]),
            'templates' => MessageTemplate::orderBy('name')->get(['id', 'name', 'type']),
            'stages' => LifecycleStage::ordered()->map->only(['id', 'name', 'color']),
            'canManage' => $request->user()->can('update', $current->get()),
        ]);
    }

    /** Older messages (infinite scroll). */
    public function messages(Request $request, int $conversation): JsonResponse
    {
        $c = Conversation::findOrFail($conversation);
        $before = $request->integer('before');
        $rows = $c->messages()->when($before, fn ($q) => $q->where('id', '<', $before))->latest('id')->limit(50)->get();

        return response()->json(['data' => $rows->reverse()->values()->map(fn (Message $m) => Inbox::messageCard($m)), 'more' => $rows->count() === 50]);
    }

    public function send(Request $request, CurrentWorkspace $current, int $conversation): RedirectResponse|JsonResponse
    {
        $c = Conversation::with(['contact', 'number'])->findOrFail($conversation);
        $data = $request->validate([
            'text' => ['nullable', 'string', 'max:4096'],
            'media_id' => ['nullable', 'integer'],
            'template_id' => ['nullable', 'integer'],
            'reply_to' => ['nullable', 'integer'],
        ]);

        if ($c->contact?->opted_out_at) {
            throw ValidationException::withMessages(['text' => __('This contact opted out. Opt them back in from their profile only if they asked you to.')]);
        }
        if (! $c->number || $c->number->status !== 'connected') {
            throw ValidationException::withMessages(['text' => __('This number is not connected. Reconnect it to reply.')]);
        }

        $payload = match (true) {
            ! empty($data['template_id']) => OutboundPayload::fromTemplate(MessageTemplate::with('media')->findOrFail($data['template_id']), $c->contact),
            filled($data['text'] ?? null) || ! empty($data['media_id']) => OutboundPayload::text((string) ($data['text'] ?? ''), $c->contact, ! empty($data['media_id']) ? Media::findOrFail($data['media_id']) : null),
            default => throw ValidationException::withMessages(['text' => __('Write a message.')]),
        };

        $quote = ! empty($data['reply_to']) ? $c->messages()->whereKey($data['reply_to'])->first() : null;
        if ($quote?->wa_message_id) {
            $payload['quote'] = ['id' => $quote->wa_message_id, 'from_me' => $quote->direction === 'out', 'text' => mb_substr((string) $quote->body, 0, 1000)];
        }

        try {
            $waId = $this->engine->send($c->number, $c->phone, $payload);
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
            'media_id' => ! empty($data['media_id']) ? (int) $data['media_id'] : null,
            'wa_message_id' => $waId,
            'remote_phone' => $c->phone,
            'status' => 'sent',
            'source' => 'inbox',
            'sent_by' => $request->user()->id,
            'reply_to_message_id' => $quote?->id,
            'response_seconds' => $response,
            'sent_at' => now(),
        ]);
        $c->forceFill([
            'awaiting_since' => null,
            'unread_count' => 0,
            'assigned_to' => $c->assigned_to ?? $request->user()->id, // replying claims an unassigned chat
            'status' => 'open',
        ])->save();
        Inbox::outgoing($message);

        return $request->wantsJson() ? response()->json(['message' => Inbox::messageCard($message)]) : back();
    }

    /** Agent opened the chat: clear unread and send blue ticks (best effort). */
    public function read(int $conversation): JsonResponse
    {
        $c = Conversation::with('number')->findOrFail($conversation);

        if ($c->unread_count > 0) {
            $ids = $c->messages()->where('direction', 'in')->latest('id')->limit(min(50, $c->unread_count))->pluck('wa_message_id')->filter()->values()->all();
            $c->forceFill(['unread_count' => 0])->save();

            try {
                $c->number?->status === 'connected' && $ids && $this->engine->markRead($c->number, $c->phone, $ids);
            } catch (Throwable) {
            }
            Inbox::push($c);
        }

        return response()->json(['ok' => true]);
    }

    public function typing(int $conversation): JsonResponse
    {
        $c = Conversation::with('number')->findOrFail($conversation);

        try {
            $c->number?->status === 'connected' && $this->engine->presence($c->number, $c->phone, 'composing');
        } catch (Throwable) {
        }

        return response()->json(['ok' => true]);
    }

    public function update(Request $request, CurrentWorkspace $current, int $conversation): RedirectResponse
    {
        $c = Conversation::findOrFail($conversation);
        $data = $request->validate([
            'assigned_to' => ['sometimes', 'nullable', 'integer'],
            'status' => ['sometimes', Rule::in(['open', 'resolved'])],
            'labels' => ['sometimes', 'array'],
            'labels.*' => ['integer'],
        ]);

        if (array_key_exists('assigned_to', $data)) {
            abort_if($data['assigned_to'] && ! $current->get()->users()->whereKey($data['assigned_to'])->exists(), 422);
            $c->assigned_to = $data['assigned_to'];
            Audit::log('conversation.assigned', $c, ['to' => $data['assigned_to']]);
        }
        if (isset($data['status'])) {
            $c->fill($data['status'] === 'resolved'
                ? ['status' => 'resolved', 'resolved_at' => now(), 'resolved_by' => $request->user()->id, 'unread_count' => 0]
                : ['status' => 'open', 'resolved_at' => null, 'resolved_by' => null]);
            Audit::log('conversation.'.($data['status'] === 'resolved' ? 'resolved' : 'reopened'), $c);
        }
        $c->save();
        if (isset($data['labels'])) {
            $c->labels()->sync(ChatLabel::whereIn('id', $data['labels'])->pluck('id'));
        }
        Inbox::push($c->fresh());

        return back();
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

    /** Start a chat with a contact (from their profile). */
    public function start(Request $request, int $contact): RedirectResponse
    {
        $row = Contact::findOrFail($contact);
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
        $members = $current->get()->users()->orderBy('name')->get(['users.id', 'users.name']);
        $sent = Message::where('source', 'inbox')->where('created_at', '>=', $since)->whereNotNull('sent_by')
            ->selectRaw('sent_by, count(*) as sent, avg(response_seconds) as avg_response, count(response_seconds) as responses')->groupBy('sent_by')->get()->keyBy('sent_by');
        $resolved = Conversation::where('resolved_at', '>=', $since)->whereNotNull('resolved_by')->selectRaw('resolved_by, count(*) as c')->groupBy('resolved_by')->pluck('c', 'resolved_by');
        $open = Conversation::where('status', 'open')->whereNotNull('assigned_to')->selectRaw('assigned_to, count(*) as c')->groupBy('assigned_to')->pluck('c', 'assigned_to');

        return Inertia::render('inbox/stats', [
            'agents' => $members->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'sent' => (int) ($sent[$u->id]->sent ?? 0),
                'avg_response' => isset($sent[$u->id]) && $sent[$u->id]->responses > 0 ? (int) round((float) $sent[$u->id]->avg_response) : null,
                'resolved' => (int) ($resolved[$u->id] ?? 0),
                'open' => (int) ($open[$u->id] ?? 0),
            ]),
            'totals' => [
                'conversations' => Conversation::where('last_message_at', '>=', $since)->count(),
                'waiting' => Conversation::where('status', 'open')->whereNotNull('awaiting_since')->count(),
                'avg_response' => ($avg = Message::where('source', 'inbox')->where('created_at', '>=', $since)->avg('response_seconds')) ? (int) round((float) $avg) : null,
                'resolved' => Conversation::where('resolved_at', '>=', $since)->count(),
            ],
            'labels' => ChatLabel::orderBy('name')->get(['id', 'name', 'color']),
            'quickReplies' => QuickReply::with('media')->orderBy('shortcut')->get()->map(fn (QuickReply $r) => ['id' => $r->id, 'shortcut' => $r->shortcut, 'title' => $r->title, 'body' => $r->body, 'media' => $r->media?->toCard()]),
            'canManage' => $request->user()->can('update', $current->get()),
        ]);
    }

    /** @return array<string, mixed> */
    private function thread(Conversation $c): array
    {
        $messages = $c->messages()->with(['media', 'sender:id,name'])->latest('id')->limit(50)->get()->reverse()->values();
        $contact = $c->contact;

        return [
            ...$c->toCard(),
            'messages' => $messages->map(fn (Message $m) => Inbox::messageCard($m)),
            'more' => $c->messages()->count() > 50,
            'notes' => $c->notes()->with('user:id,name')->latest()->limit(50)->get()->map(fn (ConversationNote $n) => ['id' => $n->id, 'body' => $n->body, 'user' => $n->user?->name, 'created_at' => $n->created_at->toIso8601String()]),
            'number_status' => $c->number?->status,
            'contact' => $contact ? [
                'id' => $contact->id, 'name' => $contact->name, 'phone' => $contact->phone, 'email' => $contact->email, 'company' => $contact->company,
                'tags' => $contact->tags->map->only(['id', 'name', 'color']), 'stage' => $contact->stage?->only(['id', 'name', 'color']),
                'opted_out' => $contact->opted_out_at !== null, 'created_at' => $contact->created_at?->toIso8601String(),
                'conversations' => Conversation::where('contact_id', $contact->id)->count(),
            ] : null,
        ];
    }

    private function filter(Builder $q, array $f, User $user): void
    {
        match ($f['view'] ?? 'all') {
            'mine' => $q->where('assigned_to', $user->id),
            'unassigned' => $q->whereNull('assigned_to'),
            'unread' => $q->where('unread_count', '>', 0),
            default => null,
        };
        $q->where('status', ($f['status'] ?? 'open') === 'resolved' ? 'resolved' : 'open');
        ! empty($f['number']) && $q->where('wa_number_id', (int) $f['number']);
        ! empty($f['label']) && $q->whereIn('id', fn ($s) => $s->select('conversation_id')->from('chat_label_conversation')->where('chat_label_id', (int) $f['label']));

        if (($term = trim((string) ($f['q'] ?? ''))) !== '') {
            $digits = preg_replace('/\D/', '', $term);
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';
            $q->where(fn ($w) => $w->where('name', 'like', $like)
                ->orWhereIn('contact_id', Contact::query()->select('id')->where('name', 'like', $like))
                ->when(strlen($digits) >= 3, fn ($x) => $x->orWhere('phone', 'like', '%'.$digits.'%')));
        }
    }
}
