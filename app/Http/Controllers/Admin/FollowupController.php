<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\JourneyMail;
use App\Models\Contact;
use App\Models\Coupon;
use App\Models\FollowupMessage;
use App\Models\FollowupPerson;
use App\Support\AdminAlerts\AdminAlerts;
use App\Support\Audit;
use App\Support\Followups\Followups;
use App\Support\Followups\FollowupSender;
use App\Support\Followups\FollowupTracker;
use App\Support\Followups\Journey;
use App\Support\Followups\Offer;
use App\Support\Followups\Stages;
use App\Support\Platform\PlatformWhatsApp;
use App\Support\Settings\Settings;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use App\Support\Time;

/** Admin → Sales & growth → Follow-ups: People, Journey, Templates, Automation, Tracker, Settings. */
class FollowupController extends Controller
{
    private const TABS = ['people', 'journey', 'templates', 'automation', 'tracker', 'settings'];

    public function index(Request $request): Response
    {
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'people';
        if (! FollowupPerson::where('synced_at', '>=', now()->subMinutes(5))->exists()) {
            Followups::sync();
        }
        $filters = $this->filters($request);
        $all = FollowupPerson::orderByDesc('first_seen_at')->orderByDesc('id')->get();
        $matching = $this->apply($all, $filters);
        $page = max(1, (int) $request->query('page', 1));
        $contacts = $this->contactIds($matching->forPage($page, 50));
        $templates = Stages::templates();
        $people = new LengthAwarePaginator($matching->forPage($page, 50)->map(fn ($p) => $this->row($p, $contacts, $templates))->values(), $matching->count(), 50, $page, ['path' => $request->url(), 'query' => $request->query()]);

        $sender = Followups::sender();
        $open = $all->whereNull('done_at');

        return Inertia::render('admin/followups', [
            'tab' => $tab,
            'filters' => $filters,
            'people' => $people,
            'bulkCount' => $matching->filter(fn (FollowupPerson $p) => $p->contactable())->count(),
            'stages' => collect(Stages::all())->map(fn ($s, $k) => [...$s, 'key' => $k, 'count' => $open->filter(fn ($p) => in_array($k, $p->stageKeys(), true))->count(), 'templated' => in_array($k, Stages::TEMPLATED, true)])->values(),
            'totals' => ['all' => $all->count(), 'open' => $open->count(), 'snoozed' => $open->filter(fn ($p) => $p->snoozed_until?->isFuture())->count(), 'done' => $all->whereNotNull('done_at')->count(),
                'optin' => $open->countBy('optin')->all()],
            'attention' => Followups::attention(),
            'templates' => $templates,
            'defaults' => Stages::defaults(),
            'vars' => Stages::VARS,
            'samples' => $this->samples(),
            'sampleVars' => Followups::vars($this->samplePerson(), 'limited_offer', true),
            'offer' => [...Offer::settings(), 'problem' => Offer::problem()],
            'rules' => Followups::rules(),
            'automation' => (bool) Settings::get('followups.automation'),
            'queue' => ['sent_today' => FollowupSender::sentToday(), 'cap' => (int) Settings::get('followups.daily_cap'), 'queued' => FollowupMessage::where('status', 'queued')->count(),
                'in_window' => Followups::inWindow(), 'sender' => $sender ? [...PlatformWhatsApp::describe($sender), 'is_fallback' => $sender->id === PlatformWhatsApp::fallbackId()] : null],
            'settings' => collect(['mail_from_name', 'mail_from_address', 'daily_cap', 'gap_min', 'gap_max', 'window_start', 'window_end', 'lead_optin', 'winback_coupon'])
                ->mapWithKeys(fn ($k) => [$k => Settings::get('followups.'.$k)]),
            // Bulk "Add to pipeline…" works on the lead contacts in the marketing workspace, so the admin must be in it.
            'pipelineWorkspace' => ['ready' => (int) Settings::get('marketing.workspace_id') > 0 && app(CurrentWorkspace::class)->id() === (int) Settings::get('marketing.workspace_id')],
            'fromChoices' => AdminAlerts::fromChoices(),
            'coupons' => Coupon::whereNull('reseller_id')->where('is_active', true)->orderBy('code')->pluck('code'),
            'tracker' => $tab === 'tracker' ? FollowupTracker::build($request->query('from'), $request->query('to'), (string) $request->query('source', 'all')) : null,
            'journey' => $tab === 'journey' ? $this->journey() : null,
            'person' => $request->filled('person') ? $this->row(FollowupPerson::find((int) $request->query('person')) ?? abort(404), collect(), $templates) : null,
        ]);
    }

    /** Journey tab: steps (with sample values in English and Hinglish for the previews), funnel, window. @return array<string, mixed> */
    private function journey(): array
    {
        $sample = new FollowupPerson(['name' => 'Ravi Sharma', 'business' => 'Sharma Clinic', 'email' => 'ravi@example.com', 'kind' => 'user']);
        $sampleHi = (clone $sample)->forceFill(['locale' => 'hi']);
        $recent = FollowupMessage::whereNotNull('journey_step')->with('person:id,name,email,phone,journey_test')->latest('id')->limit(30)->get()
            ->map(fn (FollowupMessage $m) => [...$m->only(['id', 'channel', 'journey_step', 'status', 'error', 'to']), 'name' => $m->person?->name, 'test' => (bool) $m->person?->journey_test,
                'person_id' => $m->followup_person_id, 'created_at' => $m->created_at?->toIso8601String(), 'sent_at' => $m->sent_at?->toIso8601String()]);

        return [
            'steps' => array_values(Journey::config()),
            'defaults' => Journey::defaultTemplates(),
            'vars' => Journey::VARS,
            'sample' => Journey::vars($sample, 'J8', true),
            'sampleHi' => Journey::vars($sampleHi, 'J8', true),
            'funnel' => Journey::funnel(),
            'window' => [Settings::get('followups.journey_window_start') ?: '09:00', Settings::get('followups.journey_window_end') ?: '20:00'],
            'mail' => JourneyMail::sender(),
            'offer_problem' => Offer::problem(),
            'recent' => $recent,
        ];
    }

    public function saveJourneyStep(Request $request, string $step): RedirectResponse
    {
        abort_unless(isset(Journey::steps()[$step]), 404);
        $mode = Journey::steps()[$step]['timing']['mode'];
        $d = $request->validate([
            'enabled' => ['required', 'boolean'],
            'timing.minutes' => [Rule::requiredIf($mode === 'after'), 'nullable', 'integer', 'min:1', 'max:10080'],
            'timing.days' => [Rule::requiredIf($mode === 'at'), 'nullable', 'integer', 'min:0', 'max:14'],
            'timing.time' => [Rule::requiredIf($mode === 'at'), 'nullable', 'date_format:H:i'],
            'templates' => ['sometimes', 'array'],
            'templates.whatsapp' => ['sometimes', 'required', 'string', 'max:1500'], 'templates.whatsapp_hi' => ['sometimes', 'nullable', 'string', 'max:1500'],
            'templates.subject' => ['sometimes', 'required', 'string', 'max:190'], 'templates.subject_hi' => ['sometimes', 'nullable', 'string', 'max:190'],
            'templates.email' => ['sometimes', 'required', 'string', 'max:4000'], 'templates.email_hi' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'templates.button' => ['sometimes', 'required', 'string', 'max:60'], 'templates.button_hi' => ['sometimes', 'nullable', 'string', 'max:60'],
        ]);
        $over = json_decode((string) Settings::get('followups.journey'), true) ?: [];
        $cur = (array) ($over[$step] ?? []);
        $cur['enabled'] = (bool) $d['enabled'];
        $timing = array_filter(['minutes' => $d['timing']['minutes'] ?? null, 'days' => $d['timing']['days'] ?? null, 'time' => $d['timing']['time'] ?? null], fn ($v) => $v !== null);
        if ($mode !== 'instant' && $timing) {
            $cur['timing'] = $timing;
        }
        if (isset($d['templates'])) {
            $defaults = Journey::defaultTemplates()[$step];
            $changed = array_filter(array_map(fn ($v) => (string) $v, $d['templates']), fn ($v, $k) => trim($v) !== trim((string) ($defaults[$k] ?? '')), ARRAY_FILTER_USE_BOTH);
            unset($cur['templates']);
            if ($changed) {
                $cur['templates'] = $changed; // only the fields that differ from the built-in copy
            }
        }
        $over[$step] = $cur;
        Settings::set(['followups.journey' => json_encode($over)]);
        Audit::log('followups.journey_saved', null, ['step' => $step, 'enabled' => $cur['enabled']]);

        return back()->with('success', __('Journey step saved.'));
    }

    public function resetJourneyStep(string $step): RedirectResponse
    {
        abort_unless(isset(Journey::steps()[$step]), 404);
        $over = json_decode((string) Settings::get('followups.journey'), true) ?: [];
        $enabled = $over[$step]['enabled'] ?? true;
        $over[$step] = ['enabled' => $enabled]; // keeps the on/off switch, resets timing and copy
        Settings::set(['followups.journey' => json_encode($over)]);
        Audit::log('followups.journey_reset', null, ['step' => $step]);

        return back()->with('success', __('Journey step reset to default.'));
    }

    /** @return array<string, mixed> */
    private function filters(Request $r): array
    {
        $in = fn (string $k, array $allowed, string $default) => in_array($r->query($k), $allowed, true) ? $r->query($k) : $default;

        return [
            'signed' => $in('signed', ['any', 'today', '7d', '30d', 'custom'], 'any'),
            'from' => $r->date('from')?->toDateString(), 'to' => $r->date('to')?->toDateString(),
            'stages' => array_values(array_intersect((array) $r->query('stages', []), array_keys(Stages::all()))),
            'optin' => $in('optin', ['any', 'in', 'email', 'out'], 'any'),
            'contacted' => $in('contacted', ['any', 'never', '3d', '7d'], 'any'),
            'show' => $in('show', ['now', 'all', 'snoozed', 'done'], 'now'),
            'source' => $in('source', ['any', 'ad', 'organic', 'direct'], 'any'),
            'q' => mb_substr(trim((string) $r->query('q', '')), 0, 100),
        ];
    }

    /** @param  Collection<int, FollowupPerson>  $all */
    private function apply(Collection $all, array $f): Collection
    {
        $tz = Followups::tz();
        $since = match ($f['signed']) {
            'today' => now()->setTimezone($tz)->startOfDay(), '7d' => now()->subDays(7), '30d' => now()->subDays(30),
            'custom' => $f['from'] ? now()->parse($f['from'], $tz)->startOfDay() : null, default => null,
        };
        $until = $f['signed'] === 'custom' && $f['to'] ? now()->parse($f['to'], $tz)->endOfDay() : null;
        $q = mb_strtolower($f['q']);
        $digits = preg_replace('/\D/', '', $f['q']);

        return $all->filter(function (FollowupPerson $p) use ($f, $since, $until, $q, $digits) {
            $at = $p->signed_up_at ?? $p->first_seen_at;

            return match ($f['show']) {
                'now' => $p->contactable(), 'snoozed' => ! $p->done_at && $p->snoozed_until?->isFuture(), 'done' => (bool) $p->done_at, default => true,
            }
            && (! $since || ($at && $at->gte($since))) && (! $until || ($at && $at->lte($until)))
            && ($f['stages'] === [] || array_intersect($f['stages'], $p->stageKeys()) !== [])
            && ($f['optin'] === 'any' || $p->optin === $f['optin'])
            && ($f['source'] === 'any' || $p->source === $f['source'])
            && match ($f['contacted']) {
                'never' => ! $p->last_contacted_at, '3d' => ! $p->last_contacted_at || $p->last_contacted_at->lt(now()->subDays(3)),
                '7d' => ! $p->last_contacted_at || $p->last_contacted_at->lt(now()->subDays(7)), default => true,
            }
            && ($q === '' || str_contains(mb_strtolower($p->name.' '.$p->business.' '.$p->email), $q) || (strlen((string) $digits) >= 4 && str_contains((string) $p->phone, (string) $digits)));
        })->values();
    }

    /** Contact ids in the follow-up number's workspace, for "Open contact". */
    private function contactIds(Collection $people): Collection
    {
        $ws = Followups::sender()?->workspace_id;

        return $ws ? Contact::withoutGlobalScopes()->where('workspace_id', $ws)->whereNull('deleted_at')->whereIn('phone', $people->pluck('phone')->filter())->pluck('id', 'phone') : collect();
    }

    /** @return array<string, mixed> */
    private function row(FollowupPerson $p, Collection $contacts, array $templates): array
    {
        return [
            ...$p->only(['id', 'kind', 'name', 'business', 'email', 'source', 'source_detail', 'trial_days_left', 'optin', 'optin_manual', 'sent_count', 'done_reason', 'auto_stop_reason', 'had_demo', 'user_id', 'marketing_lead_id', 'workspace_id']),
            'phone' => $p->phone, 'phone_pretty' => AdminAlerts::prettyPhone($p->phone),
            'stages' => $p->stageKeys(),
            'suggested' => Stages::suggest($p, $templates),
            'signed_up_at' => $p->signed_up_at?->toIso8601String(), 'first_seen_at' => $p->first_seen_at?->toIso8601String(),
            'last_contacted_at' => $p->last_contacted_at?->toIso8601String(), 'snoozed_until' => $p->snoozed_until?->toIso8601String(),
            'done_at' => $p->done_at?->toIso8601String(), 'replied_at' => $p->replied_at?->toIso8601String(), 'auto_stopped_at' => $p->auto_stopped_at?->toIso8601String(),
            'contact_id' => $p->phone ? ($contacts[$p->phone] ?? null) : null,
            'queued' => $p->messages()->where('status', 'queued')->exists(), // a follow-up is waiting to go: the Follow up button stays off
            'admin_url' => $p->user_id ? '/admin/users/'.$p->user_id : '/admin/marketing-leads?lead='.$p->marketing_lead_id,
        ];
    }

    private function samplePerson(): FollowupPerson
    {
        return new FollowupPerson(['name' => 'Ravi Sharma', 'business' => 'Sharma Clinic', 'trial_days_left' => 5]);
    }

    /** @return array<string, array{subject: string, whatsapp: string, email: string}> template previews with sample values (offer placeholders when it is off) */
    private function samples(): array
    {
        $p = $this->samplePerson();

        return collect(Stages::keys())->mapWithKeys(fn ($k) => [$k => Followups::render($p, $k, null, true)])->all();
    }

    /** The template a request names: "template" (a template key), or the older "stage" (= that stage's main template). */
    private function templateKey(Request $request, bool $required = true): ?string
    {
        $d = $request->validate([
            'template' => [Rule::requiredIf($required && ! $request->filled('stage')), 'nullable', Rule::in(Stages::keys())],
            'stage' => ['nullable', Rule::in(Stages::TEMPLATED)],
        ]);

        return ($d['template'] ?? null) ?: ($d['stage'] ?? null);
    }

    public function sync(): RedirectResponse
    {
        $n = Followups::sync();

        return back()->with('success', __(':n people refreshed.', ['n' => $n]));
    }

    public function history(FollowupPerson $person): JsonResponse
    {
        return response()->json(['messages' => $person->messages()->with('sender:id,name')->latest('id')->limit(100)->get()
            ->map(fn (FollowupMessage $m) => [...$m->only(['id', 'channel', 'stage', 'rule_id', 'bulk', 'subject', 'body', 'to', 'status', 'error']),
                'by' => $m->journey_step ? 'Journey '.$m->journey_step : ($m->rule_id ? 'Automation' : ($m->sender?->name ?? null)), 'created_at' => $m->created_at?->toIso8601String(), 'sent_at' => $m->sent_at?->toIso8601String()])]);
    }

    public function preview(Request $request, FollowupPerson $person): JsonResponse
    {
        $key = $this->templateKey($request);
        try {
            $r = Followups::render($person, $key);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([...$r, 'whatsapp_ok' => (bool) $person->phone && $person->optin !== 'out', 'opted_in' => $person->optin === 'in', 'email_ok' => (bool) $person->email]);
    }

    public function send(Request $request, FollowupPerson $person): RedirectResponse
    {
        $key = $this->templateKey($request);
        $d = $request->validate([
            'channel' => ['required', 'in:whatsapp,email'],
            'body' => ['required', 'string', 'max:4000'], 'subject' => ['nullable', 'required_if:channel,email', 'string', 'max:190'],
            'agreed' => ['boolean'], // "they agreed to hear from us on WhatsApp" (needed when not opted in yet)
            'again' => ['boolean'],  // "Send again anyway": the same template went to them in the last 24 h
        ]);
        if (empty($d['again']) && ($prev = Followups::recentlySent($person, $key))) {
            throw ValidationException::withMessages(['again' => __('This template already went to them :when (:status). Tick "Send again anyway" to send it once more.', [
                'when' => Time::admin($prev->created_at, true), 'status' => $prev->status])]);
        }
        if ($d['channel'] === 'whatsapp' && $person->optin === 'email') {
            if (empty($d['agreed'])) {
                throw ValidationException::withMessages(['agreed' => __('They have not opted in to WhatsApp. Confirm they agreed, or send an e-mail.')]);
            }
            $person->forceFill(['optin_manual' => 'in', 'optin' => 'in'])->save();
        }
        try {
            Followups::queue($person, $d['channel'], $key, $d['body'], $d['subject'] ?? null, $request->user());
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['channel' => $e->getMessage()]);
        }
        Audit::log('followups.queued', $person, ['channel' => $d['channel'], 'template' => $key]);

        return back()->with('success', $d['channel'] === 'whatsapp' ? __('Queued: WhatsApp follow-ups go out one at a time, 60-90 seconds apart.') : __('E-mail queued.'));
    }

    public function update(Request $request, FollowupPerson $person, string $action): RedirectResponse
    {
        $d = $request->validate([
            'until' => [Rule::requiredIf($action === 'snooze'), 'nullable', 'date', 'after:now'],
            'reason' => [Rule::requiredIf($action === 'done'), 'nullable', 'in:done,not_interested'],
            'optin' => [Rule::requiredIf($action === 'optin'), 'nullable', 'in:in,out,auto'],
            'had_demo' => ['boolean'],
        ]);
        match ($action) {
            'snooze' => $person->forceFill(['snoozed_until' => now()->parse($d['until'])])->save(),
            'done' => (function () use ($person, $d) {
                $person->forceFill(['done_at' => now(), 'done_reason' => $d['reason']])->save();
                Followups::stopAuto($person, 'done');
                $person->messages()->where('status', 'queued')->update(['status' => 'cancelled', 'error' => 'Marked done']);
            })(),
            'reopen' => $person->forceFill(['done_at' => null, 'done_reason' => null, 'snoozed_until' => null])->save(),
            'optin' => $person->forceFill(['optin_manual' => $d['optin'] === 'auto' ? null : $d['optin']])->save(),
            'demo' => $person->forceFill(['had_demo' => (bool) ($d['had_demo'] ?? true)])->save(),
            'resume' => $person->forceFill(['auto_stopped_at' => null, 'auto_stop_reason' => null])->save(),
        };
        if (in_array($action, ['optin', 'demo'], true)) {
            Followups::sync();
        }
        Audit::log('followups.'.$action, $person, array_filter($d, fn ($v) => $v !== null));

        return back()->with('success', __('Saved.'));
    }

    public function bulk(Request $request): RedirectResponse
    {
        $d = $request->validate(['confirm' => ['required', 'integer', 'min:1']]);
        $key = $this->templateKey($request, false);
        if ($key && ($why = Stages::templates()[$key]['blocked'] ?? null)) {
            throw ValidationException::withMessages(['template' => __('This template uses the current offer and is disabled: :why', ['why' => $why])]);
        }
        $people = $this->apply(FollowupPerson::orderByDesc('first_seen_at')->orderByDesc('id')->get(), $this->filters($request))->filter(fn ($p) => $p->contactable())->values();
        try {
            $n = Followups::bulk($people, $key, (int) $d['confirm'], $request->user());
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['confirm' => $e->getMessage()]);
        }
        Audit::log('followups.bulk', null, [...$n, 'template' => $key ?? 'per person', 'filters' => $this->filters($request)]);

        return back()->with('success', __('Queued :w WhatsApp (throttled, within the sending window) and :e e-mails; :s skipped.', ['w' => $n['whatsapp'], 'e' => $n['email'], 's' => $n['skipped']]));
    }

    public function saveTemplate(Request $request, string $stage): RedirectResponse
    {
        abort_unless(in_array($stage, Stages::keys(), true), 404); // $stage is the template key
        $d = $request->validate(['enabled' => ['required', 'boolean'], 'whatsapp' => ['required', 'string', 'max:1500'], 'subject' => ['required', 'string', 'max:190'], 'email' => ['required', 'string', 'max:4000']]);
        $over = json_decode((string) Settings::get('followups.templates'), true) ?: [];
        $over[$stage] = $d;
        Settings::set(['followups.templates' => json_encode($over)]);

        return back()->with('success', __('Template saved.'));
    }

    public function resetTemplate(string $stage): RedirectResponse
    {
        abort_unless(in_array($stage, Stages::keys(), true), 404);
        $over = json_decode((string) Settings::get('followups.templates'), true) ?: [];
        unset($over[$stage]);
        Settings::set(['followups.templates' => $over ? json_encode($over) : null]);

        return back()->with('success', __('Template reset to default.'));
    }

    public function saveRules(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'automation' => ['required', 'boolean'],
            'rules' => ['present', 'array', 'max:30'],
            'rules.*.id' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9_-]+$/'],
            'rules.*.stage' => ['required', Rule::in(Stages::TEMPLATED)],
            'rules.*.template' => ['nullable', Rule::in(Stages::keys())],
            'rules.*.wait_hours' => ['required', 'integer', 'min:0', 'max:720'],
            'rules.*.channel' => ['required', 'in:whatsapp,email'],
            'rules.*.repeats' => ['required', 'integer', 'min:0', 'max:5'],
            'rules.*.every_days' => ['required', 'integer', 'min:1', 'max:60'],
            'rules.*.enabled' => ['required', 'boolean'],
        ]);
        if (count(array_unique(array_column($d['rules'], 'id'))) !== count($d['rules'])) {
            throw ValidationException::withMessages(['rules' => __('Each rule needs its own id.')]);
        }
        $defaults = Stages::defaults();
        foreach ($d['rules'] as $i => $r) {
            $key = ($r['template'] ?? null) ?: $r['stage'];
            if (! in_array($r['stage'], $defaults[$key]['stages'] ?? [], true)) {
                throw ValidationException::withMessages(['rules' => __('Rule :n: that template is not for this stage.', ['n' => $i + 1])]);
            }
            $d['rules'][$i]['template'] = $key === $r['stage'] ? null : $key;
        }
        Settings::set(['followups.rules' => json_encode(array_values($d['rules']))]);
        Settings::set(['followups.automation' => (bool) $d['automation']]);

        return back()->with('success', $d['automation'] ? __('Automation is on.') : __('Rules saved. Automation is off.'));
    }

    /** Follow-ups → Settings → "Current offer": fills {{offer_text}}, {{coupon_code}}, {{offer_ends}}. */
    public function saveOffer(Request $request): RedirectResponse
    {
        if ($request->filled('coupon')) {
            $request->merge(['coupon' => strtoupper(trim((string) $request->input('coupon')))]); // codes are stored upper-case
        }
        $d = $request->validate([
            'enabled' => ['required', 'boolean'],
            'text' => ['nullable', 'required_if:enabled,true', 'string', 'max:80'],
            'coupon' => ['nullable', 'required_if:enabled,true', Rule::exists('coupons', 'code')->whereNull('reseller_id')],
            'ends_on' => ['nullable', 'required_if:enabled,true', 'date_format:Y-m-d'],
        ]);
        $ends = $d['ends_on'] ? now()->parse($d['ends_on'], Followups::tz())->endOfDay()->utc() : null;
        if ($d['enabled'] && $ends->isPast()) {
            throw ValidationException::withMessages(['ends_on' => __('The end date has passed.')]);
        }
        Settings::set(['followups.offer_enabled' => (bool) $d['enabled'], 'followups.offer_text' => $d['text'] ? trim($d['text']) : null,
            'followups.offer_coupon' => $d['coupon'] ? strtoupper($d['coupon']) : null, 'followups.offer_ends_at' => $ends?->toIso8601String()], $request->user());
        $why = $d['enabled'] ? Offer::problem() : null;
        $why ? $this->toast(__('Saved, but offer templates stay disabled: :why', ['why' => $why]), 'error') : $this->toast(__('Current offer saved.'));

        return back();
    }

    public function saveSettings(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'mail_from_name' => ['required', 'string', 'max:80'],
            'mail_from_address' => ['nullable', Rule::in(AdminAlerts::fromChoices())],
            'daily_cap' => ['required', 'integer', 'min:0', 'max:200'],
            'gap_min' => ['required', 'integer', 'min:30', 'max:600'],
            'gap_max' => ['required', 'integer', 'gte:gap_min', 'max:900'],
            'window_start' => ['required', 'date_format:H:i'],
            'window_end' => ['required', 'date_format:H:i', 'after:window_start'],
            'lead_optin' => ['required', 'in:consent,form'],
            'winback_coupon' => ['nullable', Rule::exists('coupons', 'code')->whereNull('reseller_id')],
        ]);
        Settings::set(collect($d)->mapWithKeys(fn ($v, $k) => ['followups.'.$k => $v])->all(), $request->user());
        Followups::refreshOptin();

        return back()->with('success', __('Follow-up settings saved.'));
    }
}
