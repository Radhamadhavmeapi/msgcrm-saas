<?php

namespace App\Http\Controllers\App\Crm;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\ContactNote;
use App\Models\ContactTask;
use App\Models\Conversation;
use App\Models\Deal;
use App\Models\DealActivity;
use App\Models\DealFile;
use App\Models\Media;
use App\Models\Message;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Models\Tag;
use App\Models\WaNumber;
use App\Support\Audit;
use App\Support\Crm\ContactDeals;
use App\Support\Crm\CrmSettings;
use App\Support\Crm\Deals;
use App\Support\Crm\LeadScore;
use App\Support\Crm\QuotationPdf;
use App\Support\Messaging\DirectSender;
use App\Support\Messaging\OutboundPayload;
use App\Support\Messaging\SendRefused;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Deals: create, edit, move between stages, line items, notes, tasks, files, payments, quotations. */
class DealController extends Controller
{
    public function store(Request $request, CurrentWorkspace $current): RedirectResponse|JsonResponse
    {
        $data = $this->validated($request, $current);
        $stage = PipelineStage::findOrFail($data['stage_id']);
        $pipeline = Pipeline::findOrFail($stage->pipeline_id);
        $contact = ! empty($data['contact_id']) ? Contact::findOrFail($data['contact_id']) : null;

        $deal = Deal::create([
            ...collect($data)->except(['tags', 'stage_id'])->all(),
            'pipeline_id' => $pipeline->id,
            'stage_id' => $stage->id,
            'status' => $stage->type,
            'currency' => CrmSettings::get($current->get(), 'currency'),
            'owner_id' => $data['owner_id'] ?? $request->user()->id,
            'company_id' => $data['company_id'] ?? $contact?->company_id,
            'source' => $data['source'] ?? $contact?->source,
            'stage_entered_at' => now(),
            'closed_at' => $stage->type === 'open' ? null : now(),
            'created_by' => $request->user()->id,
        ]);
        $deal->tags()->sync(Tag::whereIn('id', $data['tags'] ?? [])->pluck('id'));
        $deal->log('created', ['stage' => $stage->name, 'value' => (float) $deal->value]);
        Audit::log('deal.created', $deal, ['title' => $deal->title]);
        ContactDeals::afterCreate($deal);
        $request->user() && ContactDeals::rememberPipeline($request->user(), $current->id(), $pipeline->id);

        return $request->wantsJson() ? response()->json(['deal' => $deal->toCard()]) : back()->with('success', __('Deal created.'));
    }

    public function show(Request $request, CurrentWorkspace $current, int $deal): Response
    {
        return Inertia::render('pipeline/deal', $this->showProps($current, $deal));
    }

    /**
     * The deal drawer (?deal=<id> on boards and lists): the deal page's props plus the contact page's props for its
     * contact (Chat, Notes, Tasks, Files, Timeline and Audit are shared with the contact), as JSON.
     */
    public function panel(Request $request, CurrentWorkspace $current, int $deal): JsonResponse
    {
        $props = $this->showProps($current, $deal);
        $contactId = $props['contact']['id'] ?? null;

        return response()->json([
            'deal_id' => $deal,
            'contact_id' => $contactId,
            'props' => $props,
            'contact_props' => $contactId ? app(\App\Http\Controllers\App\Contacts\ContactController::class)->showProps($request, $current, Contact::with(['tags', 'stage', 'owner'])->findOrFail($contactId)) : null,
        ]);
    }

    /** @return array<string, mixed> */
    private function showProps(CurrentWorkspace $current, int $deal): array
    {
        $d = Deal::with(['contact.tags', 'contact.stage', 'contact.owner:id,name', 'company', 'items.product', 'files.media', 'pipeline.stages', 'owner:id,name', 'tags'])->findOrFail($deal);
        $crm = CrmSettings::for($current->get());

        return [
            'deal' => [
                ...$d->toCard(),
                'company' => $d->company?->only(['id', 'name']),
                'items' => $d->items->map(fn ($i) => [...$i->only(['id', 'product_id', 'name', 'quantity', 'unit_price', 'discount_pct', 'tax_rate']), 'total' => $i->total()]),
                'totals' => Deals::totals($d),
                'files' => $d->files->map(fn (DealFile $f) => ['id' => $f->id, 'media' => $f->media?->toCard()])->filter(fn ($f) => $f['media'])->values(),
                'stage_probability' => $d->stage?->probability,
                'raw_probability' => $d->probability,
            ],
            'contact' => $d->contact ? [
                'id' => $d->contact->id, 'name' => $d->contact->name, 'phone' => $d->contact->phone, 'email' => $d->contact->email, 'company' => $d->contact->company,
                'score' => $d->contact->score, 'heat' => LeadScore::label((int) $d->contact->score, $crm['score']), 'source' => $d->contact->source,
                'stage' => $d->contact->stage?->only(['id', 'name', 'color']), 'owner' => $d->contact->owner?->name, 'tags' => $d->contact->tags->map->only(['id', 'name', 'color']),
                'opted_out' => $d->contact->opted_out_at !== null, 'last_message_at' => $d->contact->last_message_at?->toIso8601String(),
                'other_deals' => Deal::where('contact_id', $d->contact->id)->whereKeyNot($d->id)->with('stage')->latest('id')->limit(5)->get()->map(fn (Deal $o) => ['id' => $o->id, 'title' => $o->title, 'value' => (float) $o->value, 'status' => $o->status, 'stage' => $o->stage?->name]),
                'conversation_id' => Conversation::where('contact_id', $d->contact->id)->latest('last_message_at')->value('id'),
            ] : null,
            'timeline' => $this->timeline($d),
            'tasks' => $d->tasks()->with('assignee:id,name')->orderByRaw('done_at is not null')->orderBy('due_at')->get()->map(fn (ContactTask $t) => self::taskCard($t)),
            'pipelines' => Pipeline::with('stages')->orderBy('sort')->get()->map(fn (Pipeline $p) => ['id' => $p->id, 'name' => $p->name, 'stages' => $p->stages->map->only(['id', 'name', 'color', 'type', 'probability'])]),
            'members' => $current->get()->users()->orderBy('name')->get(['users.id', 'users.name'])->map->only(['id', 'name']),
            'tagsAll' => Tag::orderBy('name')->get(['id', 'name', 'color']),
            'products' => \App\Models\Product::where('is_active', true)->orderBy('name')->get(['id', 'name', 'sku', 'price', 'tax_rate']),
            'sources' => PipelineController::SOURCES,
            'reasons' => ['won' => $crm['won_reasons'], 'lost' => $crm['lost_reasons']],
            'numbers' => WaNumber::orderBy('id')->get(['id', 'name', 'phone', 'status']),
            'quotationNumber' => QuotationPdf::number($d),
        ];
    }

    public function update(Request $request, CurrentWorkspace $current, int $deal): RedirectResponse|JsonResponse
    {
        $d = Deal::findOrFail($deal);
        $data = $this->validated($request, $current, partial: true);
        $before = $d->only(['value', 'owner_id', 'expected_close_on', 'title']);
        $d->fill(collect($data)->except(['tags', 'stage_id'])->all())->save();
        if (array_key_exists('tags', $data)) {
            $d->tags()->sync(Tag::whereIn('id', $data['tags'] ?? [])->pluck('id'));
        }
        if (array_key_exists('value', $data) && (float) $before['value'] !== (float) $d->value) {
            $d->log('value', ['from' => (float) $before['value'], 'to' => (float) $d->value]);
        }
        if (array_key_exists('owner_id', $data) && $before['owner_id'] !== $d->owner_id) {
            $d->log('owner', ['to' => $d->owner?->name]);
        }
        if (! empty($data['stage_id']) && $data['stage_id'] !== $d->stage_id) {
            Deals::move($d, PipelineStage::findOrFail($data['stage_id']), $request->input('close_reason'));
        }
        $d->contact && LeadScore::recalc($d->contact);

        return $request->wantsJson() ? response()->json(['deal' => $d->fresh()->toCard()]) : back();
    }

    /** Drag & drop / stage picker / won-lost buttons. */
    public function move(Request $request, int $deal): RedirectResponse|JsonResponse
    {
        $d = Deal::with('stage')->findOrFail($deal);
        $data = $request->validate(['stage_id' => ['required', 'integer'], 'reason' => ['nullable', 'string', 'max:120'], 'position' => ['nullable', 'integer', 'min:0']]);
        $stage = PipelineStage::findOrFail($data['stage_id']);
        Deals::move($d, $stage, $data['reason'] ?? null, $request->user()->id, $data['position'] ?? null);

        return $request->wantsJson() ? response()->json(['deal' => $d->fresh()->toCard()]) : back();
    }

    public function destroy(int $deal): RedirectResponse
    {
        $d = Deal::findOrFail($deal);
        $d->delete();
        Audit::log('deal.deleted', $d, ['title' => $d->title]);

        return redirect()->route('pipeline', ['pipeline' => $d->pipeline_id])->with('success', __('Deal deleted.'));
    }

    public function items(Request $request, int $deal): RedirectResponse
    {
        $d = Deal::findOrFail($deal);
        $data = $request->validate([
            'items' => ['present', 'array', 'max:100'],
            'items.*.product_id' => ['nullable', 'integer'],
            'items.*.name' => ['required', 'string', 'max:150'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.01', 'max:1000000'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0', 'max:1000000000'],
            'items.*.discount_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);
        $products = \App\Models\Product::whereIn('id', collect($data['items'])->pluck('product_id')->filter())->pluck('id')->all();
        $items = array_map(fn ($i) => [...$i, 'product_id' => in_array($i['product_id'] ?? null, $products, true) ? $i['product_id'] : null], $data['items']);
        Deals::setItems($d, $items, $request->user()->id);

        return back()->with('success', __('Line items saved.'));
    }

    public function note(Request $request, int $deal): RedirectResponse
    {
        $d = Deal::findOrFail($deal);
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']]);
        ContactNote::create(['contact_id' => $d->contact_id, 'deal_id' => $d->id, 'user_id' => $request->user()->id, 'body' => $data['body']]);
        $d->log('note', ['excerpt' => Str::limit($data['body'], 120)]);

        return back();
    }

    public function task(Request $request, CurrentWorkspace $current, int $deal): RedirectResponse
    {
        $d = Deal::findOrFail($deal);
        $data = TaskController::validateTask($request, $current);
        $t = ContactTask::create([...$data, 'contact_id' => $d->contact_id, 'deal_id' => $d->id, 'user_id' => $data['user_id'] ?? $d->owner_id ?? $request->user()->id, 'created_by' => $request->user()->id]);
        $d->log('task', ['title' => $t->title, 'due_at' => $t->due_at?->toIso8601String()]);

        return back();
    }

    public function file(Request $request, int $deal): RedirectResponse
    {
        $d = Deal::findOrFail($deal);
        $media = Media::findOrFail($request->validate(['media_id' => ['required', 'integer']])['media_id']);
        DealFile::create(['deal_id' => $d->id, 'media_id' => $media->id, 'user_id' => $request->user()->id]);
        $d->log('file', ['name' => $media->original_name]);

        return back();
    }

    public function removeFile(int $deal, int $file): RedirectResponse
    {
        $d = Deal::findOrFail($deal);
        DealFile::where('deal_id', $d->id)->whereKey($file)->delete();

        return back();
    }

    /** Record a payment received against the deal (shown on the timeline). */
    public function payment(Request $request, int $deal): RedirectResponse
    {
        $d = Deal::findOrFail($deal);
        $data = $request->validate(['amount' => ['required', 'numeric', 'min:0.01', 'max:1000000000'], 'method' => ['required', Rule::in(['upi', 'bank', 'cash', 'card', 'cheque', 'other'])], 'reference' => ['nullable', 'string', 'max:100'], 'note' => ['nullable', 'string', 'max:300']]);
        $d->log('payment', $data);

        return back()->with('success', __('Payment recorded.'));
    }

    public function quotation(int $deal): \Illuminate\Http\Response
    {
        $d = Deal::findOrFail($deal);

        return response(QuotationPdf::render($d), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.QuotationPdf::number($d).'.pdf"']);
    }

    /** Render the quotation, save it to the media library and send it to the deal's contact on WhatsApp. */
    public function sendQuotation(Request $request, CurrentWorkspace $current, DirectSender $sender, int $deal): RedirectResponse
    {
        $d = Deal::with('contact')->findOrFail($deal);
        $data = $request->validate(['number_id' => ['nullable', 'integer'], 'caption' => ['nullable', 'string', 'max:1000']]);
        if (! $d->contact) {
            throw ValidationException::withMessages(['quotation' => __('Link a contact to this deal first.')]);
        }
        $number = (! empty($data['number_id']) ? WaNumber::find($data['number_id']) : null) ?? WaNumber::where('status', 'connected')->orderBy('id')->first();
        if (! $number) {
            throw ValidationException::withMessages(['quotation' => __('Connect a WhatsApp number first.')]);
        }

        $pdf = QuotationPdf::render($d);
        $name = QuotationPdf::number($d).'.pdf';
        $path = 'media/'.$current->id().'/quotations/'.Str::uuid().'.pdf';
        Storage::disk('local')->put($path, $pdf);
        $media = Media::create(['disk' => 'local', 'path' => $path, 'original_name' => $name, 'mime' => 'application/pdf', 'kind' => 'document', 'size' => strlen($pdf), 'user_id' => $request->user()->id]);
        DealFile::create(['deal_id' => $d->id, 'media_id' => $media->id, 'user_id' => $request->user()->id]);

        $caption = ($data['caption'] ?? null) ?: __('Hi :name, here is our quotation :number for ":deal".', ['name' => $d->contact->name ?: '', 'number' => QuotationPdf::number($d), 'deal' => $d->title]);
        try {
            $sender->send($number, $d->contact->phone, OutboundPayload::forMedia($media, $caption), 'pipeline');
        } catch (SendRefused $e) {
            throw ValidationException::withMessages(['quotation' => __('Not sent: :reason', ['reason' => __($e->getMessage())])]);
        }
        $d->log('quotation', ['number' => QuotationPdf::number($d), 'sent_to' => '+'.$d->contact->phone, 'total' => (float) $d->value]);

        return back()->with('success', __('Quotation sent on WhatsApp.'));
    }

    /** @return list<array<string, mixed>> Activity, notes, tasks and WhatsApp messages, newest first. */
    private function timeline(Deal $d): array
    {
        $items = $d->activities()->with('user:id,name')->limit(200)->get()->map(fn (DealActivity $a) => ['id' => 'a'.$a->id, 'kind' => $a->type, 'at' => $a->created_at?->toIso8601String(), 'user' => $a->user?->name, 'data' => $a->data]);
        $notes = $d->notes()->with('user:id,name')->limit(100)->get()->map(fn (ContactNote $n) => ['id' => 'n'.$n->id, 'kind' => 'note_body', 'at' => $n->created_at?->toIso8601String(), 'user' => $n->user?->name, 'data' => ['body' => $n->body]]);
        $messages = $d->contact_id ? Message::where('contact_id', $d->contact_id)->where('created_at', '>=', $d->created_at->copy()->subDays(30))->latest('id')->limit(60)->get()
            ->map(fn (Message $m) => ['id' => 'm'.$m->id, 'kind' => 'message', 'at' => $m->created_at?->toIso8601String(), 'user' => null, 'data' => ['direction' => $m->direction, 'body' => Str::limit((string) $m->body, 300), 'type' => $m->type, 'status' => $m->status]]) : collect();

        return $items->filter(fn ($a) => $a['kind'] !== 'note')->concat($notes)->concat($messages)->sortByDesc('at')->values()->all();
    }

    /** @return array<string, mixed> */
    public static function taskCard(ContactTask $t): array
    {
        return ['id' => $t->id, 'title' => $t->title, 'notes' => $t->notes, 'due_at' => $t->due_at?->toIso8601String(), 'done' => $t->done_at !== null, 'overdue' => ! $t->done_at && $t->due_at?->isPast(),
            'assignee' => $t->assignee?->only(['id', 'name']), 'contact_id' => $t->contact_id, 'deal_id' => $t->deal_id];
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, CurrentWorkspace $current, bool $partial = false): array
    {
        $req = $partial ? 'sometimes' : 'required';
        $data = $request->validate([
            'title' => [$req, 'string', 'max:150'],
            'stage_id' => [$partial ? 'sometimes' : 'required', 'integer'],
            'contact_id' => ['sometimes', 'nullable', 'integer'],
            'company_id' => ['sometimes', 'nullable', 'integer'],
            'value' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:1000000000000'],
            'expected_close_on' => ['sometimes', 'nullable', 'date'],
            'probability' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100'],
            'owner_id' => ['sometimes', 'nullable', 'integer'],
            'source' => ['sometimes', 'nullable', Rule::in(PipelineController::SOURCES)],
            'tags' => ['sometimes', 'array'], 'tags.*' => ['integer'],
        ]);
        if (array_key_exists('value', $data) && $data['value'] === null) {
            $data['value'] = 0;
        }
        ! empty($data['owner_id']) && abort_unless($current->get()->users()->whereKey($data['owner_id'])->exists(), 422);
        ! empty($data['contact_id']) && Contact::findOrFail($data['contact_id']);
        ! empty($data['company_id']) && \App\Models\Company::findOrFail($data['company_id']);
        ! empty($data['stage_id']) && PipelineStage::findOrFail($data['stage_id']);

        return $data;
    }
}
