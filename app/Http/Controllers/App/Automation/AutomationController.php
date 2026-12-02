<?php

namespace App\Http\Controllers\App\Automation;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\CustomField;
use App\Models\DateGreeting;
use App\Models\Flow;
use App\Models\KeywordRule;
use App\Models\LifecycleStage;
use App\Models\MessageTemplate;
use App\Models\NumberAutomation;
use App\Models\ScheduledMessage;
use App\Models\Segment;
use App\Models\Tag;
use App\Models\WaNumber;
use App\Support\Audit;
use App\Support\Automation\RuleTester;
use App\Support\Flows\SafeHttp;
use App\Support\Messaging\VariableCheck;
use App\Support\Tenancy\CurrentWorkspace;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Automation settings. Everyone can view; owners/admins change them. */
class AutomationController extends Controller
{
    private const DAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];

    public const TABS = ['keywords', 'welcome', 'schedules', 'flows', 'recipes'];

    public function index(Request $request, CurrentWorkspace $current, string $tab = 'keywords'): Response|RedirectResponse
    {
        // Old tab names (bookmarks, help links).
        $old = ['replies' => 'welcome', 'scheduled' => 'schedules', 'greetings' => 'schedules'];
        if (isset($old[$tab])) {
            return redirect('/automation/'.$old[$tab]);
        }
        abort_unless(in_array($tab, self::TABS, true), 404);
        $numbers = WaNumber::orderBy('id')->get();

        return Inertia::render('automation/index', [
            'tab' => $tab,
            'rules' => KeywordRule::orderByDesc('priority')->orderBy('id')->get()->map(fn (KeywordRule $r) => [
                ...$r->only(['id', 'name', 'trigger', 'match_type', 'keywords', 'number_ids', 'conditions', 'cooldown_minutes', 'stop_processing', 'is_active', 'hits', 'priority']),
                'trigger' => $r->trigger ?: 'keyword',
                'steps' => $r->actionSteps(),
                'fired_7d' => $r->firedLast7Days(),
                'last_hit_at' => $r->last_hit_at?->toIso8601String(),
            ]),
            'numbers' => $numbers->map(fn (WaNumber $n) => [
                'id' => $n->id, 'name' => $n->name, 'phone' => $n->phone, 'status' => $n->status,
                'settings' => NumberAutomation::for($n)->merged(),
            ]),
            'scheduled' => ScheduledMessage::latest('id')->get()->map(fn (ScheduledMessage $s) => [...$s->toArray(), 'start_date' => $s->start_date?->toDateString(), 'end_date' => $s->end_date?->toDateString(), 'next_run_at' => $s->next_run_at?->toIso8601String(), 'last_run_at' => $s->last_run_at?->toIso8601String()]),
            'greetings' => DateGreeting::latest('id')->get(),
            'flows' => Flow::latest('updated_at')->get()->map(fn (Flow $f) => ['id' => $f->id, 'name' => $f->name, 'status' => $f->status, 'trigger' => $f->trigger, 'entries' => (int) $f->entries, 'published' => $f->published_graph !== null, 'updated_at' => $f->updated_at?->toIso8601String()]),
            'templates' => MessageTemplate::orderBy('name')->get(['id', 'name', 'type']),
            'tags' => Tag::orderBy('name')->get(['id', 'name', 'color']),
            'stages' => LifecycleStage::ordered()->map->only(['id', 'name', 'color']),
            'members' => $current->get()->users()->orderBy('name')->get(['users.id', 'users.name'])->map->only(['id', 'name']),
            'segments' => Segment::orderBy('name')->get(['id', 'name']),
            'dateFields' => CustomField::where('type', 'date')->orderBy('sort')->get(['key', 'label']),
            'timezone' => $current->get()->timezone,
            'canManage' => $request->user()->can('update', $current->get()),
        ]);
    }

    public function saveRule(Request $request, CurrentWorkspace $current, ?int $rule = null): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $request->merge(['trigger' => $request->input('trigger', 'keyword')]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'trigger' => ['required', Rule::in(KeywordRule::TRIGGERS)],
            'match_type' => ['nullable', 'required_if:trigger,keyword', Rule::in(KeywordRule::MATCH)],
            'keywords' => ['nullable', 'required_if:trigger,keyword', 'array', 'max:50'],
            'keywords.*' => ['required', 'string', 'max:200'],
            'number_ids' => ['nullable', 'array'],
            'number_ids.*' => ['integer'],
            'conditions' => ['nullable', 'array', 'max:10'],
            'conditions.*.type' => ['required', Rule::in(KeywordRule::CONDITIONS)],
            'conditions.*.ids' => ['nullable', 'array'],
            'conditions.*.ids.*' => ['integer'],
            'conditions.*.value' => ['nullable', Rule::in(['open', 'closed'])],
            'steps' => ['nullable', 'array', 'max:10'],
            'steps.*.type' => ['required', Rule::in(KeywordRule::STEPS)],
            'steps.*.text' => ['nullable', 'string', 'max:4096'],
            'steps.*.template_id' => ['nullable', 'integer'],
            'steps.*.flow_id' => ['nullable', 'integer'],
            'steps.*.tag_ids' => ['nullable', 'array'],
            'steps.*.tag_ids.*' => ['integer'],
            'steps.*.stage_id' => ['nullable', 'integer'],
            'steps.*.user_id' => ['nullable', 'integer'],
            'steps.*.url' => ['nullable', 'url:https,http', 'max:500'],
            // Older clients (and the API of this page before the builder).
            'reply_type' => ['nullable', Rule::in(['none', 'text', 'template'])],
            'reply_text' => ['nullable', 'required_if:reply_type,text', 'string', 'max:4096'],
            'template_id' => ['nullable', 'required_if:reply_type,template', 'integer'],
            'actions' => ['nullable', 'array'],
            'actions.tag_ids' => ['nullable', 'array'],
            'actions.tag_ids.*' => ['integer'],
            'actions.stage_id' => ['nullable', 'integer'],
            'actions.assign_to' => ['nullable', 'integer'],
            'actions.opt' => ['nullable', Rule::in(['in', 'out'])],
            'priority' => ['nullable', 'integer', 'between:-1000000,1000000'],
            'cooldown_minutes' => ['integer', 'min:0', 'max:43200'],
            'stop_processing' => ['boolean'],
            'is_active' => ['boolean'],
        ], [
            'keywords.required_if' => __('Add at least one keyword.'),
        ]);

        if ($data['trigger'] === 'keyword' && ($data['match_type'] ?? null) === 'regex') {
            foreach ($data['keywords'] as $i => $kw) {
                if (! KeywordRule::validRegex($kw)) {
                    throw ValidationException::withMessages(["keywords.$i" => __('":kw" is not a valid pattern.', ['kw' => $kw])]);
                }
            }
        }

        if (isset($data['steps'])) {
            ksort($data['steps']); // validated() may rebuild arrays in rule order
        }
        $steps = array_key_exists('steps', $data) && $data['steps'] !== null ? array_values($data['steps']) : (new KeywordRule([
            'reply_type' => $data['reply_type'] ?? 'none', 'reply_text' => $data['reply_text'] ?? null, 'template_id' => $data['template_id'] ?? null, 'actions' => $data['actions'] ?? null,
        ]))->actionSteps();
        $steps = $this->cleanSteps($steps, $current);
        if ($steps === []) {
            throw ValidationException::withMessages(['steps' => __('Add at least one action under THEN.')]);
        }
        VariableCheck::assert(collect($steps)->mapWithKeys(fn ($s, $i) => ["steps.$i.text" => $s['text'] ?? null])->all(), $current->get());

        $conditions = collect($data['conditions'] ?? [])->map(fn ($c) => match ($c['type']) {
            'has_tag', 'not_tag' => ['type' => $c['type'], 'ids' => Tag::whereIn('id', $c['ids'] ?? [])->pluck('id')->all()],
            'stage_is' => ['type' => 'stage_is', 'ids' => LifecycleStage::whereIn('id', $c['ids'] ?? [])->pluck('id')->all()],
            default => ['type' => 'hours', 'value' => $c['value'] ?? 'open'],
        })->filter(fn ($c) => $c['type'] === 'hours' || $c['ids'] !== [])->values()->all();

        $row = $rule ? KeywordRule::findOrFail($rule) : new KeywordRule;
        $first = collect($steps)->first(fn ($s) => in_array($s['type'], ['reply_text', 'reply_template'], true));
        $row->fill([
            'name' => $data['name'],
            'trigger' => $data['trigger'],
            'match_type' => $data['trigger'] === 'keyword' ? $data['match_type'] : ($row->match_type ?: 'contains'),
            'keywords' => $data['trigger'] === 'keyword' ? array_values($data['keywords']) : [],
            'number_ids' => ! empty($data['number_ids']) ? WaNumber::whereIn('id', $data['number_ids'])->pluck('id')->all() : null,
            'conditions' => $conditions ?: null,
            'steps' => $steps,
            // Legacy columns mirror the first reply, so an older build still answers.
            'reply_type' => $first ? ($first['type'] === 'reply_text' ? 'text' : 'template') : 'none',
            'reply_text' => $first['text'] ?? null,
            'template_id' => $first['template_id'] ?? null,
            'actions' => null,
            'cooldown_minutes' => $data['cooldown_minutes'] ?? 0,
            'stop_processing' => $data['stop_processing'] ?? true,
            'is_active' => $data['is_active'] ?? true,
        ]);
        if (isset($data['priority'])) {
            $row->priority = $data['priority'];
        } elseif (! $row->exists) {
            // New rules go to the bottom of the list.
            $row->priority = ((int) KeywordRule::min('priority')) - 1;
        }
        $row->save();
        Audit::log($rule ? 'automation.rule_updated' : 'automation.rule_created', $row, ['name' => $row->name]);

        return back()->with('success', __('Rule saved.'));
    }

    /**
     * Keeps only well-formed actions whose records belong to this workspace.
     *
     * @param  list<array<string, mixed>>  $steps
     * @return list<array<string, mixed>>
     */
    private function cleanSteps(array $steps, CurrentWorkspace $current): array
    {
        $out = [];
        foreach ($steps as $i => $s) {
            $err = fn (string $m) => throw ValidationException::withMessages(["steps.$i" => $m]);
            $out[] = match ($s['type']) {
                'reply_text' => filled($s['text'] ?? null) ? ['type' => 'reply_text', 'text' => (string) $s['text']] : $err(__('Write the reply.')),
                'reply_template' => ($t = MessageTemplate::find($s['template_id'] ?? 0)) ? ['type' => 'reply_template', 'template_id' => $t->id] : $err(__('Choose a template.')),
                'start_flow' => ($f = Flow::find($s['flow_id'] ?? 0)) ? ['type' => 'start_flow', 'flow_id' => $f->id] : $err(__('Choose a flow.')),
                'add_tag' => ($ids = Tag::whereIn('id', $s['tag_ids'] ?? [])->pluck('id')->all()) ? ['type' => 'add_tag', 'tag_ids' => $ids] : $err(__('Choose at least one tag.')),
                'move_stage' => ($st = LifecycleStage::find($s['stage_id'] ?? 0)) ? ['type' => 'move_stage', 'stage_id' => $st->id] : $err(__('Choose a stage.')),
                'assign_agent' => ! empty($s['user_id']) && $current->get()->users()->whereKey($s['user_id'])->exists() ? ['type' => 'assign_agent', 'user_id' => (int) $s['user_id']] : $err(__('Choose a team member.')),
                'notify_me' => ['type' => 'notify_me', 'user_id' => ! empty($s['user_id']) && $current->get()->users()->whereKey($s['user_id'])->exists() ? (int) $s['user_id'] : null],
                'webhook' => filled($s['url'] ?? null) && SafeHttp::allowed((string) $s['url']) ? ['type' => 'webhook', 'url' => (string) $s['url']] : $err(__('Enter a public https:// address.')),
                'opt_out', 'opt_in' => ['type' => $s['type']],
            };
        }

        return $out;
    }

    public function duplicateRule(CurrentWorkspace $current, int $rule): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $src = KeywordRule::findOrFail($rule);
        $copy = $src->replicate(['hits', 'last_hit_at', 'daily_hits']);
        $copy->fill(['name' => mb_substr(__(':name (copy)', ['name' => $src->name]), 0, 100), 'is_active' => false, 'hits' => 0, 'steps' => $src->actionSteps()]);
        // Right below the original.
        KeywordRule::where('priority', '<', $src->priority)->decrement('priority');
        $copy->priority = $src->priority - 1;
        $copy->save();
        Audit::log('automation.rule_created', $copy, ['name' => $copy->name, 'from' => $src->id]);

        return back()->with('success', __('Rule copied. It starts switched off.'));
    }

    /** Drag-to-reorder: the list order becomes the priority (top runs first). */
    public function reorderRules(Request $request, CurrentWorkspace $current): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $ids = $request->validate(['ids' => ['required', 'array', 'max:500'], 'ids.*' => ['integer']])['ids'];
        $own = KeywordRule::whereIn('id', $ids)->pluck('id')->all();
        $ids = array_values(array_filter($ids, fn ($id) => in_array($id, $own, true)));
        DB::transaction(function () use ($ids) {
            foreach ($ids as $i => $id) {
                KeywordRule::whereKey($id)->update(['priority' => count($ids) - $i]);
            }
        });
        Audit::log('automation.rules_reordered', null, ['ids' => $ids]);

        return back();
    }

    /** "Test it": which rule would fire and what it would reply. Never sends anything. */
    public function test(Request $request, CurrentWorkspace $current): JsonResponse
    {
        $data = $request->validate([
            'message' => ['nullable', 'string', 'max:2000'],
            'contact_id' => ['nullable', 'integer'],
            'number_id' => ['nullable', 'integer'],
            'event' => ['nullable', Rule::in(['message', 'first_message', 'resolved'])],
        ]);
        $number = ! empty($data['number_id']) ? WaNumber::findOrFail($data['number_id']) : WaNumber::orderByRaw("status = 'connected' desc")->orderBy('id')->first();
        if (! $number) {
            throw ValidationException::withMessages(['number_id' => __('Connect a WhatsApp number first.')]);
        }

        return response()->json(app(RuleTester::class)->run($number, (string) ($data['message'] ?? ''), ! empty($data['contact_id']) ? Contact::find($data['contact_id']) : null, $data['event'] ?? 'message'));
    }

    public function toggleRule(CurrentWorkspace $current, int $rule): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $row = KeywordRule::findOrFail($rule);
        $row->update(['is_active' => ! $row->is_active]);
        Audit::log($row->is_active ? 'automation.rule_enabled' : 'automation.rule_disabled', $row, ['name' => $row->name]);

        return back();
    }

    public function destroyRule(CurrentWorkspace $current, int $rule): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $row = KeywordRule::findOrFail($rule);
        $row->delete();
        Audit::log('automation.rule_deleted', $row, ['name' => $row->name]);

        return back()->with('success', __('Rule deleted.'));
    }

    public function saveNumber(Request $request, CurrentWorkspace $current, int $number): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $n = WaNumber::findOrFail($number);
        $time = ['nullable', 'date_format:H:i'];
        $data = $request->validate([
            'welcome_enabled' => ['boolean'], 'welcome_text' => ['nullable', 'string', 'max:4096'], 'welcome_template_id' => ['nullable', 'integer'],
            'away_enabled' => ['boolean'], 'away_text' => ['nullable', 'string', 'max:4096'], 'away_cooldown' => ['integer', 'min:1', 'max:10080'],
            'timezone' => ['required', 'timezone:all'],
            'hours' => ['array'], ...collect(self::DAYS)->flatMap(fn ($d) => ["hours.$d" => ['nullable', 'array', 'size:2'], "hours.$d.*" => $time])->all(),
            'holiday_enabled' => ['boolean'], 'holiday_text' => ['nullable', 'string', 'max:4096'], 'holiday_until' => ['nullable', 'date'],
            'ai_enabled' => ['boolean'], 'ai_name' => ['nullable', 'string', 'max:60'], 'ai_tone' => ['nullable', 'string', 'max:120'], 'ai_language' => ['nullable', 'string', 'max:60'],
            'ai_instructions' => ['nullable', 'string', 'max:3000'], 'ai_threshold' => ['nullable', 'numeric', 'between:0,1'], 'ai_handoff_text' => ['nullable', 'string', 'max:1000'],
            'missed_call_enabled' => ['boolean'], 'missed_call_reject' => ['boolean'], 'missed_call_text' => ['nullable', 'string', 'max:4096'],
        ]);

        foreach (['welcome' => 'welcome_text', 'away' => 'away_text', 'holiday' => 'holiday_text'] as $k => $field) {
            if (! empty($data[$k.'_enabled']) && blank($data[$field] ?? null) && ! ($k === 'welcome' && ! empty($data['welcome_template_id']))) {
                throw ValidationException::withMessages([$field => __('Write the message to send.')]);
            }
        }
        VariableCheck::assert(array_intersect_key($data, array_flip(['welcome_text', 'away_text', 'holiday_text', 'missed_call_text', 'ai_handoff_text'])), $current->get());
        if (! empty($data['welcome_template_id'])) {
            $data['welcome_template_id'] = MessageTemplate::findOrFail($data['welcome_template_id'])->id;
        }
        $data['hours'] = collect(self::DAYS)->mapWithKeys(fn ($d) => [$d => isset($data['hours'][$d][0], $data['hours'][$d][1]) ? array_values($data['hours'][$d]) : null])->all();

        $row = NumberAutomation::for($n);
        $row->settings = $data;
        $row->save();
        Audit::log('automation.number_saved', $n);

        return back()->with('success', __('Automatic replies saved.'));
    }

    public function saveScheduled(Request $request, CurrentWorkspace $current, ?int $scheduled = null): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'wa_number_id' => ['nullable', 'integer'],
            'audience' => ['required', 'array'],
            'audience.type' => ['required', Rule::in(['segment', 'phones', 'all'])],
            'audience.segment_id' => ['nullable', 'required_if:audience.type,segment', 'integer'],
            'audience.phones' => ['nullable', 'required_if:audience.type,phones', 'string', 'max:20000'],
            'template_id' => ['nullable', 'integer'],
            'text' => ['nullable', 'string', 'max:4096'],
            'recurrence' => ['required', Rule::in(['once', 'daily', 'weekly', 'monthly'])],
            'time' => ['required', 'date_format:H:i'],
            'weekday' => ['nullable', 'required_if:recurrence,weekly', 'integer', 'between:0,6'],
            'day_of_month' => ['nullable', 'required_if:recurrence,monthly', 'integer', 'between:1,31'],
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'timezone' => ['required', 'timezone:all'],
        ]);

        if (empty($data['template_id']) && blank($data['text'] ?? null)) {
            throw ValidationException::withMessages(['text' => __('Write a message or choose a template.')]);
        }
        VariableCheck::assert(['text' => empty($data['template_id']) ? ($data['text'] ?? null) : null], $current->get());

        $data['template_id'] = ! empty($data['template_id']) ? MessageTemplate::findOrFail($data['template_id'])->id : null;
        $data['wa_number_id'] = ! empty($data['wa_number_id']) ? WaNumber::findOrFail($data['wa_number_id'])->id : null;
        $aud = $data['audience'];
        $data['audience'] = match ($aud['type']) {
            'segment' => ['segment_id' => Segment::findOrFail($aud['segment_id'])->id],
            'phones' => ['phones' => [$aud['phones']]],
            default => ['all' => true],
        };

        $row = $scheduled ? ScheduledMessage::findOrFail($scheduled) : new ScheduledMessage(['created_by' => $request->user()->id]);
        $row->fill([...$data, 'status' => 'active']);
        $next = $row->computeNext(CarbonImmutable::now()->subMinute());
        if (! $next) {
            throw ValidationException::withMessages(['start_date' => __('This schedule has no future run. Check the date and time.')]);
        }
        $row->next_run_at = $next;
        $row->save();
        Audit::log('automation.scheduled_saved', $row, ['recurrence' => $row->recurrence]);

        return back()->with('success', __('Scheduled message saved.'));
    }

    public function scheduledStatus(Request $request, CurrentWorkspace $current, int $scheduled): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $row = ScheduledMessage::findOrFail($scheduled);
        $paused = $row->status === 'active';
        $row->forceFill(['status' => $paused ? 'paused' : 'active', 'next_run_at' => $paused ? $row->next_run_at : $row->computeNext()])->save();

        return back();
    }

    public function destroyScheduled(CurrentWorkspace $current, int $scheduled): RedirectResponse
    {
        $this->authorize('update', $current->get());
        ScheduledMessage::findOrFail($scheduled)->delete();

        return back()->with('success', __('Scheduled message deleted.'));
    }

    public function saveGreeting(Request $request, CurrentWorkspace $current, ?int $greeting = null): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'field_key' => ['required', 'string', Rule::exists('custom_fields', 'key')->where('workspace_id', $current->id())->where('type', 'date')],
            'wa_number_id' => ['nullable', 'integer'],
            'template_id' => ['nullable', 'integer'],
            'text' => ['nullable', 'string', 'max:4096'],
            'time' => ['required', 'date_format:H:i'],
            'timezone' => ['required', 'timezone:all'],
            'is_active' => ['boolean'],
        ]);

        if (empty($data['template_id']) && blank($data['text'] ?? null)) {
            throw ValidationException::withMessages(['text' => __('Write a message or choose a template.')]);
        }
        VariableCheck::assert(['text' => empty($data['template_id']) ? ($data['text'] ?? null) : null], $current->get());
        $data['template_id'] = ! empty($data['template_id']) ? MessageTemplate::findOrFail($data['template_id'])->id : null;
        $data['wa_number_id'] = ! empty($data['wa_number_id']) ? WaNumber::findOrFail($data['wa_number_id'])->id : null;

        $row = $greeting ? DateGreeting::findOrFail($greeting) : new DateGreeting;
        $row->fill($data)->save();
        Audit::log('automation.greeting_saved', $row);

        return back()->with('success', __('Greeting saved.'));
    }

    public function destroyGreeting(CurrentWorkspace $current, int $greeting): RedirectResponse
    {
        $this->authorize('update', $current->get());
        DateGreeting::findOrFail($greeting)->delete();

        return back()->with('success', __('Greeting deleted.'));
    }
}
