<?php

namespace App\Http\Controllers\App;

use App\Events\NumberUpdated;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Internal\EngineEventController;
use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\Message;
use App\Models\WaNumber;
use App\Models\WaNumberEvent;
use App\Services\Campaigns\CampaignLifecycle;
use App\Services\EngineException;
use App\Services\WhatsAppEngine;
use App\Support\Audit;
use App\Support\Inbox\Inbox;
use App\Support\NumberHealth;
use App\Support\Numbers\NumberInsights;
use App\Support\Numbers\NumberProfile;
use App\Support\Numbers\NumberSafety;
use App\Support\Partners\Capacity;
use App\Support\Settings\Settings;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Numbers section. Numbers are loaded through the workspace scope (never route-model bound
 * before the workspace is known), so another workspace's number is always a 404.
 */
class NumberController extends Controller
{
    public function __construct(private readonly WhatsAppEngine $engine) {}

    public function index(Request $request, CurrentWorkspace $current): Response
    {
        $workspace = $current->get();
        $numbers = WaNumber::query()->latest()->get();
        $limit = $workspace->planLimits()['max_numbers'];
        $health = NumberHealth::for($numbers);
        $cards = NumberInsights::forCards($numbers, $workspace->timezone ?: 'Asia/Kolkata');

        $linkingId = (int) ($request->query('linking') ?: session('linking'));
        $linking = $linkingId ? $numbers->firstWhere('id', $linkingId) : null;

        return Inertia::render('numbers/index', [
            'numbers' => $numbers->map(fn (WaNumber $n) => [...$n->toCard(), ...($health[$n->id] ?? []), ...($cards[$n->id] ?? []), 'safety' => NumberSafety::health($n, $health[$n->id]['health'] ?? null)]),
            'linking' => $linking ? ['number' => $linking->toCard(), ...(Cache::get(EngineEventController::linkingKey($linking->id)) ?? [])] : null,
            'limit' => $limit,
            'canAdd' => $limit === null || WaNumber::countsTowardsLimit($workspace->id) < $limit,
            'canManage' => $request->user()->can('update', $workspace),
            'workspaceId' => $workspace->id,
            'downNumbers' => WaNumber::downBanner(),
        ]);
    }

    public function show(Request $request, CurrentWorkspace $current, int $number): Response
    {
        $row = WaNumber::findOrFail($number);
        $workspace = $current->get();

        if (NumberProfile::stale($row)) {
            NumberProfile::refreshLater($row);
        }

        $insights = new NumberInsights($row, $workspace->timezone ?: 'Asia/Kolkata');

        return Inertia::render('numbers/show', [
            'number' => [...$row->toCard(), 'safety' => NumberSafety::health($row, NumberHealth::for(collect([$row]))[$row->id]['health'] ?? null)],
            'sendingSafety' => [
                'recommended' => NumberSafety::recommended($row),
                'values' => [...NumberSafety::effective($row), 'daily_limit' => NumberSafety::numberOverrides($row)['daily_limit'] ?? NumberSafety::workspaceOverrides($workspace)['daily_limit'] ?? null],
                'own' => NumberSafety::numberOverrides($row) !== [],
            ],
            'linking' => in_array($row->status, ['qr', 'pairing', 'connecting', 'pending'], true)
                ? ['number' => $row->toCard(), ...(Cache::get(EngineEventController::linkingKey($row->id)) ?? [])]
                : null,
            'stats' => [
                'received_today' => $row->messages()->where('direction', 'in')->where('created_at', '>=', now()->startOfDay())->count(),
                'sent_today' => $row->messages()->where('direction', 'out')->where('created_at', '>=', now()->startOfDay())->count(),
            ],
            'insights' => $insights->all(),
            'logs' => Inertia::optional(fn () => AuditLog::where('subject_type', 'WaNumber')->where('subject_id', $row->id)->with('actor:id,name')
                ->latest('id')->limit(50)->get()->map(fn (AuditLog $a) => [
                    'id' => $a->id, 'action' => $a->action, 'actor' => $a->actor?->name, 'at' => $a->created_at->toIso8601String(),
                ])),
            'recent' => $row->messages()->latest('id')->limit(15)->get()->map(fn (Message $m) => [
                'id' => $m->id,
                'direction' => $m->direction,
                'type' => $m->type,
                'body' => $m->label(),
                'interactive' => $m->interactive,
                'remote_phone' => $m->remote_phone,
                'remote_name' => $m->remote_name,
                'status' => $m->status,
                'created_at' => $m->created_at->toIso8601String(),
            ]),
            'timezone' => $workspace->timezone ?: 'Asia/Kolkata',
            'canManage' => $request->user()->can('update', $workspace),
            'workspaceId' => $current->id(),
        ]);
    }

    /** Pause or resume sending from this number (campaigns, Quick Send, API, automations, posts). Live Chat replies still go. */
    public function pause(Request $request, CurrentWorkspace $current, int $number): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $row = WaNumber::findOrFail($number);
        $pause = $request->boolean('paused');

        if ($pause !== $row->sendingPaused()) {
            $row->forceFill(['sending_paused_at' => $pause ? now() : null])->save();
            WaNumberEvent::record($row, $pause ? 'paused' : 'resumed');
            Audit::log($pause ? 'number.sending_paused' : 'number.sending_resumed', $row, ['phone' => $row->phone]);
            rescue(fn () => broadcast(new NumberUpdated($row)), null, false);
        }
        $this->toast($pause ? __('Sending paused on this number. Live Chat replies still go out.') : __('Sending resumed.'));

        return back();
    }

    /**
     * Resume after a Safety Shield pause (the page showed the reason and a warning). Signals count
     * again from now; campaigns paused only because of this number carry on.
     */
    public function safetyResume(CurrentWorkspace $current, CampaignLifecycle $lifecycle, int $number): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $row = WaNumber::findOrFail($number);
        if (! $row->safety_paused_at) {
            return back();
        }
        NumberSafety::resume($row);
        Audit::log('number.safety_resumed', $row, ['reason' => $row->getOriginal('safety_reason')]);

        $stillPaused = WaNumber::whereNotNull('safety_paused_at')->pluck('id')->all();
        Campaign::where('status', 'paused')->where('status_reason', 'number_safety')->get()
            ->filter(fn (Campaign $c) => in_array($row->id, array_map('intval', $c->number_ids ?? []), true) && ! array_intersect($stillPaused, array_map('intval', $c->number_ids ?? [])))
            ->each(fn (Campaign $c) => $lifecycle->resume($c));
        $this->toast(__('Sending resumed. If problems continue, it pauses again.'));

        return back();
    }

    public function store(Request $request, CurrentWorkspace $current): RedirectResponse
    {
        $workspace = $current->get();
        $this->authorize('update', $workspace);

        $data = $this->validateConnect($request) + $request->validate(['name' => ['nullable', 'string', 'max:100']]);

        $limit = $workspace->planLimits()['max_numbers'];

        if ($limit !== null && WaNumber::countsTowardsLimit($workspace->id) >= $limit) {
            return back()->withErrors(['method' => __('Your plan allows :limit numbers. Remove one or upgrade to add more.', ['limit' => $limit])]);
        }

        // Never a duplicate: an unscanned number (same phone, or a QR one) is reused for the new attempt.
        $phone = $data['phone'] ?? null;
        $unlinked = WaNumber::whereNull('first_linked_at')->where('status', '!=', 'connected')
            ->when($phone, fn ($q) => $q->where('phone', $phone), fn ($q) => $q->where('connect_method', 'qr')->whereNull('phone'))
            ->latest('id')->first();
        if ($unlinked) {
            $unlinked->forceFill(['connect_method' => $data['method'], 'name' => $data['name'] ?? $unlinked->name, 'created_at' => now()])->save(); // 24 h starts again
            $this->startLinking($unlinked, $data['method'], $phone);

            return redirect()->route('numbers.index', ['linking' => $unlinked->id]);
        }

        $number = WaNumber::create([
            'name' => $data['name'] ?? null,
            'connect_method' => $data['method'],
            'phone' => $data['phone'] ?? null,
            'status' => 'pending',
            'hourly_cap' => Settings::get('whatsapp.default_hourly_cap'),
            'daily_cap' => Settings::get('whatsapp.default_daily_cap'),
        ]);
        Audit::log('number.created', $number, ['method' => $data['method']]);

        $this->startLinking($number, $data['method'], $data['phone'] ?? null);

        return redirect()->route('numbers.index', ['linking' => $number->id]);
    }

    /** Re-link an existing number (new QR or pairing code), e.g. after a logout. */
    public function connect(Request $request, CurrentWorkspace $current, int $number): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $row = WaNumber::findOrFail($number);
        $data = $this->validateConnect($request);

        $row->forceFill(['connect_method' => $data['method'], 'phone' => $data['phone'] ?? $row->phone, ...($row->first_linked_at ? [] : ['created_at' => now()])])->save(); // unscanned: the 24 h starts again
        $this->startLinking($row, $data['method'], $data['phone'] ?? null);

        return back()->with('linking', $row->id);
    }

    public function update(Request $request, CurrentWorkspace $current, int $number): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $row = WaNumber::findOrFail($number);

        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:100'],
            'nickname' => ['nullable', 'string', 'max:40'],
            'color' => ['nullable', Rule::in(WaNumber::COLORS)],
            'hourly_cap' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'daily_cap' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ]);

        $before = $row->only(array_keys($data));
        $row->update($data);
        Audit::log('number.updated', $row, ['before' => $before, 'after' => $row->only(array_keys($data))]);
        $this->toast(__('Number saved.'));

        return back();
    }

    public function reconnect(CurrentWorkspace $current, int $number): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $row = WaNumber::findOrFail($number);

        try {
            $this->engine->reconnect($row);
            $row->forceFill(['status' => 'connecting', 'last_error' => null])->save();
            $this->toast(__('Reconnecting…'));
        } catch (EngineException $e) {
            $this->toast($this->engineError($e), 'error');
        }

        return back();
    }

    public function logout(CurrentWorkspace $current, int $number): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $row = WaNumber::findOrFail($number);

        try {
            $this->engine->logout($row);
        } catch (EngineException $e) {
            if ($e->getCode() !== 503) {
                $this->toast($this->engineError($e), 'error');

                return back();
            }
        }

        $row->forceFill(['status' => 'logged_out', 'connected_at' => null])->save();
        Audit::log('number.logout', $row, ['phone' => $row->phone]);
        $this->toast(__('Number logged out. Its session is archived; you can link it again any time.'));

        return back();
    }

    public function destroy(CurrentWorkspace $current, int $number): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $row = WaNumber::findOrFail($number);

        // Unlink from WhatsApp first (best effort); the auth state is archived, not deleted.
        if ($row->status !== 'logged_out') {
            try {
                $this->engine->logout($row);
            } catch (EngineException) {
                // Engine down: the session stays archived-on-next-boot via deleted_at.
            }
        }

        $row->delete();
        Audit::log('number.deleted', $row, ['phone' => $row->phone, 'name' => $row->name]);
        $this->toast(__('Number removed.'));

        return redirect()->route('numbers.index');
    }

    /** Send one test text to check the number works. */
    public function testMessage(Request $request, CurrentWorkspace $current, int $number): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $row = WaNumber::findOrFail($number);

        $data = $request->validate([
            'to' => ['required', 'string', 'regex:/^\+?[\d\s\-()]{8,20}$/'],
            'text' => ['required', 'string', 'max:1000'],
        ]);
        $to = self::normalizePhone($data['to']);

        if (! $row->isConnected()) {
            return back()->withErrors(['to' => __('Connect the number first.')]);
        }

        try {
            $waId = $this->engine->sendText($row, $to, $data['text']);
        } catch (EngineException $e) {
            return back()->withErrors(['to' => $this->engineError($e)]);
        }

        $message = Message::create([
            'wa_number_id' => $row->id,
            'direction' => 'out',
            'type' => 'text',
            'body' => $data['text'],
            'wa_message_id' => $waId,
            'remote_phone' => $to,
            'status' => 'sent',
            'source' => 'test',
            'sent_at' => now(),
        ]);
        Inbox::outgoing($message);
        $this->toast(__('Test message sent.'));

        return back();
    }

    private function startLinking(WaNumber $number, string $method, ?string $phone): void
    {
        // Capacity guard (Admin → Partners → Capacity): new connections wait; existing sessions are never dropped.
        if (! Capacity::allows($number)) {
            $this->toast(__("We're making room for more WhatsApp numbers right now. We'll enable this shortly, please try again a little later."), 'error');

            return;
        }

        try {
            $this->engine->connect($number, $method, $phone);
            $number->forceFill(['status' => 'connecting', 'last_error' => null])->save();
        } catch (EngineException $e) {
            $number->forceFill(['status' => 'disconnected', 'last_error' => mb_substr($e->getMessage(), 0, 100)])->save();
            $this->toast($this->engineError($e), 'error');
        }
    }

    /**
     * @return array{method: string, phone?: string|null}
     */
    private function validateConnect(Request $request): array
    {
        $data = $request->validate([
            'method' => ['required', 'in:qr,pairing_code'],
            'phone' => ['nullable', 'required_if:method,pairing_code', 'string', 'regex:/^\+?[\d\s\-()]{8,20}$/'],
        ]);

        if (! empty($data['phone'])) {
            $data['phone'] = self::normalizePhone($data['phone']);
        }

        return $data;
    }

    /** Digits only; a bare 10-digit Indian mobile gets the 91 prefix. */
    public static function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D/', '', $phone);

        return strlen($digits) === 10 && preg_match('/^[6-9]/', $digits) ? '91'.$digits : $digits;
    }

    private function engineError(EngineException $e): string
    {
        return match ($e->getMessage()) {
            'engine_unreachable' => __('The WhatsApp engine is not reachable right now. Please try again in a minute.'),
            'not_connected' => __('The number is not connected.'),
            'phone_required_for_pairing' => __('Enter the phone number to link with a pairing code.'),
            default => __('The WhatsApp engine could not do that (:error).', ['error' => $e->getMessage()]),
        };
    }
}
