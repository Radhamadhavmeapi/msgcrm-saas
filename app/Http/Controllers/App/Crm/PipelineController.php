<?php

namespace App\Http\Controllers\App\Crm;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\MessageTemplate;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Models\Product;
use App\Models\SavedView;
use App\Models\Tag;
use App\Models\User;
use App\Models\WaNumber;
use App\Support\Audit;
use App\Support\Crm\ContactDeals;
use App\Support\Crm\CrmSettings;
use App\Support\Crm\Deals;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Pipeline: Kanban board, deal list (filters, saved views, bulk, CSV) and sales reports. */
class PipelineController extends Controller
{
    public const SOURCES = ['whatsapp', 'link', 'qr', 'widget', 'form', 'campaign', 'api', 'import', 'group', 'manual', 'referral', 'website', 'other'];

    public const BOARD_FILTERS = ['owner', 'q', 'source', 'lead_source', 'tag', 'created_from', 'created_to', 'unread', 'overdue', 'stale', 'closed'];

    public function board(Request $request, CurrentWorkspace $current): Response
    {
        // The board reopens on the pipeline last viewed (per user).
        if (! $request->filled('pipeline') && ($last = ContactDeals::pref($request->user(), $current->id(), 'board_pipeline'))) {
            $request->merge(['pipeline' => $last]);
        }
        $pipeline = $this->pipeline($request);
        ContactDeals::pref($request->user(), $current->id(), 'board_pipeline') === $pipeline->id || ContactDeals::setPref($request->user(), $current->id(), 'board_pipeline', $pipeline->id);
        // Filters are saved per user (a plain visit brings back the last ones; ?reset=1 clears them).
        $given = array_filter($request->only(self::BOARD_FILTERS), fn ($v) => $v !== null && $v !== '');
        $filters = ContactDeals::rememberFilters($request->user(), $current->id(), 'deals', $given, $request->boolean('reset'));
        $showClosed = ! empty($filters['closed']);
        $stages = $pipeline->stages->filter(fn (PipelineStage $s) => $showClosed || $s->type === 'open')->values();
        $deals = $this->filtered(Deal::query()->where('pipeline_id', $pipeline->id), $filters, $request->user())
            ->where(fn ($q) => $q->where('status', 'open')->orWhere(fn ($w) => $w->where('closed_at', '>=', now()->subDays(30))->when(! $showClosed, fn ($x) => $x->whereRaw('1 = 0'))))
            ->with(['contact', 'owner:id,name', 'stage', 'tags'])
            ->withCount(['tasks as open_tasks_count' => fn ($q) => $q->whereNull('done_at'), 'tasks as overdue_tasks_count' => fn ($q) => $q->whereNull('done_at')->where('due_at', '<', now())])
            ->withMin(['tasks as next_task_at' => fn ($q) => $q->whereNull('done_at')], 'due_at')
            ->orderBy('position')->orderByDesc('id')->limit(1000)->get();
        $chats = ContactDeals::chats($deals->pluck('contact_id'));
        $card = fn (Deal $d) => [
            ...$d->toCard(),
            'next_task_at' => $d->next_task_at ? Carbon::parse($d->next_task_at)->toIso8601String() : null,
            'last_activity_at' => ($d->last_activity_at ?? $d->updated_at)?->toIso8601String(),
            'chat' => $d->contact_id && isset($chats[$d->contact_id]) ? $chats[$d->contact_id] : null,
        ];
        $byStage = $deals->groupBy('stage_id');

        return Inertia::render('pipeline/board', [
            ...$this->shared($current, $pipeline),
            'filters' => $filters,
            'leadSources' => \App\Support\Contacts\ContactFilter::leadSourceOptions(),
            'wonRecent' => round((float) Deal::where('pipeline_id', $pipeline->id)->where('status', 'won')->where('closed_at', '>=', now()->subDays(30))->sum('value'), 2),
            'closedCount' => Deal::where('pipeline_id', $pipeline->id)->where('status', '!=', 'open')->where('closed_at', '>=', now()->subDays(30))->count(),
            'columns' => $stages->map(fn (PipelineStage $s) => [
                'stage' => $s->only(['id', 'name', 'color', 'probability', 'type']),
                'deals' => ($byStage[$s->id] ?? collect())->map($card)->values(),
                'count' => ($byStage[$s->id] ?? collect())->count(),
                'total' => round((float) ($byStage[$s->id] ?? collect())->sum('value'), 2),
                'weighted' => round((float) ($byStage[$s->id] ?? collect())->sum(fn (Deal $d) => $d->weightedValue()), 2),
            ]),
        ]);
    }

    public function list(Request $request, CurrentWorkspace $current): Response
    {
        $pipeline = $this->pipeline($request);
        $filters = $this->listFilters($request);
        $q = $this->filtered(Deal::query()->where('pipeline_id', $pipeline->id), $filters, $request->user())->with(['contact', 'owner:id,name', 'stage', 'tags']);
        $sort = in_array($request->query('sort'), ['value', 'expected_close_on', 'created_at', 'title', 'updated_at'], true) ? $request->query('sort') : 'updated_at';
        $totals = (clone $q)->toBase()->selectRaw('count(*) as c, coalesce(sum(value),0) as v')->first();

        return Inertia::render('pipeline/list', [
            ...$this->shared($current, $pipeline),
            'filters' => $filters,
            'sort' => ['key' => $sort, 'dir' => $request->query('dir') === 'asc' ? 'asc' : 'desc'],
            'deals' => $q->orderBy($sort, $request->query('dir') === 'asc' ? 'asc' : 'desc')->orderByDesc('id')->paginate(50)->withQueryString()->through(fn (Deal $d) => $d->toCard()),
            'totals' => ['count' => (int) $totals->c, 'value' => (float) $totals->v],
            'savedViews' => SavedView::forPage('deals', $request->user()->id),
        ]);
    }

    /** CSV / XLSX (?format=xlsx); large exports run in the background (bell + 24 h link). */
    public function export(Request $request, CurrentWorkspace $current): \Symfony\Component\HttpFoundation\Response
    {
        $pipeline = $this->pipeline($request);
        $filters = $this->listFilters($request);
        Audit::log('deal.exported', null, ['pipeline' => $pipeline->id, 'format' => $request->query('format', 'csv')]);

        return \App\Http\Controllers\ExportController::respond($request, 'deals', ['pipeline_id' => $pipeline->id, 'filters' => $filters, 'user_id' => $request->user()->id]);
    }

    /** Bulk: owner, stage, add tag, delete. */
    public function bulk(Request $request, CurrentWorkspace $current): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:500'], 'ids.*' => ['integer'],
            'action' => ['required', Rule::in(['owner', 'stage', 'tag', 'delete'])],
            'value' => ['nullable'],
            'reason' => ['nullable', 'string', 'max:120'],
        ]);
        $data['value'] ??= null;
        $deals = Deal::whereIn('id', $data['ids'])->get();
        $n = $deals->count();
        switch ($data['action']) {
            case 'owner':
                $owner = $data['value'] ? (int) $data['value'] : null;
                abort_if($owner && ! $current->get()->users()->whereKey($owner)->exists(), 422);
                $deals->each(function (Deal $d) use ($owner) {
                    $d->forceFill(['owner_id' => $owner])->save();
                    $d->log('owner', ['to' => $owner]);
                });
                break;
            case 'stage':
                $stage = PipelineStage::findOrFail((int) $data['value']);
                $deals->filter(fn (Deal $d) => $d->pipeline_id === $stage->pipeline_id)->each(fn (Deal $d) => Deals::move($d, $stage, $data['reason'] ?? null));
                break;
            case 'tag':
                $tag = Tag::findOrFail((int) $data['value']);
                $deals->each(fn (Deal $d) => $d->tags()->syncWithoutDetaching([$tag->id]));
                break;
            default:
                $deals->each->delete();
        }
        Audit::log('deal.bulk_'.$data['action'], null, ['count' => $n, 'value' => $data['value'] ?? null]);

        return back()->with('success', trans_choice(':count deal updated.|:count deals updated.', $n, ['count' => $n]));
    }

    public function reports(Request $request, CurrentWorkspace $current): Response
    {
        $pipeline = $this->pipeline($request);
        $from = $request->date('from') ?? now()->subMonths(6)->startOfMonth();
        $to = ($request->date('to') ?? now())->endOfDay();
        $base = fn () => Deal::query()->where('pipeline_id', $pipeline->id);
        $closed = $base()->whereIn('status', ['won', 'lost'])->whereBetween('closed_at', [$from, $to]);
        $won = (clone $closed)->where('status', 'won');
        $wonCount = (clone $won)->count();
        $lostCount = (clone $closed)->where('status', 'lost')->count();
        $driver = DB::getDriverName();
        $cycle = $driver === 'sqlite'
            ? (clone $won)->selectRaw('avg(julianday(closed_at) - julianday(created_at)) as d')->value('d')
            : (clone $won)->selectRaw('avg(timestampdiff(hour, created_at, closed_at)) / 24 as d')->value('d');

        $open = $base()->where('status', 'open')->with('stage')->get();
        $byStage = $pipeline->stages->map(fn (PipelineStage $s) => [
            'stage' => $s->name, 'color' => $s->color, 'type' => $s->type,
            'count' => $s->type === 'open' ? $open->where('stage_id', $s->id)->count() : $base()->where('stage_id', $s->id)->whereBetween('closed_at', [$from, $to])->count(),
            'value' => round($s->type === 'open' ? (float) $open->where('stage_id', $s->id)->sum('value') : (float) $base()->where('stage_id', $s->id)->whereBetween('closed_at', [$from, $to])->sum('value'), 2),
            'weighted' => round((float) $open->where('stage_id', $s->id)->sum(fn (Deal $d) => $d->weightedValue()), 2),
        ]);

        // Forecast: open deals by expected close month (weighted + total), won value by close month.
        $months = collect(range(-5, 6))->map(fn ($i) => now()->startOfMonth()->addMonths($i));
        $wonAll = $base()->where('status', 'won')->where('closed_at', '>=', $months->first())->get(['value', 'closed_at']);
        $forecast = $months->map(fn (\Carbon\CarbonInterface $m) => [
            'month' => $m->format('Y-m'),
            'expected' => round((float) $open->filter(fn (Deal $d) => $d->expected_close_on && $d->expected_close_on->format('Y-m') === $m->format('Y-m'))->sum('value'), 2),
            'weighted' => round((float) $open->filter(fn (Deal $d) => $d->expected_close_on && $d->expected_close_on->format('Y-m') === $m->format('Y-m'))->sum(fn (Deal $d) => $d->weightedValue()), 2),
            'won' => round((float) $wonAll->filter(fn (Deal $d) => $d->closed_at->format('Y-m') === $m->format('Y-m'))->sum('value'), 2),
        ]);

        $group = function (string $col) use ($base, $from, $to) {
            return $base()->where(fn ($q) => $q->where('status', 'open')->orWhereBetween('closed_at', [$from, $to]))
                ->selectRaw("$col as k, count(*) as deals, sum(case when status = 'won' then 1 else 0 end) as won, sum(case when status = 'lost' then 1 else 0 end) as lost,
                    sum(case when status = 'open' then value else 0 end) as open_value, sum(case when status = 'won' then value else 0 end) as won_value")
                ->groupBy($col)->get()->map(fn ($r) => ['key' => $r->k, 'deals' => (int) $r->deals, 'won' => (int) $r->won, 'lost' => (int) $r->lost,
                    'open_value' => round((float) $r->open_value, 2), 'won_value' => round((float) $r->won_value, 2), 'win_rate' => ($r->won + $r->lost) > 0 ? round($r->won / ($r->won + $r->lost) * 100) : null]);
        };
        $names = User::whereIn('id', $current->get()->users()->pluck('users.id'))->pluck('name', 'id');

        return Inertia::render('pipeline/reports', [
            ...$this->shared($current, $pipeline),
            'range' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'kpis' => [
                'open_value' => round((float) $open->sum('value'), 2),
                'weighted' => round((float) $open->sum(fn (Deal $d) => $d->weightedValue()), 2),
                'won_value' => round((float) (clone $won)->sum('value'), 2),
                'win_rate' => ($wonCount + $lostCount) > 0 ? round($wonCount / ($wonCount + $lostCount) * 100) : null,
                'avg_deal' => $wonCount ? round((float) (clone $won)->avg('value'), 2) : null,
                'cycle_days' => $cycle !== null ? round((float) $cycle, 1) : null,
                'won' => $wonCount, 'lost' => $lostCount, 'open' => $open->count(),
            ],
            'byStage' => $byStage,
            'forecast' => $forecast,
            'byOwner' => $group('owner_id')->map(fn ($r) => [...$r, 'label' => $r['key'] ? ($names[$r['key']] ?? '#'.$r['key']) : null])->values(),
            'bySource' => $group('source')->map(fn ($r) => [...$r, 'label' => $r['key']])->values(),
            'lostReasons' => $base()->where('status', 'lost')->whereBetween('closed_at', [$from, $to])->selectRaw('close_reason as reason, count(*) as c')->groupBy('close_reason')->orderByDesc('c')->get(),
        ]);
    }

    /** Props every pipeline page needs. @return array<string, mixed> */
    private function shared(CurrentWorkspace $current, Pipeline $pipeline): array
    {
        $ws = $current->get();
        $crm = CrmSettings::for($ws);

        return [
            'pipelines' => Pipeline::orderBy('sort')->orderBy('id')->get(['id', 'name', 'is_default']),
            'pipeline' => ['id' => $pipeline->id, 'name' => $pipeline->name, 'stages' => $pipeline->stages->map->only(['id', 'name', 'color', 'probability', 'type'])],
            'members' => $ws->users()->orderBy('name')->get(['users.id', 'users.name'])->map->only(['id', 'name']),
            'tags' => Tag::orderBy('name')->get(['id', 'name', 'color']),
            'sources' => self::SOURCES,
            'currency' => $crm['currency'],
            'reasons' => ['won' => $crm['won_reasons'], 'lost' => $crm['lost_reasons']],
            'products' => Product::where('is_active', true)->orderBy('name')->get(['id', 'name', 'sku', 'price', 'tax_rate']),
            'templates' => MessageTemplate::orderBy('name')->get(['id', 'name', 'type']),
            'numbers' => WaNumber::orderBy('id')->get(['id', 'name', 'phone', 'status']),
        ];
    }

    private function pipeline(Request $request): Pipeline
    {
        Pipeline::ensureDefault();
        $id = $request->integer('pipeline');

        return ($id ? Pipeline::find($id) : null) ?? Pipeline::orderByDesc('is_default')->orderBy('sort')->orderBy('id')->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function listFilters(Request $request): array
    {
        return array_filter($request->only(['owner', 'stage', 'status', 'value_min', 'value_max', 'close_from', 'close_to', 'tag', 'source', 'q', 'overdue']), fn ($v) => $v !== null && $v !== '');
    }

    /** Shared deal filters (board + list + export). */
    public static function filtered(Builder $q, array $f, User $user): Builder
    {
        isset($f['owner']) && ($f['owner'] === 'me' ? $q->where('owner_id', $user->id) : ($f['owner'] === 'none' ? $q->whereNull('owner_id') : $q->where('owner_id', (int) $f['owner'])));
        isset($f['stage']) && $q->where('stage_id', (int) $f['stage']);
        isset($f['status']) && in_array($f['status'], ['open', 'won', 'lost'], true) && $q->where('status', $f['status']);
        isset($f['value_min']) && is_numeric($f['value_min']) && $q->where('value', '>=', (float) $f['value_min']);
        isset($f['value_max']) && is_numeric($f['value_max']) && $q->where('value', '<=', (float) $f['value_max']);
        isset($f['close_from']) && strtotime((string) $f['close_from']) && $q->whereDate('expected_close_on', '>=', $f['close_from']);
        isset($f['close_to']) && strtotime((string) $f['close_to']) && $q->whereDate('expected_close_on', '<=', $f['close_to']);
        isset($f['tag']) && $q->whereHas('tags', fn ($t) => $t->whereKey((int) $f['tag']));
        isset($f['source']) && $q->where('source', (string) $f['source']);
        ! empty($f['overdue']) && $q->whereHas('tasks', fn ($t) => $t->whereNull('done_at')->where('due_at', '<', now()));
        isset($f['created_from']) && strtotime((string) $f['created_from']) && $q->whereDate('deals.created_at', '>=', $f['created_from']);
        isset($f['created_to']) && strtotime((string) $f['created_to']) && $q->whereDate('deals.created_at', '<=', $f['created_to']);
        ! empty($f['unread']) && $q->whereIn('contact_id', fn ($s) => $s->select('contact_id')->from('conversations')->whereNotNull('contact_id')->where('unread_count', '>', 0));
        // No activity in 7 days: nothing logged on the deal (moves, notes, tasks, files…) and no message from the person.
        if (! empty($f['stale'])) {
            $since = now()->subDays(7);
            $q->where(fn ($w) => $w->whereNull('last_activity_at')->orWhere('last_activity_at', '<', $since))->where('deals.created_at', '<', $since)
                ->where(fn ($w) => $w->whereNull('contact_id')->orWhereNotIn('contact_id', fn ($s) => $s->select('id')->from('contacts')->where('last_message_at', '>=', $since)));
        }
        if (! empty($f['lead_source']) && ($leads = \App\Support\Contacts\ContactFilter::leadSource((string) $f['lead_source']))) {
            $q->whereIn('contact_id', $leads);
        }
        if (($term = trim((string) ($f['q'] ?? ''))) !== '') {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';
            $digits = preg_replace('/\D/', '', $term);
            $q->where(fn ($w) => $w->where('title', 'like', $like)
                ->orWhereIn('contact_id', Contact::query()->select('id')->where(fn ($c) => $c->where('name', 'like', $like)->orWhere('company', 'like', $like))->when(strlen($digits) >= 4, fn ($c) => $c->orWhere('phone', 'like', "%$digits%"))));
        }

        return $q;
    }
}
