<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Jobs\SendStatusPost;
use App\Models\AuditLog;
use App\Models\Contact;
use App\Models\Media;
use App\Models\Message;
use App\Models\StatusPost;
use App\Models\Tag;
use App\Models\WaNumber;
use App\Models\Warmup;
use App\Services\EngineException;
use App\Services\WhatsAppEngine;
use App\Support\Audit;
use App\Support\NumberHealth;
use App\Support\Phone;
use App\Support\SpreadsheetSafe;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;
use App\Support\Time;

/** Profile manager, Status scheduler, block list, health details, chat export and warm-up. */
class NumberToolsController extends Controller
{
    public function __construct(private readonly WhatsAppEngine $engine) {}

    public function show(Request $request, CurrentWorkspace $current, int $number): Response
    {
        $n = WaNumber::findOrFail($number);
        $connected = $n->status === 'connected';
        $week = now()->subDays(7);
        $out = Message::where('wa_number_id', $n->id)->where('direction', 'out')->where('created_at', '>=', $week);

        return Inertia::render('numbers/tools', [
            'number' => $n->toCard(),
            'profile' => $connected ? rescue(fn () => $this->engine->profile($n), null, false) : null,
            'blocked' => $connected ? rescue(fn () => $this->engine->blocklist($n), [], false) : [],
            'health' => [
                'score' => NumberHealth::for(collect([$n]))[$n->id]['health'] ?? 100,
                'disconnects' => AuditLog::where('action', 'number.disconnected')->where('subject_type', 'WaNumber')->where('subject_id', $n->id)->where('created_at', '>=', $week)->count(),
                'sent' => (clone $out)->count(),
                'failed' => (clone $out)->where('status', 'failed')->count(),
                'received' => Message::where('wa_number_id', $n->id)->where('direction', 'in')->where('created_at', '>=', $week)->count(),
            ],
            'statusPosts' => StatusPost::where('wa_number_id', $n->id)->latest('id')->limit(20)->get(),
            'tags' => Tag::orderBy('name')->get(['id', 'name']),
            'warmups' => Warmup::latest('id')->get()->map(fn (Warmup $w) => [...$w->toArray(), 'day' => $w->day(), 'target' => $w->targetPerNumber(), 'started_on' => $w->started_on->toDateString()]),
            'otherNumbers' => WaNumber::whereKeyNot($n->id)->get(['id', 'name', 'phone', 'status']),
            'timezone' => $current->get()->timezone,
            'canManage' => $request->user()->can('update', $current->get()),
        ]);
    }

    public function updateProfile(Request $request, CurrentWorkspace $current, int $number): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $n = $this->connected($number);
        $data = $request->validate(['name' => ['nullable', 'string', 'max:25'], 'about' => ['nullable', 'string', 'max:139'], 'photo_id' => ['nullable', 'integer']]);
        $changes = array_filter(['name' => $data['name'] ?? null, 'about' => $data['about'] ?? null], fn ($v) => $v !== null);

        if (! empty($data['photo_id'])) {
            $m = Media::where('kind', 'image')->findOrFail($data['photo_id']);
            $changes['photo'] = ['url' => $m->engineUrl(), 'mime' => $m->mime];
        }

        $this->call(fn () => $this->engine->updateProfile($n, $changes));
        Audit::log('number.profile_updated', $n, ['fields' => array_keys($changes)]);

        return back()->with('success', __('WhatsApp profile updated.'));
    }

    public function storeStatus(Request $request, CurrentWorkspace $current, int $number): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $n = WaNumber::findOrFail($number);
        $data = $request->validate([
            'type' => ['required', Rule::in(['text', 'image', 'video'])],
            'text' => ['nullable', 'required_if:type,text', 'string', 'max:700'],
            'media_id' => ['nullable', 'required_unless:type,text', 'integer'],
            'background' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'tag_id' => ['nullable', 'integer'],
            'schedule_at' => ['nullable', 'date'],
        ]);

        $media = ! empty($data['media_id']) ? Media::findOrFail($data['media_id']) : null;
        if ($media && $media->kind !== $data['type']) {
            throw ValidationException::withMessages(['media_id' => __('Choose a :type from your media library.', ['type' => __($data['type'])])]);
        }

        $at = ! empty($data['schedule_at']) ? Carbon::parse($data['schedule_at'], $current->get()->timezone)->utc() : now();
        $post = StatusPost::create([
            'wa_number_id' => $n->id, 'type' => $data['type'], 'text' => $data['text'] ?? null, 'media_id' => $media?->id,
            'background' => $data['background'] ?? '#128C7E', 'tag_id' => ! empty($data['tag_id']) ? Tag::findOrFail($data['tag_id'])->id : null,
            'scheduled_at' => $at, 'status' => 'scheduled', 'created_by' => $request->user()->id,
        ]);
        Audit::log('number.status_scheduled', $post);

        if (! $at->isFuture()) {
            SendStatusPost::dispatch($post->id);
        }

        return back()->with('success', $at->isFuture() ? __('Status scheduled.') : __('Posting your Status…'));
    }

    public function cancelStatus(CurrentWorkspace $current, int $number, int $post): RedirectResponse
    {
        $this->authorize('update', $current->get());
        StatusPost::where('wa_number_id', $number)->where('status', 'scheduled')->findOrFail($post)->forceFill(['status' => 'cancelled'])->save();

        return back();
    }

    public function block(Request $request, CurrentWorkspace $current, int $number): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $n = $this->connected($number);
        $data = $request->validate(['phone' => ['required', 'string', 'max:30'], 'action' => ['required', Rule::in(['block', 'unblock'])]]);
        $phone = Phone::normalize($data['phone']) ?? throw ValidationException::withMessages(['phone' => __('Enter a valid phone number with country code, e.g. +91 98765 43210.')]);

        $this->call(fn () => $this->engine->block($n, $phone, $data['action'] === 'block'));
        if ($data['action'] === 'block' && ($c = Contact::where('phone', $phone)->first()) && ! $c->opted_out_at) {
            $c->optOut('blocked'); // a blocked person is never messaged
        }
        Audit::log('number.'.$data['action'].'ed', $n, ['phone' => $phone]);

        return back()->with('success', $data['action'] === 'block' ? __('Blocked.') : __('Unblocked.'));
    }

    public function export(Request $request, CurrentWorkspace $current, int $number): StreamedResponse
    {
        $this->authorize('update', $current->get());
        $n = WaNumber::findOrFail($number);
        $data = $request->validate(['phone' => ['nullable', 'string', 'max:30'], 'from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);
        $phone = ! empty($data['phone']) ? Phone::normalize($data['phone']) : null;
        $q = Message::where('wa_number_id', $n->id)->where('source', '!=', 'warmup')
            ->when($phone, fn ($x) => $x->where('remote_phone', $phone))
            ->when($data['from'] ?? null, fn ($x, $f) => $x->where('created_at', '>=', Carbon::parse($f)->startOfDay()))
            ->when($data['to'] ?? null, fn ($x, $t) => $x->where('created_at', '<=', Carbon::parse($t)->endOfDay()))
            ->orderBy('id');
        Audit::log('number.chats_exported', $n, ['phone' => $phone]);

        return response()->streamDownload(function () use ($q) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['time', 'direction', 'phone', 'name', 'type', 'message', 'status', 'source'], escape: '');
            $safe = fn ($v) => SpreadsheetSafe::cell($v);
            $q->chunkById(2000, function ($rows) use ($out, $safe) {
                foreach ($rows as $m) {
                    fputcsv($out, array_map($safe, [Time::export($m->created_at), $m->direction, '+'.$m->remote_phone, $m->remote_name, $m->type, $m->body, $m->status, $m->source]), escape: '');
                }
            });
            fclose($out);
        }, 'chats-'.($n->phone ?: $n->id).'-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function startWarmup(Request $request, CurrentWorkspace $current): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $data = $request->validate([
            'number_ids' => ['required', 'array', 'min:2', 'max:10'],
            'number_ids.*' => ['integer'],
            'days' => ['required', 'integer', 'between:3,30'],
            'start_volume' => ['required', 'integer', 'between:2,20'],
            'max_volume' => ['required', 'integer', 'between:5,100', 'gte:start_volume'],
        ]);
        $ids = WaNumber::whereIn('id', $data['number_ids'])->pluck('id')->all();

        if (count($ids) < 2) {
            throw ValidationException::withMessages(['number_ids' => __('Choose at least two of your own numbers.')]);
        }
        if (Warmup::where('status', 'active')->get()->contains(fn ($w) => array_intersect($w->number_ids, $ids))) {
            throw ValidationException::withMessages(['number_ids' => __('One of these numbers is already warming up.')]);
        }

        $w = Warmup::create([...$data, 'number_ids' => $ids, 'status' => 'active', 'started_on' => now('Asia/Kolkata')->toDateString()]);
        Audit::log('number.warmup_started', $w, ['numbers' => $ids]);

        return back()->with('success', __('Warm-up started. Your numbers will chat with each other between 9 am and 9 pm.'));
    }

    public function toggleWarmup(CurrentWorkspace $current, int $warmup): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $w = Warmup::where('status', '!=', 'completed')->findOrFail($warmup);
        $w->forceFill(['status' => $w->status === 'active' ? 'paused' : 'active'])->save();

        return back();
    }

    private function connected(int $id): WaNumber
    {
        $n = WaNumber::findOrFail($id);

        if ($n->status !== 'connected') {
            throw ValidationException::withMessages(['number' => __('This number is not connected.')]);
        }

        return $n;
    }

    private function call(callable $fn): mixed
    {
        try {
            return $fn();
        } catch (EngineException $e) {
            throw ValidationException::withMessages(['number' => __('WhatsApp did not respond (:reason).', ['reason' => $e->getMessage()])]);
        } catch (Throwable $e) {
            report($e);
            throw ValidationException::withMessages(['number' => __('Something went wrong. Please try again.')]);
        }
    }
}
