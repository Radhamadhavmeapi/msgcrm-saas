<?php

namespace App\Http\Controllers\App\Automation;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\CustomField;
use App\Models\Flow;
use App\Models\FlowSession;
use App\Models\FlowVersion;
use App\Models\LifecycleStage;
use App\Models\MessageTemplate;
use App\Models\Tag;
use App\Models\WaNumber;
use App\Support\Audit;
use App\Support\Flows\FlowRunner;
use App\Support\Flows\FlowTemplates;
use App\Support\Flows\FlowValidator;
use App\Support\Flows\SimIO;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Chatbot flows. Viewing and test mode for every member; building, publishing and switching on
 * for owners/admins. Needs the plan's "flow_builder" feature when the workspace has a plan.
 */
class FlowController extends Controller
{
    public function index(Request $request, CurrentWorkspace $current): Response
    {
        return Inertia::render('flows/index', [
            'flows' => Flow::latest('updated_at')->get()->map->toCard(),
            'templates' => collect(FlowTemplates::all())->map(fn ($t, $k) => ['key' => $k, 'name' => $t['name'], 'description' => $t['description']])->values(),
            'allowed' => self::planAllows($current),
            'limit' => $current->get()->limit('max_flows'),
            'canManage' => $request->user()->can('update', $current->get()),
        ]);
    }

    public function store(Request $request, CurrentWorkspace $current): RedirectResponse
    {
        $this->authorize('update', $current->get());
        abort_unless(self::planAllows($current), 403, __('Your plan does not include the flow builder.'));
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'template' => ['nullable', Rule::in(array_keys(FlowTemplates::all()))]]);

        $max = $current->get()->limit('max_flows');
        if ($max !== null && Flow::count() >= $max) {
            throw ValidationException::withMessages(['name' => __('Your plan allows :max flows.', ['max' => $max])]);
        }

        $tpl = $data['template'] ? FlowTemplates::all()[$data['template']] : null;
        $flow = Flow::create([
            'name' => $data['name'],
            'status' => 'draft',
            'trigger' => $tpl['trigger'] ?? ['type' => 'keyword', 'match' => 'contains', 'keywords' => []],
            'graph' => $tpl['graph'] ?? FlowTemplates::blank(),
            'created_by' => $request->user()->id,
        ]);
        Audit::log('flow.created', $flow, ['template' => $data['template']]);

        return redirect()->route('flows.edit', $flow->id);
    }

    public function edit(Request $request, CurrentWorkspace $current, int $flow): Response
    {
        $row = Flow::findOrFail($flow);

        return Inertia::render('flows/edit', [
            'flow' => [
                ...$row->toCard(),
                'graph' => $row->graph,
                'escape_keyword' => $row->escape_keyword,
                'timeout_minutes' => $row->timeout_minutes,
                'webhook_url' => $row->webhook_token ? route('hooks.flows', $row->webhook_token) : null,
            ],
            'stats' => DB::table('flow_node_hits')->where('flow_id', $row->id)->get(['node_id', 'hits', 'stops'])->keyBy('node_id'),
            'versions' => $row->versions()->limit(20)->get(['id', 'version', 'created_at']),
            'activeSessions' => FlowSession::where('flow_id', $row->id)->where('status', 'active')->count(),
            'templates' => MessageTemplate::orderBy('name')->get(['id', 'name', 'type']),
            'tags' => Tag::orderBy('name')->get(['id', 'name', 'color']),
            'stages' => LifecycleStage::ordered()->map->only(['id', 'name']),
            'members' => $current->get()->users()->orderBy('name')->get(['users.id', 'users.name'])->map->only(['id', 'name']),
            'fields' => CustomField::orderBy('sort')->get(['key', 'label', 'type']),
            'flows' => Flow::whereKeyNot($row->id)->orderBy('name')->get(['id', 'name']),
            'numbers' => WaNumber::get(['id', 'name', 'phone'])->map->only(['id', 'name', 'phone']),
            'campaigns' => Campaign::whereIn('kind', ['bulk', 'drip'])->latest('id')->limit(50)->get(['id', 'name']),
            'canManage' => $request->user()->can('update', $current->get()),
        ]);
    }

    /** Autosave of the working copy (graph) and settings. */
    public function update(Request $request, CurrentWorkspace $current, int $flow): JsonResponse|RedirectResponse
    {
        $this->authorize('update', $current->get());
        $row = Flow::findOrFail($flow);
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'graph' => ['sometimes', 'array'],
            'graph.nodes' => ['required_with:graph', 'array', 'max:200'],
            'graph.edges' => ['present_with:graph', 'array', 'max:600'],
            'trigger' => ['sometimes', 'array'],
            'trigger.type' => ['required_with:trigger', Rule::in(Flow::TRIGGERS)],
            'trigger.match' => ['nullable', Rule::in(['exact', 'contains', 'starts_with', 'regex'])],
            'trigger.keywords' => ['nullable', 'array', 'max:50'],
            'trigger.keywords.*' => ['string', 'max:100'],
            'trigger.number_ids' => ['nullable', 'array'],
            'trigger.campaign_id' => ['nullable', 'integer'],
            'escape_keyword' => ['sometimes', 'required', 'string', 'max:30'],
            'timeout_minutes' => ['sometimes', 'integer', 'min:5', 'max:10080'],
        ]);

        if (isset($data['graph'])) {
            $data['graph'] = ['nodes' => array_values($data['graph']['nodes']), 'edges' => array_values($data['graph']['edges'] ?? [])];
            if (strlen(json_encode($data['graph'])) > 512 * 1024) {
                throw ValidationException::withMessages(['graph' => __('This flow is too large.')]);
            }
        }
        if (($data['trigger']['type'] ?? null) === 'webhook' && ! $row->webhook_token) {
            $row->webhook_token = Str::random(40);
        }
        $row->fill($data)->save();

        return $request->wantsJson() ? response()->json(['ok' => true, 'dirty' => $row->toCard()['dirty'], 'saved_at' => now()->toIso8601String()]) : back();
    }

    public function publish(Request $request, CurrentWorkspace $current, int $flow): RedirectResponse
    {
        $this->authorize('update', $current->get());
        abort_unless(self::planAllows($current), 403);
        $row = Flow::findOrFail($flow);

        if ($problems = FlowValidator::problems($row->graph)) {
            return back()->withErrors(['publish' => implode(' ', $problems)]);
        }
        if (($row->trigger['type'] ?? '') === 'keyword' && empty($row->trigger['keywords'])) {
            return back()->withErrors(['publish' => __('Add at least one trigger keyword.')]);
        }

        $row->forceFill(['published_graph' => $row->graph, 'version' => $row->version + 1, 'published_at' => now(), 'status' => $row->status === 'paused' ? 'paused' : 'active'])->save();
        FlowVersion::create(['flow_id' => $row->id, 'version' => $row->version, 'graph' => $row->graph, 'created_by' => $request->user()->id]);
        Audit::log('flow.published', $row, ['version' => $row->version]);

        return back()->with('success', __('Version :v is live.', ['v' => $row->version]));
    }

    public function status(Request $request, CurrentWorkspace $current, int $flow): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $row = Flow::findOrFail($flow);
        abort_unless($row->published_graph, 422, __('Publish the flow first.'));
        $row->forceFill(['status' => $row->status === 'active' ? 'paused' : 'active'])->save();
        Audit::log('flow.'.($row->status === 'active' ? 'activated' : 'paused'), $row);

        return back();
    }

    public function restore(CurrentWorkspace $current, int $flow, int $version): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $row = Flow::findOrFail($flow);
        $v = FlowVersion::where('flow_id', $row->id)->findOrFail($version);
        $row->forceFill(['graph' => $v->graph])->save();

        return back()->with('success', __('Version :v loaded into the editor. Publish to make it live.', ['v' => $v->version]));
    }

    /** Test mode: run the working copy without sending anything. */
    public function simulate(Request $request, int $flow): JsonResponse
    {
        $row = Flow::findOrFail($flow);
        $data = $request->validate(['state' => ['nullable', 'array'], 'input' => ['nullable', 'string', 'max:1000'], 'action' => ['required', Rule::in(['start', 'input', 'resume'])]]);
        $io = new SimIO;
        $runner = new FlowRunner($row->graph, $row);
        $state = match ($data['action']) {
            'start' => $runner->start($io),
            'resume' => $runner->resume($data['state'] ?? [], $io),
            default => $runner->input($data['state'] ?? [], (string) ($data['input'] ?? ''), $io),
        };

        return response()->json(['state' => $state, 'out' => $io->out]);
    }

    public function duplicate(CurrentWorkspace $current, int $flow): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $row = Flow::findOrFail($flow);
        $copy = Flow::create(['name' => mb_substr(__(':name (copy)', ['name' => $row->name]), 0, 120), 'status' => 'draft', 'trigger' => $row->trigger, 'graph' => $row->graph, 'escape_keyword' => $row->escape_keyword, 'timeout_minutes' => $row->timeout_minutes]);

        return redirect()->route('flows.edit', $copy->id);
    }

    public function destroy(CurrentWorkspace $current, int $flow): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $row = Flow::findOrFail($flow);
        FlowSession::where('flow_id', $row->id)->where('status', 'active')->update(['status' => 'exited']);
        $row->delete();
        Audit::log('flow.deleted', $row, ['name' => $row->name]);

        return redirect()->route('flows.index')->with('success', __('Flow deleted.'));
    }

    public static function planAllows(CurrentWorkspace $current): bool
    {
        $ws = $current->get();

        return $ws->hasFeature('flow_builder') || ($ws->plan !== null && $ws->plan->hasFeature('chatbot') && ! array_key_exists('flow_builder', $ws->feature_overrides['features'] ?? []));
    }
}
