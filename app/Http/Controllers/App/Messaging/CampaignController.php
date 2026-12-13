<?php

namespace App\Http\Controllers\App\Messaging;

use App\Http\Controllers\Controller;
use App\Http\Controllers\ExportController;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\CampaignStep;
use App\Models\Contact;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\Segment;
use App\Models\Tag;
use App\Models\WaNumber;
use App\Services\Campaigns\AttachmentResend;
use App\Services\Campaigns\AudienceBuilder;
use App\Services\Campaigns\CampaignLifecycle;
use App\Services\Campaigns\CampaignRunner;
use App\Support\Audit;
use App\Support\Contacts\ContactFilter;
use App\Support\Messaging\VariableCheck;
use App\Support\NumberHealth;
use App\Support\Numbers\NumberSafety;
use App\Support\Platform\PlatformWhatsApp;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Bulk and drip campaigns. Creating, launching and controlling campaigns needs owner/admin
 * (they message many people at once); agents can view progress and reports.
 */
class CampaignController extends Controller
{
    public function index(Request $request, CurrentWorkspace $current): Response
    {
        $q = Campaign::visible()->latest('id');
        $status = $request->query('status');
        $status === 'active' ? $q->whereIn('status', ['scheduled', 'running', 'paused']) : ($status ? $q->where('status', $status) : null);
        $request->filled('kind') && $q->where('kind', $request->query('kind'));
        $request->filled('search') && $q->where('name', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], (string) $request->query('search')).'%');

        $month = Campaign::visible()->where('created_at', '>=', now()->startOfMonth());

        return Inertia::render('campaigns/index', [
            'campaigns' => $q->paginate(20)->withQueryString()->through(fn (Campaign $c) => $c->toCard()),
            'filters' => $request->only(['status', 'kind', 'search']),
            'stats' => [
                'active' => Campaign::visible()->whereIn('status', ['scheduled', 'running', 'paused'])->count(),
                'sent_month' => (int) (clone $month)->sum('sent'),
                'delivered_month' => (int) (clone $month)->sum('delivered'),
                'read_month' => (int) (clone $month)->sum('read'),
                'replied_month' => (int) (clone $month)->sum('replied'),
            ],
            'canManage' => $request->user()->can('update', $current->get()),
        ]);
    }

    public function create(Request $request, CurrentWorkspace $current): Response
    {
        $this->authorize('update', $current->get());
        $source = $request->integer('from') ? Campaign::visible()->find($request->integer('from')) : null;

        return Inertia::render('campaigns/create', [
            'numbers' => WaNumber::orderByRaw("status = 'connected' desc")->get()->map(fn (WaNumber $n) => ['id' => $n->id, 'name' => $n->name, 'phone' => $n->phone, 'status' => $n->status, 'hourly_cap' => $n->hourly_cap, 'daily_cap' => $n->daily_cap, 'safety' => NumberSafety::health($n), 'platform' => in_array($n->id, [PlatformWhatsApp::mainId(), PlatformWhatsApp::fallbackId()], true)]),
            'business' => $current->get()->name,
            'pacing' => (function () use ($current) {
                $e = [...NumberSafety::recommended(), ...NumberSafety::workspaceOverrides($current->get())];

                return ['min_gap' => (int) $e['gap_min'], 'max_gap' => (int) $e['gap_max'], 'batch' => (int) $e['batch_size'], 'break_min' => (int) $e['break_min'], 'break_max' => (int) $e['break_max'], 'window_start' => $e['window_start'], 'window_end' => $e['window_end']];
            })(),
            'templates' => MessageTemplate::with('media')->latest('updated_at')->limit(300)->get()->map->toCard(),
            'segments' => Segment::orderBy('name')->get()->map(fn (Segment $s) => ['id' => $s->id, 'name' => $s->name, 'type' => $s->type, 'count' => $s->contactsQuery()->whereNull('opted_out_at')->count()]),
            'tags' => Tag::orderBy('name')->get(['id', 'name', 'color']),
            'counts' => ['all' => Contact::whereNull('opted_out_at')->count(), 'opted_out' => Contact::whereNotNull('opted_out_at')->count()],
            // Prefilled from the workspace's sending safety (recommended unless the owner changed it).
            'defaults' => (function () use ($current) {
                $e = [...NumberSafety::recommended(), ...NumberSafety::workspaceOverrides($current->get())];

                return [...Campaign::DEFAULTS, 'min_delay' => max(3, (int) $e['gap_min']), 'max_delay' => max(3, (int) $e['gap_max']), 'batch_size' => (int) $e['batch_size'], 'batch_pause' => (int) $e['break_min']];
            })(),
            'timezone' => $current->get()->timezone,
            'source' => $source ? [
                'name' => __(':name (copy)', ['name' => $source->name]),
                'kind' => in_array($source->kind, ['bulk', 'drip'], true) ? $source->kind : 'bulk',
                'template_id' => $source->template_id,
                'text' => $source->template_id ? null : ($source->content['text'] ?? null),
                'variants' => $source->variants,
                'number_ids' => $source->number_ids,
                'settings' => $source->settings,
                'audience' => $source->audience,
                'steps' => $source->steps()->get(['template_id', 'text', 'delay_minutes']),
            ] : null,
            'limit' => $this->monthlyLimit($current),
        ]);
    }

    /** Live audience estimate for the wizard. */
    public function estimate(Request $request): JsonResponse
    {
        $spec = $this->audienceSpec($request->all());
        // "Never chatted" is counted against the numbers picked so far (this workspace's only).
        $ids = WaNumber::whereIn('id', array_map('intval', (array) $request->input('number_ids', [])))->pluck('id')->all();
        $q = match ($spec['type']) {
            'segment' => isset($spec['segment_id']) ? Segment::findOrFail($spec['segment_id'])->contactsQuery() : null,
            'tags' => ContactFilter::apply(Contact::query(), ['tags' => $spec['filters']['tags'] ?? []]),
            'all' => Contact::query(),
            default => null,
        };

        $b = AudienceBuilder::breakdown($spec);
        if ($spec['type'] === 'paste') {
            $phones = array_column($b['lists']['will_receive'], 'phone');
            $chatted = $ids && $phones ? count(AudienceBuilder::lastNumbers($ids, $phones)) : 0;
        } else {
            $chatted = $q && $ids ? (clone $q)->whereNull('opted_out_at')->where(fn ($w) => $w->whereNull('on_whatsapp')->orWhere('on_whatsapp', true))->whereExists(fn ($m) => $m->from('messages')->whereColumn('messages.remote_phone', 'contacts.phone')->whereIn('messages.wa_number_id', $ids))->count() : 0;
        }

        // total = who will receive it; the breakdown explains the rest.
        return response()->json([...$b, 'total' => $b['will_receive'], 'never_chatted' => max(0, $b['will_receive'] - $chatted)]);
    }

    public function store(Request $request, CurrentWorkspace $current, AudienceBuilder $audience, CampaignLifecycle $lifecycle): RedirectResponse
    {
        $this->authorize('update', $current->get());

        if (($limit = $this->monthlyLimit($current)) && $limit['used'] >= $limit['max']) {
            throw ValidationException::withMessages(['name' => __('Your plan allows :max campaigns a month. Upgrade to send more.', ['max' => $limit['max']])]);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'kind' => ['required', Rule::in(['bulk', 'drip'])],
            'audience' => ['required', 'array'],
            'audience.type' => ['required', Rule::in(['all', 'segment', 'tags', 'paste'])],
            // Without these, validated() drops them and the launch saw an empty audience (8 Dec 2026).
            'audience.phones' => ['nullable', 'string', 'max:500000'],
            'audience.segment_id' => ['nullable', 'integer'],
            'audience.tags' => ['nullable', 'array'],
            'audience.tags.*' => ['integer'],
            'template_id' => ['nullable', 'required_without:text', 'integer'],
            'text' => ['nullable', 'required_without:template_id', 'string', 'max:4096'],
            'variant_template_id' => ['nullable', 'integer'],
            'variant_split' => ['nullable', 'integer', 'between:10,90'],
            'steps' => ['array', 'max:5'],
            'steps.*.template_id' => ['nullable', 'required_without:steps.*.text', 'integer'],
            'steps.*.text' => ['nullable', 'required_without:steps.*.template_id', 'string', 'max:4096'],
            'steps.*.delay_minutes' => ['required', 'integer', 'min:5', 'max:43200'],
            'settings.coupon_code' => ['nullable', 'string', 'max:60'],
            'settings.offer_end_date' => ['nullable', 'date'],
            'number_ids' => ['required', 'array', 'min:1', 'max:20'],
            'number_ids.*' => ['integer'],
            'settings.min_delay' => ['required', 'integer', 'min:3', 'max:600'],
            'settings.max_delay' => ['required', 'integer', 'gte:settings.min_delay', 'max:900'],
            'settings.per_number_hourly' => ['nullable', 'integer', 'min:1', 'max:5000'],
            'settings.per_number_daily' => ['nullable', 'integer', 'min:1', 'max:50000'],
            'settings.batch_size' => ['nullable', 'integer', 'min:0', 'max:5000'],
            'settings.batch_pause' => ['nullable', 'integer', 'min:0', 'max:240'],
            'settings.window_start' => ['nullable', 'date_format:H:i', 'required_with:settings.window_end'],
            'settings.window_end' => ['nullable', 'date_format:H:i', 'required_with:settings.window_start'],
            'settings.timezone' => ['nullable', 'timezone:all'],
            'settings.stop_on_reply' => ['boolean'],
            'schedule_at' => ['nullable', 'date'],
            'consent' => ['accepted'],
        ], ['consent.accepted' => __('Confirm that these contacts agreed to receive messages from your business.')]);

        $template = ! empty($data['template_id']) ? MessageTemplate::findOrFail($data['template_id']) : null;
        VariableCheck::assert(['text' => $data['text'] ?? null, ...collect($data['steps'] ?? [])->mapWithKeys(fn ($s, $i) => ["steps.$i.text" => $s['text'] ?? null])->all()]);
        $numbers = WaNumber::whereIn('id', $data['number_ids'])->pluck('id');
        if ($numbers->count() !== count(array_unique($data['number_ids']))) {
            throw ValidationException::withMessages(['number_ids' => __('Choose numbers from this workspace.')]);
        }

        $variants = null;
        if ($template && ! empty($data['variant_template_id'])) {
            $b = MessageTemplate::findOrFail($data['variant_template_id']);
            $split = (int) ($data['variant_split'] ?? 50);
            $variants = [['key' => 'A', 'template_id' => $template->id, 'weight' => 100 - $split], ['key' => 'B', 'template_id' => $b->id, 'weight' => $split]];
        }

        $tz = $data['settings']['timezone'] ?? $current->get()->timezone;
        $scheduleAt = ! empty($data['schedule_at']) ? Carbon::parse($data['schedule_at'], $tz)->utc() : null;
        if ($scheduleAt && $scheduleAt->isPast() && $scheduleAt->diffInMinutes(now()) > 1) {
            throw ValidationException::withMessages(['schedule_at' => __('Choose a time in the future.')]);
        }

        $spec = $this->audienceSpec($data['audience']);

        $campaign = DB::transaction(function () use ($data, $template, $variants, $numbers, $tz, $scheduleAt, $spec, $request) {
            $c = Campaign::create([
                'name' => $data['name'],
                'kind' => $data['kind'],
                'status' => 'draft',
                'template_id' => $template?->id,
                'content' => $template ? null : ['text' => $data['text']],
                'variants' => $variants,
                'number_ids' => $numbers->values()->all(),
                'settings' => [...array_filter($data['settings'], fn ($v) => $v !== null && $v !== ''), 'timezone' => $tz],
                'audience' => $spec,
                'scheduled_at' => $scheduleAt,
                'created_by' => $request->user()->id,
            ]);

            if ($data['kind'] === 'drip') {
                // validated() can rebuild the array in rule order: keep the order the user gave.
                $steps = $data['steps'] ?? [];
                ksort($steps);
                foreach (array_values($steps) as $i => $s) {
                    CampaignStep::create(['campaign_id' => $c->id, 'position' => $i + 1, 'template_id' => ! empty($s['template_id']) ? MessageTemplate::findOrFail($s['template_id'])->id : null, 'text' => empty($s['template_id']) ? $s['text'] : null, 'delay_minutes' => $s['delay_minutes']]);
                }
            }

            return $c;
        });

        $result = $audience->build($campaign, $spec);

        if ($result['total'] - $result['skipped'] <= 0) {
            $campaign->recipients()->delete();
            $campaign->steps()->delete();
            $campaign->forceDelete();
            throw ValidationException::withMessages(['audience' => __('Nobody to message: :summary.', ['summary' => AudienceBuilder::summary(AudienceBuilder::breakdown($spec))])]);
        }

        $lifecycle->start($campaign);
        Audit::log('campaign.launched', $campaign, ['recipients' => $result['total'], 'skipped' => $result['skipped'], 'numbers' => count($campaign->number_ids), 'scheduled' => $scheduleAt?->toIso8601String()]);

        return redirect()->route('campaigns.show', $campaign->id)->with('success', $scheduleAt ? __('Campaign scheduled.') : __('Campaign started.'));
    }

    public function show(Request $request, CurrentWorkspace $current, int $campaign): Response
    {
        $c = Campaign::visible()->with(['template', 'creator:id,name'])->findOrFail($campaign)->recount();
        $status = $request->query('status');
        $recipients = CampaignRecipient::where('campaign_id', $c->id)->with(['contact:id,name', 'number:id,name,phone'])
            ->when($status, fn ($q) => $q->where('status', $status))->orderBy('id')->paginate(50)->withQueryString();

        // Per number from the same rows as the header counters: messages (sent/delivered/read) and recipients (replied).
        $replied = CampaignRecipient::where('campaign_id', $c->id)->whereNotNull('replied_at')->whereNotNull('wa_number_id')
            ->selectRaw('wa_number_id, count(*) as replied')->groupBy('wa_number_id')->pluck('replied', 'wa_number_id');
        $perNumber = Message::where('campaign_id', $c->id)->where('direction', 'out')
            ->selectRaw("wa_number_id, sum(status <> 'failed') as sent, sum(delivered_at is not null) as delivered, sum(read_at is not null) as `read`")
            ->groupBy('wa_number_id')->get()->each(fn ($r) => $r->replied = (int) ($replied[$r->wa_number_id] ?? 0));
        $numberNames = WaNumber::withTrashed()->whereIn('id', [...($c->number_ids ?? []), ...$perNumber->pluck('wa_number_id')])->get()->keyBy('id');
        // Per variant: sent/delivered/read from the messages (same source as the header), the rest from recipients.
        $perVariant = $c->variants ? CampaignRecipient::where('campaign_id', $c->id)
            ->selectRaw("variant, count(*) as total, sum(replied_at is not null) as replied, sum(status = 'failed') as failed")
            ->groupBy('variant')->get()->each(function ($row) use ($c) {
                $m = Message::where('messages.campaign_id', $c->id)->where('messages.direction', 'out')
                    ->join('campaign_recipients as r', fn ($j) => $j->on('r.campaign_id', '=', 'messages.campaign_id')->on('r.phone', '=', 'messages.remote_phone'))
                    ->where('r.variant', $row->variant)
                    ->selectRaw("sum(messages.status <> 'failed') as sent, sum(messages.delivered_at is not null) as delivered, sum(messages.read_at is not null) as `read`")->first();
                [$row->sent, $row->delivered, $row->read] = [(int) $m?->sent, (int) $m?->delivered, (int) $m?->read];
            }) : collect();
        $templates = MessageTemplate::withTrashed()->whereIn('id', array_filter([$c->template_id, ...collect($c->variants ?? [])->pluck('template_id'), ...$c->steps()->pluck('template_id')]))->get(['id', 'name'])->keyBy('id');

        return Inertia::render('campaigns/show', [
            'campaign' => [
                ...$c->toCard(),
                'settings' => [...Campaign::DEFAULTS, ...($c->settings ?? [])],
                'template' => $c->template ? ['id' => $c->template->id, 'name' => $c->template->name] : null,
                'content' => $c->content,
                'variants' => collect($c->variants ?? [])->map(fn ($v) => [...$v, 'template' => $templates[$v['template_id']]->name ?? '—']),
                'steps' => $c->steps()->get()->map(fn (CampaignStep $s) => ['position' => $s->position, 'delay_minutes' => $s->delay_minutes, 'template' => $s->template_id ? ($templates[$s->template_id]->name ?? '—') : mb_strimwidth((string) $s->text, 0, 60, '…')]),
                'numbers' => $numberNames->only($c->number_ids ?? [])->map(fn (WaNumber $n) => ['id' => $n->id, 'name' => $n->name, 'phone' => $n->phone, 'status' => $n->status, 'safety' => NumberSafety::health($n, NumberHealth::for(collect([$n]))[$n->id]['health'] ?? null)])->values(),
                'hold' => CampaignRunner::hold($c),
                'safety_pause' => in_array($c->status_reason, ['number_safety', 'number_disconnected'], true) ? NumberSafety::reasonText(
                    $c->status_reason === 'number_safety' ? ($numberNames->only($c->number_ids ?? [])->first(fn (WaNumber $n) => $n->safety_paused_at)?->safety_reason ?? 'number_safety') : 'number_disconnected'
                ) : null,
                'creator' => $c->creator?->name,
                'attachment_resend' => AttachmentResend::offer($c),
            ],
            'perNumber' => $perNumber->map(fn ($r) => ['id' => $r->wa_number_id, 'name' => $numberNames[$r->wa_number_id]->name ?? null, 'phone' => $numberNames[$r->wa_number_id]->phone ?? null, 'sent' => (int) $r->sent, 'delivered' => (int) $r->delivered, 'read' => (int) $r->read, 'replied' => (int) $r->replied]),
            'perVariant' => $perVariant->map(fn ($r) => ['variant' => $r->variant, 'total' => (int) $r->total, 'sent' => (int) $r->sent, 'delivered' => (int) $r->delivered, 'read' => (int) $r->read, 'replied' => (int) $r->replied, 'failed' => (int) $r->failed]),
            'recipients' => $recipients->through(fn (CampaignRecipient $r) => [
                'id' => $r->id, 'phone' => $r->phone, 'name' => $r->contact?->name, 'contact_id' => $r->contact_id, 'variant' => $r->variant, 'status' => $r->status,
                'error' => $r->error, 'step' => $r->step, 'number' => $r->number ? ($r->number->name ?: $r->number->phone) : null,
                'sent_at' => $r->sent_at?->toIso8601String(), 'next_at' => $r->next_at?->toIso8601String(),
            ]),
            'statusCounts' => CampaignRecipient::where('campaign_id', $c->id)->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status'),
            'filter' => $status,
            'canManage' => $request->user()->can('update', $current->get()),
            'navActive' => $c->kind === 'quick' ? '/quick-send' : '/campaigns',
        ]);
    }

    public function action(Request $request, CurrentWorkspace $current, CampaignLifecycle $lifecycle, int $campaign, string $action): RedirectResponse
    {
        $c = Campaign::visible()->findOrFail($campaign);
        // Quick sends can be controlled by their creator; campaigns need a manager.
        abort_unless($request->user()->can('update', $current->get()) || ($c->kind === 'quick' && $c->created_by === $request->user()->id), 403);

        $msg = match ($action) {
            'pause' => $c->status === 'running' || $c->status === 'scheduled' ? tap(__('Campaign paused.'), fn () => $lifecycle->pause($c)) : null,
            'resume' => $c->status === 'paused' ? $this->resume($c, $lifecycle) : null,
            'cancel' => $c->isActive() ? tap(__('Campaign cancelled. Messages already sent are not affected.'), fn () => $lifecycle->cancel($c)) : null,
            'retry' => ($n = $lifecycle->retryFailed($c)) > 0 ? __('Retrying :count failed messages.', ['count' => $n]) : __('Nothing to retry.'),
            default => abort(404),
        };

        if ($msg === null) {
            return back()->withErrors(['campaign' => __('This campaign cannot be :action now.', ['action' => $action])]);
        }

        Audit::log('campaign.'.$action, $c);

        return back()->with('success', $msg);
    }

    /** "Resend attachment to recipients who got text only": the owner decides, nothing is resent by itself. */
    public function resendAttachment(Request $request, CurrentWorkspace $current, int $campaign): RedirectResponse
    {
        $c = Campaign::visible()->findOrFail($campaign);
        abort_unless($request->user()->can('update', $current->get()) || ($c->kind === 'quick' && $c->created_by === $request->user()->id), 403);
        $offer = AttachmentResend::offer($c);
        if (! $offer || $offer['running'] || ! AttachmentResend::start($c)) {
            return back()->withErrors(['campaign' => __('Nothing to resend, or it is already being sent.')]);
        }
        Audit::log('campaign.attachment_resent', $c, ['recipients' => $offer['count'], 'file' => $offer['file']]);

        return back()->with('success', __('Sending :file to :count recipients, one by one.', ['file' => $offer['file'], 'count' => $offer['count']]));
    }

    /**
     * Resume. After a safety pause the customer has seen the warning: count the number's signals
     * again from now. A disconnected number must be reconnected first.
     */
    private function resume(Campaign $c, CampaignLifecycle $lifecycle): string
    {
        $numbers = WaNumber::whereIn('id', $c->number_ids ?? [])->get();
        if ($numbers->contains(fn (WaNumber $n) => in_array($n->status, ['disconnected', 'logged_out'], true))) {
            throw ValidationException::withMessages(['campaign' => __('Reconnect the disconnected number first, then resume.')]);
        }
        $numbers->filter(fn (WaNumber $n) => $n->safety_paused_at)->each(function (WaNumber $n) use ($c) {
            NumberSafety::resume($n);
            Audit::log('number.safety_resumed', $n, ['campaign' => $c->id]);
        });
        $lifecycle->resume($c);

        return __('Campaign resumed.');
    }

    /** Recipients + delivery report (CSV, or XLSX with a summary sheet); big campaigns export in the background. */
    public function export(Request $request, CurrentWorkspace $current, int $campaign): \Symfony\Component\HttpFoundation\Response
    {
        $this->authorize('update', $current->get());
        $c = Campaign::visible()->findOrFail($campaign);
        Audit::log('campaign.exported', $c, ['format' => $request->query('format', 'csv')]);

        return ExportController::respond($request, 'campaign', ['campaign_id' => $c->id]);
    }

    public function destroy(CurrentWorkspace $current, int $campaign): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $c = Campaign::visible()->findOrFail($campaign);

        if ($c->isActive()) {
            return back()->withErrors(['campaign' => __('Cancel the campaign before deleting it.')]);
        }

        $c->delete();
        Audit::log('campaign.deleted', $c, ['name' => $c->name]);

        return redirect()->route('campaigns.index')->with('success', __('Campaign deleted.'));
    }

    /** @return array<string, mixed> */
    private function audienceSpec(array $a): array
    {
        $type = in_array($a['type'] ?? null, ['all', 'segment', 'tags', 'paste'], true) ? $a['type'] : 'all';

        return match ($type) {
            'segment' => ['type' => 'segment', 'segment_id' => (int) ($a['segment_id'] ?? 0) ?: throw ValidationException::withMessages(['audience' => __('Choose a segment.')])],
            'tags' => ['type' => 'tags', 'filters' => ['tags' => array_values(array_filter(array_map('intval', (array) ($a['tags'] ?? []))))] + (empty($a['tags']) ? throw ValidationException::withMessages(['audience' => __('Choose at least one tag.')]) : [])],
            'paste' => ['type' => 'paste', 'phones' => [mb_substr((string) ($a['phones'] ?? ''), 0, 500000)]],
            default => ['type' => 'all', 'all' => true],
        };
    }

    /** @return array{used: int, max: int}|null */
    private function monthlyLimit(CurrentWorkspace $current): ?array
    {
        $max = $current->get()->limit('max_campaigns_month');

        return $max === null ? null : ['used' => Campaign::whereIn('kind', ['bulk', 'drip'])->where('created_at', '>=', now()->startOfMonth())->count(), 'max' => $max];
    }
}
