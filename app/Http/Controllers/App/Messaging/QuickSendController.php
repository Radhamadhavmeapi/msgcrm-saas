<?php

namespace App\Http\Controllers\App\Messaging;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\Contact;
use App\Models\Media;
use App\Models\MessageTemplate;
use App\Models\Segment;
use App\Models\WaNumber;
use App\Services\Campaigns\AudienceBuilder;
use App\Services\Campaigns\CampaignLifecycle;
use App\Support\Audit;
use App\Support\Messaging\VariableCheck;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Quick Send: a small one-off send from one number (up to 500 recipients). It runs through the
 * same safe pipeline as campaigns (opt-out checks, random gaps, caps).
 */
class QuickSendController extends Controller
{
    public const MAX_RECIPIENTS = 500;

    public function index(Request $request, CurrentWorkspace $current): Response
    {
        return Inertia::render('quick-send/index', [
            'numbers' => WaNumber::orderByRaw("status = 'connected' desc")->orderBy('id')->get()->map(fn (WaNumber $n) => ['id' => $n->id, 'name' => $n->name, 'phone' => $n->phone, 'status' => $n->status]),
            'templates' => MessageTemplate::with('media')->latest('updated_at')->limit(200)->get()->map->toCard(),
            'segments' => Segment::orderBy('name')->get(['id', 'name', 'type']),
            'recent' => Campaign::where('kind', 'quick')->latest('id')->limit(10)->get()->map->toCard(),
            'prefill' => ['template_id' => $request->integer('template') ?: null, 'contact_id' => $request->integer('contact') ?: null],
            'prefillContact' => $request->integer('contact') ? Contact::find($request->integer('contact'))?->only(['id', 'name', 'phone']) : null,
            'timezone' => $current->get()->timezone,
            'max' => self::MAX_RECIPIENTS,
        ]);
    }

    /** Contact search for the recipient picker. */
    public function contacts(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q'));
        $digits = preg_replace('/\D/', '', $q);
        $rows = Contact::query()
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('name', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%')->when(strlen($digits) >= 3, fn ($y) => $y->orWhere('phone', 'like', '%'.$digits.'%'))))
            ->orderByRaw('opted_out_at is not null')->orderBy('name')->limit(20)->get(['id', 'name', 'phone', 'opted_out_at']);

        return response()->json(['data' => $rows->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'phone' => $c->phone, 'opted_out' => $c->opted_out_at !== null])]);
    }

    public function store(Request $request, CurrentWorkspace $current, AudienceBuilder $audience, CampaignLifecycle $lifecycle): RedirectResponse
    {
        $data = $request->validate([
            'number_id' => ['required', 'integer'],
            'contact_ids' => ['array', 'max:'.self::MAX_RECIPIENTS],
            'contact_ids.*' => ['integer'],
            'phones' => ['nullable', 'string', 'max:20000'],
            'segment_id' => ['nullable', 'integer'],
            'template_id' => ['nullable', 'integer'],
            'text' => ['nullable', 'string', 'max:4096'],
            'media_id' => ['nullable', 'integer'],
            'schedule_at' => ['nullable', 'date'],
        ]);

        $number = WaNumber::findOrFail($data['number_id']);
        $template = ! empty($data['template_id']) ? MessageTemplate::findOrFail($data['template_id']) : null;
        $media = ! empty($data['media_id']) ? Media::findOrFail($data['media_id']) : null;

        if (! $template && blank($data['text'] ?? null) && ! $media) {
            throw ValidationException::withMessages(['text' => __('Write a message or choose a template.')]);
        }
        VariableCheck::assert(['text' => $template ? null : ($data['text'] ?? null)]);
        if (empty($data['contact_ids']) && blank($data['phones'] ?? null) && empty($data['segment_id'])) {
            throw ValidationException::withMessages(['recipients' => __('Add at least one recipient.')]);
        }

        $scheduleAt = null;
        if (! empty($data['schedule_at'])) {
            $scheduleAt = Carbon::parse($data['schedule_at'], $current->get()->timezone)->utc();
            if ($scheduleAt->isPast() && $scheduleAt->diffInMinutes(now()) > 1) {
                throw ValidationException::withMessages(['schedule_at' => __('Choose a time in the future.')]);
            }
        }

        $campaign = Campaign::create([
            'name' => __('Quick send').' · '.now($current->get()->timezone)->format('d M, H:i'),
            'kind' => 'quick',
            'status' => 'draft',
            'template_id' => $template?->id,
            'content' => $template ? null : ['text' => (string) ($data['text'] ?? ''), 'media_id' => $media?->id],
            'number_ids' => [$number->id],
            'settings' => ['min_delay' => 5, 'max_delay' => 15, 'batch_size' => 50, 'batch_pause' => 3],
            'scheduled_at' => $scheduleAt,
            'created_by' => $request->user()->id,
        ]);

        $result = $audience->build($campaign, [
            'contact_ids' => $data['contact_ids'] ?? [],
            'phones' => [$data['phones'] ?? ''],
            'segment_id' => $data['segment_id'] ?? null,
        ]);

        if ($result['total'] === 0 || $result['total'] > self::MAX_RECIPIENTS) {
            $campaign->recipients()->delete();
            $campaign->forceDelete();
            throw ValidationException::withMessages(['recipients' => $result['total'] === 0
                ? __('No valid phone numbers found.')
                : __('Quick Send is for up to :max people. Use Campaigns for bigger sends.', ['max' => self::MAX_RECIPIENTS])]);
        }

        $lifecycle->start($campaign);
        Audit::log('quick_send.created', $campaign, ['recipients' => $result['total'], 'skipped' => $result['skipped'], 'scheduled' => $scheduleAt !== null]);

        $msg = $scheduleAt
            ? __('Scheduled for :time to :count recipients.', ['time' => $scheduleAt->setTimezone($current->get()->timezone)->format('d M, H:i'), 'count' => $result['total'] - $result['skipped']])
            : __('Sending to :count recipients.', ['count' => $result['total'] - $result['skipped']]);
        if ($result['skipped'] > 0) {
            $msg .= ' '.__(':count opted-out contacts skipped.', ['count' => $result['skipped']]);
        }
        if ($result['invalid'] > 0) {
            $msg .= ' '.__(':count invalid numbers ignored.', ['count' => $result['invalid']]);
        }

        return redirect()->route('campaigns.show', $campaign->id)->with('success', $msg);
    }
}
