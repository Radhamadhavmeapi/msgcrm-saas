<?php

namespace App\Http\Controllers\App\Crm;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Support\Crm\ContactDeals;
use App\Support\Crm\CrmSettings;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * "＋ Add to pipeline" from contact cards, the contact drawer, Live Chat and bulk selections (Contact stages, Contacts
 * table, Follow-ups): one deal per person, with a duplicate guard (an open deal in the same pipeline is offered
 * instead, "Create anyway" passes force).
 */
class ContactDealController extends Controller
{
    /** Form defaults: pipelines + stages, last pipeline used, members, and per contact the default title/value and open deals. */
    public function options(Request $request, CurrentWorkspace $current): JsonResponse
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:500'], 'ids.*' => ['integer']]);
        Pipeline::ensureDefault();
        $pipelines = Pipeline::with('stages')->orderByDesc('is_default')->orderBy('sort')->orderBy('id')->get();
        $contacts = Contact::visible()->whereIn('id', $data['ids'])->get();
        $open = Deal::whereIn('contact_id', $contacts->pluck('id'))->where('status', 'open')->with(['stage:id,name', 'pipeline:id,name'])->latest('id')->get()->groupBy('contact_id');
        $last = (int) ContactDeals::pref($request->user(), $current->id(), 'last_pipeline');
        $single = $contacts->count() === 1 ? $contacts->first() : null;

        return response()->json([
            'pipelines' => $pipelines->map(fn (Pipeline $p) => ['id' => $p->id, 'name' => $p->name, 'stages' => $p->stages->map->only(['id', 'name', 'color', 'type'])]),
            'last_pipeline_id' => $pipelines->contains('id', $last) ? $last : $pipelines->first()?->id,
            'members' => $current->get()->users()->orderBy('name')->get(['users.id', 'users.name'])->map->only(['id', 'name']),
            'me' => $request->user()->id,
            'currency' => CrmSettings::get($current->get(), 'currency'),
            'contacts' => $contacts->map(fn (Contact $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'who' => trim((string) ($c->company ?: $c->name)) ?: '+'.$c->phone,
                // Plan lookups are per person; skip them for big selections (each deal still gets its value on create).
                'value' => $single || $contacts->count() <= 50 ? ContactDeals::planValue($c) : null,
                'open_deals' => ($open[$c->id] ?? collect())->map(fn (Deal $d) => ['id' => $d->id, 'title' => $d->title, 'pipeline_id' => $d->pipeline_id, 'pipeline' => $d->pipeline?->name, 'stage' => $d->stage?->name])->values(),
            ])->values(),
        ]);
    }

    /** Create one deal per contact. Returns what was created and which people were skipped as duplicates. */
    public function store(Request $request, CurrentWorkspace $current): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:500'], 'ids.*' => ['integer'],
            'stage_id' => ['required', 'integer'],
            'title' => ['nullable', 'string', 'max:180'],
            'value' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'owner_id' => ['nullable', 'integer'],
            'expected_close_on' => ['nullable', 'date'],
            'force' => ['boolean'],
        ]);
        $stage = PipelineStage::findOrFail($data['stage_id']);
        abort_if(! empty($data['owner_id']) && ! $current->get()->users()->whereKey($data['owner_id'])->exists(), 422);
        $contacts = Contact::visible()->whereIn('id', $data['ids'])->orderBy('id')->get();
        abort_if($contacts->isEmpty(), 404);
        $single = $contacts->count() === 1;
        $created = [];
        $duplicates = [];
        foreach ($contacts as $c) {
            $r = ContactDeals::add($c, $stage, [
                'title' => $single ? ($data['title'] ?? null) : null,
                'value' => $data['value'] ?? null,
                'owner_id' => $data['owner_id'] ?? null,
                'expected_close_on' => $data['expected_close_on'] ?? null,
            ], $request->user(), (bool) ($data['force'] ?? false));
            $r['deal'] && $created[] = $r['deal']->toCard();
            ! $r['deal'] && $r['duplicate'] && $duplicates[] = [
                'contact_id' => $c->id, 'name' => $c->name ?: '+'.$c->phone, 'deal_id' => $r['duplicate']->id, 'title' => $r['duplicate']->title,
                'pipeline' => $stage->pipeline?->name, 'stage' => $r['duplicate']->stage?->name,
            ];
        }
        ContactDeals::rememberPipeline($request->user(), $current->id(), $stage->pipeline_id);

        return response()->json([
            'created' => $created,
            'duplicates' => $duplicates,
            'message' => count($created) ? trans_choice(':count deal created.|:count deals created.', count($created), ['count' => count($created)]) : null,
        ]);
    }
}
