<?php

namespace App\Http\Controllers\App\Contacts;

use App\Http\Controllers\App\Crm\PipelineController;
use App\Http\Controllers\Controller;
use App\Jobs\CheckWhatsAppNumbers;
use App\Models\AuditLog;
use App\Models\CampaignRecipient;
use App\Models\Company;
use App\Models\Contact;
use App\Models\ContactNote;
use App\Models\ContactTask;
use App\Models\Conversation;
use App\Models\CustomField;
use App\Models\Deal;
use App\Models\DealActivity;
use App\Models\DealFile;
use App\Models\FlowSession;
use App\Models\LifecycleStage;
use App\Models\MarketingLead;
use App\Models\Media;
use App\Models\Message;
use App\Models\Pipeline;
use App\Models\SavedView;
use App\Models\Segment;
use App\Models\Tag;
use App\Models\WaNumber;
use App\Support\Audit;
use App\Support\Contacts\ContactFilter;
use App\Support\Crm\ContactDeals;
use App\Support\Crm\CrmSettings;
use App\Support\Crm\LeadScore;
use App\Support\Marketing\LeadDetails;
use App\Support\Permissions\WorkspacePermissions;
use App\Support\Phone;
use App\Support\Safety\Safety;
use App\Support\SpreadsheetSafe;
use App\Support\Tenancy\CurrentWorkspace;
use App\Support\Time;
use App\Support\Usage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Contacts CRM. Everything is loaded through the workspace scope by id (no route-model binding),
 * so another workspace's contact is a 404. Any member can view and work contacts; deleting,
 * exporting, importing, merging and managing fields/tags/stages need owner or admin.
 */
class ContactController extends Controller
{
    private const SORTS = ['name', 'phone', 'created_at', 'last_message_at', 'score'];

    /** Columns for export (column picker). */
    public const EXPORT_COLUMNS = ['phone', 'name', 'email', 'company', 'stage', 'owner', 'tags', 'status', 'on_whatsapp', 'score', 'heat', 'source', 'open_deals', 'last_message_at', 'last_incoming_at', 'created_at'];

    public function index(Request $request, CurrentWorkspace $current): Response
    {
        $filters = ContactFilter::clean($request->query());
        $segmentId = $request->integer('segment') ?: null;
        $sort = in_array($request->query('sort'), self::SORTS, true) ? $request->query('sort') : 'created_at';
        $dir = $request->query('dir') === 'asc' ? 'asc' : 'desc';

        $query = $this->filtered($filters, $segmentId)->with(['tags', 'stage', 'owner']);
        $sort === 'name' ? $query->orderByRaw('name is null')->orderBy('name', $dir) : $query->orderBy($sort, $dir);

        $page = $query->orderBy('id', $dir)->paginate(25)->withQueryString();
        $badges = ContactDeals::badges($page->getCollection()->pluck('id'));

        return Inertia::render('contacts/index', [
            'contacts' => $page->through(fn (Contact $c) => [...$c->toRow(), 'deals' => $badges[$c->id] ?? []]),
            'filters' => [...$filters, 'segment' => $segmentId, 'sort' => $sort, 'dir' => $dir],
            'counts' => [
                'all' => Contact::count(),
                'subscribed' => Contact::visible()->whereNull('opted_out_at')->count(),
                'opted_out' => Contact::visible()->whereNotNull('opted_out_at')->count(),
            ],
            ...$this->lookups($current),
            'savedViews' => SavedView::forPage('contacts', $request->user()->id),
            'scoreRules' => Arr::only(CrmSettings::get($current->get(), 'score'), ['hot', 'warm']),
            'sources' => array_values(array_unique([...PipelineController::SOURCES, ...Contact::query()->whereNotNull('source')->distinct()->limit(30)->pluck('source')->all()])),
            'companies' => Company::orderBy('name')->limit(300)->get(['id', 'name']),
            'exportColumns' => self::EXPORT_COLUMNS,
            'canPipeline' => $current->get()->hasFeature('crm_pipeline') && WorkspacePermissions::can($request->user(), $current->get(), 'pipeline'),
        ]);
    }

    public function pipeline(Request $request, CurrentWorkspace $current): Response
    {
        // Filters are saved per user: a plain visit brings back the last ones, ?reset=1 clears them.
        $filters = ContactDeals::rememberFilters($request->user(), $current->id(), 'contacts_board', ContactFilter::clean($request->query()), $request->boolean('reset'));
        $stages = LifecycleStage::ordered();
        $load = fn (Builder $q) => $q->with(['tags', 'stage', 'owner'])->latest('updated_at')->limit(50)->get();
        $columns = $stages->map(fn (LifecycleStage $s) => [
            'id' => (string) $s->id,
            'title' => $s->name,
            'tone' => $s->color,
            'total' => $this->filtered($filters)->where('lifecycle_stage_id', $s->id)->count(),
            'items' => $load($this->filtered($filters)->where('lifecycle_stage_id', $s->id)),
        ]);
        $columns->prepend([
            'id' => 'none',
            'title' => __('No stage'),
            'tone' => '#94a3b8',
            'total' => $this->filtered($filters)->whereNull('lifecycle_stage_id')->count(),
            'items' => $load($this->filtered($filters)->whereNull('lifecycle_stage_id')),
        ]);
        $ids = $columns->flatMap(fn ($c) => $c['items']->pluck('id'));
        $badges = ContactDeals::badges($ids);
        $chats = ContactDeals::chats($ids);
        $columns = $columns->map(fn ($c) => [...$c, 'items' => $c['items']->map(fn (Contact $x) => [
            ...$x->toRow(),
            'deals' => $badges[$x->id] ?? [],
            'unread' => $chats[$x->id]['unread'] ?? 0,
            'preview' => $chats[$x->id]['preview'] ?? null,
        ])->values()]);
        $ws = $current->get();
        $pipelineOn = $ws->hasFeature('crm_pipeline') && WorkspacePermissions::can($request->user(), $ws, 'pipeline');

        return Inertia::render('contacts/pipeline', [
            'columns' => $columns->values(),
            'filters' => $filters,
            'pipelines' => $pipelineOn ? Pipeline::orderBy('sort')->orderBy('id')->get(['id', 'name']) : [],
            'canPipeline' => $pipelineOn,
            'sources' => Contact::query()->whereNotNull('source')->distinct()->limit(30)->pluck('source'),
            'leadSources' => ContactFilter::leadSourceOptions(),
            ...$this->lookups($current),
        ]);
    }

    public function show(Request $request, CurrentWorkspace $current, int $contact): Response
    {
        return Inertia::render('contacts/show', $this->showProps($request, $current, Contact::visible()->with(['tags', 'stage', 'owner'])->findOrFail($contact)));
    }

    /**
     * The same props as the contact page, as JSON, for the contact drawer on boards and lists
     * (resources/js/components/contacts/contact-drawer.tsx). ?contact=<id> or ?deal=<id> (opens that deal's contact).
     */
    public function panel(Request $request, CurrentWorkspace $current): JsonResponse
    {
        $data = $request->validate(['contact' => ['required_without:deal', 'nullable', 'integer'], 'deal' => ['required_without:contact', 'nullable', 'integer']]);
        $dealId = isset($data['deal']) ? (int) $data['deal'] : null;
        $contactId = $dealId ? Deal::whereKey($dealId)->value('contact_id') : (int) $data['contact'];
        abort_unless($contactId, 404);
        $row = Contact::visible()->with(['tags', 'stage', 'owner'])->findOrFail($contactId);

        return response()->json(['contact_id' => $row->id, 'deal_id' => $dealId, 'props' => $this->showProps($request, $current, $row)]);
    }

    /** @return array<string, mixed> */
    public function showProps(Request $request, CurrentWorkspace $current, Contact $row): array
    {
        $messages = Message::query()->with('number:id,name,phone')
            ->where(fn (Builder $q) => $q->where('contact_id', $row->id)->orWhere('remote_phone', $row->phone))
            ->latest('id')->limit(100)->get();

        return [
            'safety' => Safety::card($row),
            'contact' => [
                ...$row->toRow(),
                'custom_fields' => (object) ($row->custom_fields ?? []),
                'opted_in_at' => $row->opted_in_at?->toIso8601String(),
                'opt_in_source' => $row->opt_in_source,
                'opted_out_at' => $row->opted_out_at?->toIso8601String(),
                'opt_out_source' => $row->opt_out_source,
                'wa_checked_at' => $row->wa_checked_at?->toIso8601String(),
            ],
            'messages' => $messages->map(fn (Message $m) => [
                'id' => $m->id,
                'direction' => $m->direction,
                'type' => $m->type,
                'body' => $m->body,
                'status' => $m->status,
                'source' => $m->source,
                'number' => $m->number ? ($m->number->name ?: $m->number->phone) : null,
                'created_at' => $m->created_at->toIso8601String(),
            ]),
            'stats' => [
                'sent' => Message::where('contact_id', $row->id)->where('direction', 'out')->count(),
                'received' => Message::where('contact_id', $row->id)->where('direction', 'in')->count(),
                'campaigns' => Message::where('contact_id', $row->id)->where('source', 'campaign')->count(),
            ],
            'notes' => $row->notes()->with(['user:id,name', 'deal:id,title'])->latest()->get()->map(fn (ContactNote $n) => [
                'id' => $n->id, 'body' => $n->body, 'user' => $n->user?->name, 'user_id' => $n->user_id, 'created_at' => $n->created_at->toIso8601String(),
                'deal' => $n->deal ? ['id' => $n->deal->id, 'title' => $n->deal->title] : null,
            ]),
            'lead' => LeadDetails::forContact($row),
            'tasks' => $row->tasks()->with('assignee:id,name')->orderByRaw('done_at is not null')->orderBy('due_at')->get()->map(fn (ContactTask $t) => [
                'id' => $t->id, 'title' => $t->title, 'due_at' => $t->due_at?->toIso8601String(), 'done' => $t->done_at !== null, 'assignee' => $t->assignee?->only(['id', 'name']),
            ]),
            'activity' => AuditLog::where('workspace_id', $current->id())->where('subject_type', 'Contact')->where('subject_id', $row->id)
                ->with('actor:id,name')->latest('id')->limit(30)->get()->map(fn (AuditLog $a) => [
                    'id' => $a->id, 'action' => $a->action, 'actor' => $a->actor?->name, 'created_at' => $a->created_at->toIso8601String(),
                ]),
            ...$this->lookups($current),
            ...$this->crm($request, $current, $row, $messages),
        ];
    }

    /** Inline edit of one CRM attribute (Live Chat panel, contact header): owner, stage, company, tags or a custom field. */
    public function inline(Request $request, CurrentWorkspace $current, int $contact): RedirectResponse|JsonResponse
    {
        $row = Contact::visible()->findOrFail($contact);
        $data = $request->validate([
            'owner_id' => ['sometimes', 'nullable', 'integer'],
            'lifecycle_stage_id' => ['sometimes', 'nullable', 'integer'],
            'company_id' => ['sometimes', 'nullable', 'integer'],
            'name' => ['sometimes', 'nullable', 'string', 'max:150'],
            'email' => ['sometimes', 'nullable', 'email', 'max:191'],
            'tags' => ['sometimes', 'array', 'max:50'], 'tags.*' => ['integer'],
            'field' => ['sometimes', 'string', 'max:50'],
            'value' => ['nullable'],
        ]);
        if (array_key_exists('owner_id', $data)) {
            abort_if($data['owner_id'] && ! $current->get()->users()->whereKey($data['owner_id'])->exists(), 422);
            $row->owner_id = $data['owner_id'];
        }
        if (array_key_exists('lifecycle_stage_id', $data)) {
            $row->lifecycle_stage_id = $data['lifecycle_stage_id'] ? LifecycleStage::findOrFail($data['lifecycle_stage_id'])->id : null;
        }
        if (array_key_exists('company_id', $data)) {
            $company = $data['company_id'] ? Company::findOrFail($data['company_id']) : null;
            $row->forceFill(['company_id' => $company?->id, 'company' => $company?->name ?? $row->company]);
        }
        foreach (['name', 'email'] as $k) {
            array_key_exists($k, $data) && $row->{$k} = $data[$k];
        }
        if (isset($data['field'])) {
            $def = CustomField::where('key', $data['field'])->firstOrFail();
            $row->custom_fields = [...($row->custom_fields ?? []), $def->key => $def->type === 'checkbox' ? (bool) ($data['value'] ?? false) : ($data['value'] === '' ? null : $data['value'])];
        }
        $row->save();
        if (array_key_exists('tags', $data)) {
            $row->tags()->sync(Tag::whereIn('id', $data['tags'])->pluck('id'));
        }
        Audit::log('contact.updated', $row, ['fields' => array_keys($data)]);

        return $request->wantsJson() ? response()->json(['contact' => $row->fresh(['tags', 'stage', 'owner'])->toRow()]) : back();
    }

    /** 360° view extras: deals, campaigns, files, merged timeline, lead score, quick-action lookups. @return array<string, mixed> */
    private function crm(Request $request, CurrentWorkspace $current, Contact $row, $messages): array
    {
        $ws = $current->get();
        $crm = CrmSettings::for($ws);
        $deals = Deal::where('contact_id', $row->id)->with(['stage', 'owner:id,name', 'tags', 'contact'])->latest('id')->get();
        $pipelineOn = $ws->hasFeature('crm_pipeline') && WorkspacePermissions::can($request->user(), $ws, 'pipeline');
        $pipeline = $pipelineOn ? Pipeline::ensureDefault()->load('stages') : null;
        $campaigns = CampaignRecipient::where('contact_id', $row->id)->with('campaign:id,name,kind,status')->latest('id')->limit(50)->get();
        $media = Media::whereIn('id', Message::where('contact_id', $row->id)->whereNotNull('media_id')->pluck('media_id'))
            ->orWhereIn('id', DealFile::whereIn('deal_id', $deals->pluck('id'))->pluck('media_id'))->latest('id')->limit(60)->get();

        $timeline = collect()
            ->concat($messages->map(fn (Message $m) => ['id' => 'm'.$m->id, 'kind' => 'message', 'at' => $m->created_at?->toIso8601String(), 'user' => null, 'data' => ['direction' => $m->direction, 'body' => Str::limit($m->label(), 400), 'interactive' => $m->interactive, 'source' => $m->source, 'status' => $m->status]]))
            ->concat($row->notes()->with('user:id,name')->latest()->limit(50)->get()->map(fn (ContactNote $n) => ['id' => 'n'.$n->id, 'kind' => 'note', 'at' => $n->created_at?->toIso8601String(), 'user' => $n->user?->name, 'data' => ['body' => $n->body, 'deal_id' => $n->deal_id, 'deal' => $n->deal_id ? $deals->firstWhere('id', $n->deal_id)?->title : null]]))
            ->concat($row->tasks()->latest()->limit(50)->get()->map(fn (ContactTask $t) => ['id' => 't'.$t->id, 'kind' => $t->done_at ? 'task_done' : 'task', 'at' => ($t->done_at ?? $t->created_at)?->toIso8601String(), 'user' => null, 'data' => ['title' => $t->title, 'due_at' => $t->due_at?->toIso8601String()]]))
            ->concat(DealActivity::whereIn('deal_id', $deals->pluck('id'))->whereIn('type', ['created', 'stage', 'won', 'lost', 'quotation', 'payment', 'reopened'])->with('user:id,name')->latest('id')->limit(60)->get()
                ->map(fn (DealActivity $a) => ['id' => 'd'.$a->id, 'kind' => 'deal_'.$a->type, 'at' => $a->created_at?->toIso8601String(), 'user' => $a->user?->name, 'data' => [...($a->data ?? []), 'deal' => $deals->firstWhere('id', $a->deal_id)?->title, 'deal_id' => $a->deal_id]]))
            ->sortByDesc('at')->values()->take(200)->all();

        return [
            'crm' => [
                'score' => (int) $row->score, 'heat' => LeadScore::label((int) $row->score, $crm['score']), 'source' => $row->source,
                'company_id' => $row->company_id, 'company_name' => $row->companyRecord?->name, 'last_incoming_at' => $row->last_incoming_at?->toIso8601String(),
                'conversation_id' => Conversation::where('contact_id', $row->id)->latest('last_message_at')->value('id'),
            ],
            'deals' => $deals->map(fn ($d) => [...$d->toCard(), 'pipeline' => Pipeline::find($d->pipeline_id)?->name])->values(),
            'campaigns' => $campaigns->map(fn (CampaignRecipient $r) => ['id' => $r->id, 'campaign_id' => $r->campaign_id, 'name' => $r->campaign?->name, 'kind' => $r->campaign?->kind, 'status' => $r->status, 'sent_at' => $r->sent_at?->toIso8601String(), 'read_at' => $r->read_at?->toIso8601String(), 'replied_at' => $r->replied_at?->toIso8601String()]),
            'files' => $media->map->toCard()->values(),
            'timeline' => $timeline,
            'pipeline' => $pipeline ? ['id' => $pipeline->id, 'stages' => $pipeline->stages->map->only(['id', 'name', 'color', 'probability', 'type'])] : null,
            'currency' => $crm['currency'],
            'sources' => PipelineController::SOURCES,
            'companies' => Company::orderBy('name')->limit(300)->get(['id', 'name']),
        ];
    }

    public function store(Request $request, CurrentWorkspace $current): RedirectResponse
    {
        $data = $this->validated($request, $current);
        $this->ensureCapacity($current, 1);

        $existing = Contact::withTrashed()->where('phone', $data['phone'])->first();

        if ($existing && ! $existing->trashed()) {
            throw ValidationException::withMessages(['phone' => __('A contact with this number already exists.')]);
        }

        $contact = DB::transaction(function () use ($existing, $data) {
            $attrs = collect($data)->except(['tags', 'fields'])->all() + ['source' => 'manual', 'custom_fields' => $data['fields'] ?: null];
            $contact = $existing ? tap($existing)->restore() : new Contact;
            $contact->fill($attrs)->save();
            $contact->tags()->sync($data['tags']);

            return $contact;
        });
        Audit::log('contact.created', $contact, ['phone' => $contact->phone]);

        return redirect()->route('contacts.show', $contact->id)->with('success', __('Contact added.'));
    }

    public function update(Request $request, CurrentWorkspace $current, int $contact): RedirectResponse
    {
        $row = Contact::visible()->findOrFail($contact);
        $data = $this->validated($request, $current, $row);

        DB::transaction(function () use ($row, $data) {
            $row->fill(collect($data)->except(['tags', 'fields'])->all() + ['custom_fields' => $data['fields'] ?: null])->save();
            $row->tags()->sync($data['tags']);
        });
        Audit::log('contact.updated', $row, ['fields' => array_keys($row->getChanges())]);

        return back()->with('success', __('Contact saved.'));
    }

    /** Kanban drag & drop. */
    public function stage(Request $request, int $contact): RedirectResponse
    {
        $row = Contact::visible()->findOrFail($contact);
        $stage = $request->validate(['stage' => ['nullable']])['stage'] ?? null;
        $stageId = $stage === null || $stage === 'none' ? null : LifecycleStage::findOrFail((int) $stage)->id;

        $row->forceFill(['lifecycle_stage_id' => $stageId])->save();
        Audit::log('contact.stage_changed', $row, ['stage_id' => $stageId]);

        return back();
    }

    public function opt(Request $request, int $contact): RedirectResponse
    {
        $row = Contact::visible()->findOrFail($contact);
        $data = $request->validate(['status' => ['required', Rule::in(['in', 'out'])], 'source' => ['nullable', 'string', 'max:40']]);

        $data['status'] === 'out' ? $row->optOut('manual') : $row->optIn($data['source'] ?? 'manual');
        Audit::log($data['status'] === 'out' ? 'contact.opted_out' : 'contact.opted_in', $row, ['source' => $data['status'] === 'out' ? 'manual' : ($data['source'] ?? 'manual')]);

        return back()->with('success', $data['status'] === 'out' ? __('Contact opted out. They will not receive messages.') : __('Contact opted in.'));
    }

    public function destroy(Request $request, CurrentWorkspace $current, int $contact): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $row = Contact::visible()->findOrFail($contact);
        $row->delete();
        Audit::log('contact.deleted', $row, ['phone' => $row->phone]);

        return redirect()->route('contacts.index')->with('success', __('Contact deleted.'));
    }

    /** Bulk actions on selected ids, or on everything matching the current filters ("all"). */
    public function bulk(Request $request, CurrentWorkspace $current): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['tag', 'untag', 'stage', 'owner', 'delete', 'opt_out', 'opt_in', 'check_whatsapp', 'segment', 'set_field'])],
            'field' => ['required_if:action,set_field', 'nullable', 'string', 'max:60'],
            'ids' => ['array', 'max:5000'],
            'ids.*' => ['integer'],
            'all' => ['boolean'],
            'filters' => ['array'],
            'value' => ['nullable'],
        ]);

        if ($data['action'] === 'delete') {
            $this->authorize('update', $current->get());
        }

        $query = ! empty($data['all']) ? $this->filtered(ContactFilter::clean($data['filters'] ?? [])) : Contact::visible()->whereIn('id', $data['ids'] ?? []);
        $ids = $query->pluck('id');
        $value = $data['value'] ?? null;

        if ($ids->isEmpty()) {
            return back();
        }

        $message = match ($data['action']) {
            'tag', 'untag' => (function () use ($ids, $value, $data) {
                $tag = Tag::findOrFail((int) $value);
                $data['action'] === 'tag'
                    ? DB::table('contact_tag')->insertOrIgnore($ids->map(fn ($id) => ['contact_id' => $id, 'tag_id' => $tag->id])->all())
                    : DB::table('contact_tag')->where('tag_id', $tag->id)->whereIn('contact_id', $ids)->delete();

                return $data['action'] === 'tag' ? __('Tag added to :count contacts.', ['count' => $ids->count()]) : __('Tag removed from :count contacts.', ['count' => $ids->count()]);
            })(),
            'stage' => (function () use ($ids, $value) {
                $stageId = $value === null || $value === 'none' ? null : LifecycleStage::findOrFail((int) $value)->id;
                Contact::whereIn('id', $ids)->update(['lifecycle_stage_id' => $stageId, 'stage_auto' => false]);

                return __(':count contacts moved.', ['count' => $ids->count()]);
            })(),
            'owner' => (function () use ($ids, $value, $current) {
                $ownerId = $value === null || $value === 'none' ? null : (int) $value;
                abort_if($ownerId !== null && ! $current->get()->users()->whereKey($ownerId)->exists(), 422);
                Contact::whereIn('id', $ids)->update(['owner_id' => $ownerId]);

                return __('Owner set for :count contacts.', ['count' => $ids->count()]);
            })(),
            'opt_out' => tap(__(':count contacts opted out.', ['count' => $ids->count()]), fn () => Contact::whereIn('id', $ids)->whereNull('opted_out_at')->update(['opted_out_at' => now(), 'opt_out_source' => 'manual'])),
            'opt_in' => tap(__(':count contacts opted in.', ['count' => $ids->count()]), fn () => Contact::whereIn('id', $ids)->update(['opted_out_at' => null, 'opt_out_source' => null, 'opted_in_at' => now(), 'opt_in_source' => 'manual'])),
            'segment' => (function () use ($ids, $value) {
                $segment = Segment::where('type', 'static')->findOrFail((int) $value);
                DB::table('contact_segment')->insertOrIgnore($ids->map(fn ($id) => ['segment_id' => $segment->id, 'contact_id' => $id])->all());

                return __(':count contacts added to :name.', ['count' => $ids->count(), 'name' => $segment->name]);
            })(),
            'check_whatsapp' => $this->queueCheck($current, $ids->all()),
            'set_field' => $this->bulkSetField($ids->all(), (string) $data['field'], $value),
            'delete' => tap(__(':count contacts deleted.', ['count' => $ids->count()]), fn () => Contact::whereIn('id', $ids)->delete()),
        };

        Audit::log('contact.bulk_'.$data['action'], null, ['count' => $ids->count(), 'value' => is_scalar($value) ? $value : null]);

        return back()->with('success', $message);
    }

    /** Contacts sharing an email or a name (phones are unique), for the merge tool. */
    public function duplicates(CurrentWorkspace $current): Response
    {
        $this->authorize('update', $current->get());
        $groups = collect();

        foreach (['email', 'name'] as $col) {
            $values = Contact::visible()->whereNotNull($col)->where($col, '!=', '')->groupBy($col)->havingRaw('count(*) > 1')->limit(50)->pluck($col);

            foreach ($values as $v) {
                $groups->push(['key' => $col.':'.$v, 'by' => $col, 'value' => $v, 'contacts' => Contact::visible()->with(['tags', 'stage', 'owner'])->where($col, $v)->orderBy('id')->limit(10)->get()->map->toRow()]);
            }
        }

        return Inertia::render('contacts/duplicates', ['groups' => $groups->unique(fn ($g) => $g['contacts']->pluck('id')->join(','))->values()]);
    }

    public function merge(Request $request, CurrentWorkspace $current): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $data = $request->validate(['primary' => ['required', 'integer'], 'ids' => ['required', 'array', 'min:1', 'max:20'], 'ids.*' => ['integer']]);

        $primary = Contact::visible()->findOrFail($data['primary']);
        $others = Contact::visible()->whereIn('id', array_diff($data['ids'], [$primary->id]))->get();

        DB::transaction(function () use ($primary, $others) {
            foreach ($others as $o) {
                foreach (['name', 'email', 'company', 'lifecycle_stage_id', 'owner_id', 'opted_in_at', 'opt_in_source'] as $f) {
                    $primary->{$f} ??= $o->{$f};
                }
                $primary->custom_fields = ($primary->custom_fields ?? []) + ($o->custom_fields ?? []);
                if ($o->opted_out_at && ! $primary->opted_out_at) {
                    $primary->opted_out_at = $o->opted_out_at; // an opt-out always survives a merge
                    $primary->opt_out_source = $o->opt_out_source;
                }
                $primary->last_message_at = max($primary->last_message_at, $o->last_message_at);

                DB::table('contact_tag')->insertOrIgnore(DB::table('contact_tag')->where('contact_id', $o->id)->pluck('tag_id')->map(fn ($t) => ['contact_id' => $primary->id, 'tag_id' => $t])->all());
                DB::table('contact_segment')->insertOrIgnore(DB::table('contact_segment')->where('contact_id', $o->id)->pluck('segment_id')->map(fn ($s) => ['contact_id' => $primary->id, 'segment_id' => $s])->all());
                // Everything that belonged to the merged contact moves to the kept one (unique keys are per phone, so nothing collides).
                ContactNote::where('contact_id', $o->id)->update(['contact_id' => $primary->id]);
                ContactTask::where('contact_id', $o->id)->update(['contact_id' => $primary->id]);
                Message::where('contact_id', $o->id)->update(['contact_id' => $primary->id]);
                Conversation::where('contact_id', $o->id)->update(['contact_id' => $primary->id]);
                CampaignRecipient::where('contact_id', $o->id)->update(['contact_id' => $primary->id]);
                FlowSession::where('contact_id', $o->id)->update(['contact_id' => $primary->id]);
                MarketingLead::where('contact_id', $o->id)->update(['contact_id' => $primary->id]);
                foreach (Deal::where('contact_id', $o->id)->get() as $deal) {
                    $deal->forceFill(['contact_id' => $primary->id])->save();
                    $deal->log('contact_merged', ['from' => $o->name ?: '+'.$o->phone, 'to' => $primary->name ?: '+'.$primary->phone]);
                }
                ContactNote::create(['contact_id' => $primary->id, 'user_id' => auth()->id(), 'body' => __('Merged from :name (+:phone).', ['name' => $o->name ?? '—', 'phone' => $o->phone])]);
                $o->delete();
            }
            $primary->save();
        });
        rescue(fn () => LeadScore::recalc($primary->fresh()));
        Audit::log('contact.merged', $primary, ['merged' => $others->pluck('id')->all()]);

        return redirect()->route('contacts.show', $primary->id)->with('success', __(':count contacts merged.', ['count' => $others->count()]));
    }

    /** Export the filtered contacts: chosen columns (default all) + custom fields, as CSV or XLSX. */
    public function export(Request $request, CurrentWorkspace $current): StreamedResponse
    {
        $this->authorize('update', $current->get());
        $filters = ContactFilter::clean($request->query());
        $query = $this->filtered($filters, $request->integer('segment') ?: null)->with(['tags', 'stage', 'owner'])->withCount(['deals as open_deals' => fn ($d) => $d->where('status', 'open')])->orderBy('id');
        $fields = CustomField::orderBy('sort')->get();
        $wanted = array_values(array_filter((array) $request->query('columns', []), 'is_string'));
        $columns = $wanted ? array_values(array_intersect(self::EXPORT_COLUMNS, $wanted)) : self::EXPORT_COLUMNS;
        $customs = $wanted ? $fields->filter(fn ($f) => in_array('custom.'.$f->key, $wanted, true))->values() : $fields;
        $xlsx = $request->query('format') === 'xlsx';
        $rules = CrmSettings::get($current->get(), 'score');
        Audit::log('contact.exported', null, ['count' => (clone $query)->count(), 'filters' => $filters, 'format' => $xlsx ? 'xlsx' : 'csv', 'columns' => count($columns) + $customs->count()]);

        $row = function (Contact $c) use ($columns, $customs, $rules) {
            $vals = array_map(fn ($col) => match ($col) {
                'phone' => '+'.$c->phone, 'stage' => $c->stage?->name, 'owner' => $c->owner?->name, 'tags' => $c->tags->pluck('name')->join('; '),
                'status' => $c->opted_out_at ? 'opted_out' : 'subscribed', 'on_whatsapp' => $c->on_whatsapp === null ? '' : ($c->on_whatsapp ? 'yes' : 'no'),
                'heat' => LeadScore::label((int) $c->score, $rules), 'open_deals' => (int) $c->open_deals,
                'last_message_at', 'last_incoming_at', 'created_at' => Time::export($c->{$col}),
                default => $c->{$col},
            }, $columns);
            foreach ($customs as $f) {
                $v = $c->custom_fields[$f->key] ?? null;
                $vals[] = is_bool($v) ? ($v ? 'yes' : 'no') : $v;
            }

            return SpreadsheetSafe::row($vals);
        };
        $header = [...$columns, ...$customs->pluck('key')->all()];
        $name = 'contacts-'.now()->format('Y-m-d');

        if ($xlsx) {
            return response()->streamDownload(function () use ($query, $header, $row) {
                $writer = new Writer;
                $writer->openToFile('php://output');
                $writer->addRow(Row::fromValues($header));
                $query->chunkById(1000, function ($rows) use ($writer, $row) {
                    foreach ($rows as $c) {
                        $writer->addRow(Row::fromValues(array_map(fn ($v) => $v === null ? '' : $v, $row($c))));
                    }
                });
                $writer->close();
            }, $name.'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
        }

        return response()->streamDownload(function () use ($query, $header, $row) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $header, escape: '');
            $query->chunkById(1000, function ($rows) use ($out, $row) {
                foreach ($rows as $c) {
                    fputcsv($out, $row($c), escape: '');
                }
            });
            fclose($out);
        }, $name.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function queueCheck(CurrentWorkspace $current, array $ids): string
    {
        $number = WaNumber::where('status', 'connected')->first();

        if (! $number) {
            throw ValidationException::withMessages(['action' => __('Connect a WhatsApp number first to check contacts.')]);
        }

        CheckWhatsAppNumbers::dispatch($current->id(), $number->id, $ids);

        return __('Checking :count contacts on WhatsApp. Results appear in a few minutes.', ['count' => count($ids)]);
    }

    private function filtered(array $filters, ?int $segmentId = null): Builder
    {
        $q = ContactFilter::apply(Contact::visible(), $filters);

        if ($segmentId) {
            $q->whereIn('contacts.id', Segment::findOrFail($segmentId)->contactsQuery()->select('contacts.id'));
        }

        return $q;
    }

    private function ensureCapacity(CurrentWorkspace $current, int $adding): void
    {
        $limit = $current->get()->planLimits()['max_contacts'] ?? null;

        if ($limit !== null && Usage::for($current->get())['contacts'] + $adding > $limit) {
            throw ValidationException::withMessages(['phone' => __('Your plan allows :limit contacts. Upgrade to add more.', ['limit' => $limit])]);
        }
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, CurrentWorkspace $current, ?Contact $row = null): array
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:30'],
            'name' => ['nullable', 'string', 'max:150'],
            'email' => ['nullable', 'email', 'max:191'],
            'company' => ['nullable', 'string', 'max:150'],
            'company_id' => ['nullable', 'integer'],
            'lifecycle_stage_id' => ['nullable', 'integer'],
            'owner_id' => ['nullable', 'integer'],
            'tags' => ['array', 'max:50'],
            'tags.*' => ['integer'],
            'fields' => ['array'],
        ]);

        $data['phone'] = Phone::normalize($data['phone']) ?? throw ValidationException::withMessages(['phone' => __('Enter a valid phone number with country code, e.g. +91 98765 43210.')]);

        if ($row && $data['phone'] !== $row->phone && Contact::withTrashed()->where('phone', $data['phone'])->exists()) {
            throw ValidationException::withMessages(['phone' => __('A contact with this number already exists.')]);
        }

        $data['lifecycle_stage_id'] = isset($data['lifecycle_stage_id']) ? LifecycleStage::findOrFail($data['lifecycle_stage_id'])->id : null;
        if (array_key_exists('company_id', $data)) {
            $company = $data['company_id'] ? Company::findOrFail($data['company_id']) : null;
            $data['company_id'] = $company?->id;
            $company && blank($data['company'] ?? null) && $data['company'] = $company->name;
        }

        if (isset($data['owner_id']) && ! $current->get()->users()->whereKey($data['owner_id'])->exists()) {
            throw ValidationException::withMessages(['owner_id' => __('Choose a member of this workspace.')]);
        }

        $data['tags'] = Tag::whereIn('id', $data['tags'] ?? [])->pluck('id')->all();
        $values = [];

        foreach (CustomField::all() as $field) {
            $v = $field->cast($data['fields'][$field->key] ?? null);
            if ($v !== null) {
                $values[$field->key] = $v;
            }
        }
        $data['fields'] = $values;

        return $data;
    }

    /** @return array<string, mixed> */
    /** Bulk edit one field (company, linked company, source, email domain-less fields, or a custom field). */
    private function bulkSetField(array $ids, string $field, mixed $value): string
    {
        $value = is_string($value) ? trim($value) : $value;
        $value = $value === '' ? null : $value;
        if (str_starts_with($field, 'custom.')) {
            $def = CustomField::where('key', substr($field, 7))->firstOrFail();
            $v = validator(['v' => $value], ['v' => ['nullable', ...match ($def->type) {
                'number' => ['numeric'], 'date' => ['date'], 'checkbox' => ['boolean'], 'dropdown' => [Rule::in($def->options ?? [])], default => ['string', 'max:500'],
            }]])->validate()['v'];
            Contact::whereIn('id', $ids)->get()->each(fn (Contact $c) => $c->forceFill(['custom_fields' => [...($c->custom_fields ?? []), $def->key => $def->type === 'checkbox' ? (bool) $v : $v]])->save());
        } else {
            $rules = ['company' => ['nullable', 'string', 'max:150'], 'company_id' => ['nullable', 'integer'], 'source' => ['nullable', 'string', 'max:32', 'regex:/^[a-z_]+$/']];
            abort_unless(isset($rules[$field]), 422, __('This field cannot be bulk edited.'));
            $v = validator(['v' => $value], ['v' => $rules[$field]])->validate()['v'];
            if ($field === 'company_id' && $v) {
                $company = Company::findOrFail((int) $v);
                Contact::whereIn('id', $ids)->update(['company_id' => $company->id, 'company' => $company->name]);
            } else {
                Contact::whereIn('id', $ids)->update([$field => $v]);
            }
        }
        Audit::log('contact.bulk_set_field', null, ['field' => $field, 'count' => count($ids)]);

        return __(':field updated for :count contacts.', ['field' => $field, 'count' => count($ids)]);
    }

    private function lookups(CurrentWorkspace $current): array
    {
        return [
            'tags' => Tag::orderBy('name')->get(['id', 'name', 'color']),
            'stages' => LifecycleStage::ordered()->map->only(['id', 'name', 'color']),
            'members' => $current->get()->users()->orderBy('name')->get(['users.id', 'users.name'])->map->only(['id', 'name']),
            'fields' => CustomField::orderBy('sort')->orderBy('id')->get(['id', 'key', 'label', 'type', 'options']),
            'segments' => Segment::orderBy('name')->get(['id', 'name', 'type']),
            'canManage' => request()->user()->can('update', $current->get()),
            'limit' => $current->get()->planLimits()['max_contacts'] ?? null,
        ];
    }
}
