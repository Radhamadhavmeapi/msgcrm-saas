<?php

namespace App\Http\Controllers\App\Automation;

use App\Http\Controllers\Controller;
use App\Models\CustomField;
use App\Models\DateGreeting;
use App\Models\KeywordRule;
use App\Models\LifecycleStage;
use App\Models\MessageTemplate;
use App\Models\NumberAutomation;
use App\Models\ScheduledMessage;
use App\Models\Segment;
use App\Models\Tag;
use App\Models\WaNumber;
use App\Support\Audit;
use App\Support\Tenancy\CurrentWorkspace;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Automation settings. Everyone can view; owners/admins change them. */
class AutomationController extends Controller
{
    private const DAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];

    public function index(Request $request, CurrentWorkspace $current, string $tab = 'keywords'): Response
    {
        abort_unless(in_array($tab, ['keywords', 'replies', 'scheduled', 'greetings'], true), 404);
        $numbers = WaNumber::orderBy('id')->get();

        return Inertia::render('automation/index', [
            'tab' => $tab,
            'rules' => KeywordRule::orderByDesc('priority')->orderBy('id')->get(),
            'numbers' => $numbers->map(fn (WaNumber $n) => [
                'id' => $n->id, 'name' => $n->name, 'phone' => $n->phone, 'status' => $n->status,
                'settings' => NumberAutomation::for($n)->merged(),
            ]),
            'scheduled' => ScheduledMessage::latest('id')->get()->map(fn (ScheduledMessage $s) => [...$s->toArray(), 'start_date' => $s->start_date?->toDateString(), 'end_date' => $s->end_date?->toDateString(), 'next_run_at' => $s->next_run_at?->toIso8601String(), 'last_run_at' => $s->last_run_at?->toIso8601String()]),
            'greetings' => DateGreeting::latest('id')->get(),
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
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'match_type' => ['required', Rule::in(KeywordRule::MATCH)],
            'keywords' => ['required', 'array', 'min:1', 'max:50'],
            'keywords.*' => ['required', 'string', 'max:200'],
            'number_ids' => ['nullable', 'array'],
            'number_ids.*' => ['integer'],
            'reply_type' => ['required', Rule::in(['none', 'text', 'template'])],
            'reply_text' => ['nullable', 'required_if:reply_type,text', 'string', 'max:4096'],
            'template_id' => ['nullable', 'required_if:reply_type,template', 'integer'],
            'actions' => ['nullable', 'array'],
            'actions.tag_ids' => ['nullable', 'array'],
            'actions.tag_ids.*' => ['integer'],
            'actions.stage_id' => ['nullable', 'integer'],
            'actions.assign_to' => ['nullable', 'integer'],
            'actions.opt' => ['nullable', Rule::in(['in', 'out'])],
            'priority' => ['integer', 'between:-100,100'],
            'cooldown_minutes' => ['integer', 'min:0', 'max:10080'],
            'stop_processing' => ['boolean'],
            'is_active' => ['boolean'],
        ]);

        if ($data['match_type'] === 'regex') {
            foreach ($data['keywords'] as $i => $kw) {
                if (! KeywordRule::validRegex($kw)) {
                    throw ValidationException::withMessages(["keywords.$i" => __('":kw" is not a valid pattern.', ['kw' => $kw])]);
                }
            }
        }

        $data['template_id'] = $data['reply_type'] === 'template' ? MessageTemplate::findOrFail($data['template_id'])->id : null;
        $data['number_ids'] = ! empty($data['number_ids']) ? WaNumber::whereIn('id', $data['number_ids'])->pluck('id')->all() : null;
        $a = $data['actions'] ?? [];
        $data['actions'] = array_filter([
            'tag_ids' => Tag::whereIn('id', $a['tag_ids'] ?? [])->pluck('id')->all() ?: null,
            'stage_id' => ! empty($a['stage_id']) ? LifecycleStage::findOrFail($a['stage_id'])->id : null,
            'assign_to' => ! empty($a['assign_to']) && $current->get()->users()->whereKey($a['assign_to'])->exists() ? (int) $a['assign_to'] : null,
            'opt' => $a['opt'] ?? null,
        ]) ?: null;

        $row = $rule ? KeywordRule::findOrFail($rule) : new KeywordRule;
        $row->fill($data)->save();
        Audit::log($rule ? 'automation.rule_updated' : 'automation.rule_created', $row, ['name' => $row->name]);

        return back()->with('success', __('Rule saved.'));
    }

    public function toggleRule(CurrentWorkspace $current, int $rule): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $row = KeywordRule::findOrFail($rule);
        $row->update(['is_active' => ! $row->is_active]);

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
