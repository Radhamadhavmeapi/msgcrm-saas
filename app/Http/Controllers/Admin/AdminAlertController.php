<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\DeliverAdminAlert;
use App\Jobs\ProcessAdminAlertWhatsApp;
use App\Models\AdminAlertDelivery;
use App\Models\AdminAlertRecipient;
use App\Models\WaNumber;
use App\Support\AdminAlerts\AdminAlerts;
use App\Support\AdminAlerts\AlertEvents;
use App\Support\AdminAlerts\AlertWhatsApp;
use App\Support\Audit;
use App\Support\Platform\PlatformWhatsApp;
use App\Support\Settings\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin → System → Admin alerts (super admins only): senders, recipients, the event matrix, templates,
 * quiet hours, test sends and the delivery log. Every change is audited.
 */
class AdminAlertController extends Controller
{
    public const SETTINGS = ['alerts.enabled', 'admin_alerts.sender_number_id', 'admin_alerts.fallback_number_id', 'admin_alerts.mail_from_name', 'admin_alerts.mail_from_address', 'admin_alerts.mail_reply_to',
        'admin_alerts.quiet_enabled', 'admin_alerts.quiet_start', 'admin_alerts.quiet_end'];

    private const TEMPLATE_MAX = ['subject' => 250, 'email' => 2000, 'whatsapp' => 1000, 'inapp' => 300];

    public function index(Request $request): Response
    {
        $f = $request->validate([
            'channel' => ['nullable', Rule::in([...AlertEvents::CHANNELS])],
            'status' => ['nullable', Rule::in(['queued', 'sent', 'failed', 'bundled', 'fallback', 'skipped'])],
            'event' => ['nullable', 'string', 'max:40'],
        ]);
        $sender = AdminAlerts::sender();

        return Inertia::render('admin/admin-alerts', [
            'tab' => in_array($request->query('tab'), ['setup', 'events', 'templates', 'log'], true) ? $request->query('tab') : 'setup',
            'settings' => collect(self::SETTINGS)->mapWithKeys(fn ($k) => [$k => Settings::get($k)]),
            'numbers' => self::senderNumbers()->map(fn (WaNumber $n) => ['id' => $n->id, 'name' => $n->name, 'phone' => $n->phone, 'status' => $n->status, 'workspace' => $n->workspace?->name])->values(),
            'sender' => $sender ? ['id' => $sender->id, 'phone' => $sender->phone, 'status' => $sender->status] : null,
            'fallback' => PlatformWhatsApp::describe(PlatformWhatsApp::fallback()),
            'active' => PlatformWhatsApp::describe(PlatformWhatsApp::active()),
            'fromChoices' => AdminAlerts::fromChoices(),
            'from' => AdminAlerts::from(),
            'recipients' => AdminAlertRecipient::orderBy('channel')->orderBy('id')->get(['id', 'channel', 'address', 'label', 'enabled', 'groups']),
            'groups' => AlertEvents::GROUPS,
            'events' => collect(AlertEvents::all())->map(fn ($e, $key) => [
                'key' => $key, 'label' => $e['label'], 'group' => $e['group'], 'channels' => $e['channels'], 'defaults' => $e['defaults'], 'locked' => $e['locked'] ?? [],
                'critical' => (bool) ($e['critical'] ?? false), 'whatsapp_note' => $e['whatsapp_note'] ?? null, 'vars' => $e['vars'],
                'templates' => AdminAlerts::templates($key), 'default_templates' => $e['templates'], 'sample' => $e['sample'],
            ])->values(),
            'matrix' => AdminAlerts::matrix(),
            'stats' => [
                'whatsapp_last_hour' => AlertWhatsApp::sentLastHour(), 'whatsapp_per_hour' => AlertWhatsApp::PER_HOUR,
                'queued' => AdminAlertDelivery::where('status', 'queued')->count(), 'failed_7d' => AdminAlertDelivery::whereIn('status', ['failed', 'fallback'])->where('created_at', '>=', now()->subDays(7))->count(),
                'quiet_until' => AdminAlerts::quietUntil()?->toIso8601String(),
            ],
            'filters' => $f,
            'log' => AdminAlertDelivery::query()
                ->when($f['channel'] ?? null, fn ($q, $v) => $q->where('channel', $v))
                ->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
                ->when($f['event'] ?? null, fn ($q, $v) => $q->where('event', $v))
                ->latest('id')->paginate(50, ['id', 'event', 'channel', 'recipient', 'status', 'subject', 'body', 'error', 'attempts', 'critical', 'send_after', 'sent_at', 'created_at', 'bundle_id'])
                ->withQueryString(),
            'testResult' => fn () => session('alertTest'),
        ]);
    }

    /** Platform WhatsApp number choices: the numbers in the master admin account's own workspaces. */
    public static function senderNumbers()
    {
        return PlatformWhatsApp::choices();
    }

    public function saveSenders(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'alerts.enabled' => ['required', 'boolean'],
            'admin_alerts.sender_number_id' => ['nullable', 'integer'],
            'admin_alerts.fallback_number_id' => ['nullable', 'integer'],
            'admin_alerts.mail_from_name' => ['required', 'string', 'max:80', 'regex:/^[^<>"\r\n]+$/'],
            'admin_alerts.mail_from_address' => ['nullable', 'email', Rule::in(AdminAlerts::fromChoices())],
            'admin_alerts.mail_reply_to' => ['nullable', 'email:rfc', 'max:190'],
            'admin_alerts.quiet_enabled' => ['required', 'boolean'],
            'admin_alerts.quiet_start' => ['required', 'date_format:H:i'],
            'admin_alerts.quiet_end' => ['required', 'date_format:H:i'],
        ], ['admin_alerts.mail_from_address.in' => __('Choose an address the e-mail account may send as.')]);
        $main = (int) ($data['admin_alerts']['sender_number_id'] ?? 0);
        $fallback = (int) ($data['admin_alerts']['fallback_number_id'] ?? 0);
        if (! $main && $fallback) {
            throw ValidationException::withMessages(['admin_alerts.fallback_number_id' => __('Choose the Platform WhatsApp number first.')]);
        }
        if ($main && $main === $fallback) {
            throw ValidationException::withMessages(['admin_alerts.fallback_number_id' => __('The fallback must be a different number.')]);
        }
        foreach (['sender_number_id' => $main, 'fallback_number_id' => $fallback] as $field => $id) {
            if (! $id) {
                continue;
            }
            $n = self::senderNumbers()->firstWhere('id', $id);
            // Disconnected numbers can't be picked; one already saved may stay while it is down.
            if (! $n || ($n->status !== 'connected' && $id !== (int) Settings::get('admin_alerts.'.$field))) {
                throw ValidationException::withMessages(['admin_alerts.'.$field => __('Choose a connected number from the master admin workspace.')]);
            }
            if (AdminAlertRecipient::where('channel', 'whatsapp')->where('address', preg_replace('/\D/', '', (string) $n->phone))->exists()) {
                throw ValidationException::withMessages(['admin_alerts.'.$field => __('This number is also a recipient. Remove it from the recipients first.')]);
            }
        }
        $data['admin_alerts']['sender_number_id'] = $main ?: null;
        $data['admin_alerts']['fallback_number_id'] = $fallback ?: null;
        $values = collect(Arr::dot($data))->only(self::SETTINGS)->all();
        $changed = Settings::set($values, $request->user());
        Audit::log('admin_alerts.senders_saved', null, ['keys' => $changed]);
        $this->toast(__('Saved.'));

        return back();
    }

    public function storeRecipient(Request $request, ?int $recipient = null): RedirectResponse
    {
        $row = $recipient ? AdminAlertRecipient::findOrFail($recipient) : new AdminAlertRecipient;
        $data = $request->validate([
            'channel' => [$row->exists ? 'prohibited' : 'required', Rule::in(['email', 'whatsapp'])],
            'address' => ['required', 'string', 'max:190'],
            'label' => ['nullable', 'string', 'max:80'],
            'enabled' => ['boolean'],
            'groups' => ['nullable', 'array'],
            'groups.*' => [Rule::in(array_keys(AlertEvents::GROUPS))],
        ]);
        $channel = $row->exists ? $row->channel : $data['channel'];
        $address = self::address($channel, $data['address']);
        if (AdminAlertRecipient::where('channel', $channel)->where('address', $address)->whereKeyNot($row->id)->exists()) {
            throw ValidationException::withMessages(['address' => __('Already on the list.')]);
        }
        $groups = array_values(array_unique($data['groups'] ?? []));
        $row->fill(['channel' => $channel, 'address' => $address, 'label' => $data['label'] ?? null, 'enabled' => $data['enabled'] ?? true,
            'groups' => ! array_key_exists('groups', $data) || $data['groups'] === null || count($groups) === count(AlertEvents::GROUPS) ? null : $groups])->save();
        Audit::log($recipient ? 'admin_alerts.recipient_updated' : 'admin_alerts.recipient_added', null, ['channel' => $channel, 'address' => self::mask($channel, $address), 'enabled' => $row->enabled, 'groups' => $row->groups]);
        $this->toast(__('Recipient saved.'));

        return back();
    }

    public function destroyRecipient(int $recipient): RedirectResponse
    {
        $row = AdminAlertRecipient::findOrFail($recipient);
        $row->delete();
        Audit::log('admin_alerts.recipient_removed', null, ['channel' => $row->channel, 'address' => self::mask($row->channel, $row->address)]);
        $this->toast(__('Recipient removed.'));

        return back();
    }

    /** Validated, normalised address: lower-case e-mail, or E.164 digits that are not the sender's own number. */
    private static function address(string $channel, string $raw): string
    {
        if ($channel === 'email') {
            $e = mb_strtolower(trim($raw));
            if (! filter_var($e, FILTER_VALIDATE_EMAIL)) {
                throw ValidationException::withMessages(['address' => __('Enter a valid e-mail address.')]);
            }

            return $e;
        }
        $clean = preg_replace('/[\s().-]/', '', trim($raw)) ?? '';
        if (! preg_match('/^\+[1-9]\d{7,14}$/', $clean)) {
            throw ValidationException::withMessages(['address' => __('Enter the number in international format with +, e.g. +919167696213.')]);
        }
        $digits = substr($clean, 1);
        if (PlatformWhatsApp::isSenderPhone($digits)) {
            throw ValidationException::withMessages(['address' => __('The Platform WhatsApp number (or its fallback) cannot send alerts to itself.')]);
        }

        return $digits;
    }

    private static function mask(string $channel, string $address): string
    {
        return $channel === 'whatsapp' ? '+'.substr($address, 0, 4).'…'.substr($address, -3) : $address;
    }

    public function saveMatrix(Request $request): RedirectResponse
    {
        $data = $request->validate(['matrix' => ['required', 'array']]);
        $out = [];
        $current = AdminAlerts::matrix(); // events or channels left out of the request keep their current setting
        foreach (AlertEvents::all() as $key => $e) {
            foreach (AlertEvents::CHANNELS as $ch) {
                if (in_array($ch, $e['channels'], true)) {
                    $out[$key][$ch] = in_array($ch, $e['locked'] ?? [], true) || filter_var($data['matrix'][$key][$ch] ?? $current[$key][$ch], FILTER_VALIDATE_BOOLEAN);
                }
            }
        }
        Settings::set(['admin_alerts.matrix' => json_encode($out)], $request->user());
        Audit::log('admin_alerts.matrix_saved', null, ['on' => collect($out)->map(fn ($c) => array_keys(array_filter($c)))->all()]);
        $this->toast(__('Events saved.'));

        return back();
    }

    public function saveTemplate(Request $request, string $alertEvent): RedirectResponse
    {
        $event = $alertEvent;
        abort_unless(isset(AlertEvents::all()[$event]), 404);
        $data = $request->validate(collect(self::TEMPLATE_MAX)->map(fn ($max) => ['nullable', 'string', 'max:'.$max])->all());
        $all = json_decode((string) Settings::get('admin_alerts.templates'), true) ?: [];
        $defaults = AlertEvents::get($event)['templates'];
        $all[$event] = collect($data)->only(array_keys(self::TEMPLATE_MAX))->filter(fn ($v, $k) => is_string($v) && trim($v) !== '' && $v !== $defaults[$k])->all();
        if (! $all[$event]) {
            unset($all[$event]);
        }
        Settings::set(['admin_alerts.templates' => json_encode($all ?: new \stdClass)], $request->user());
        Audit::log('admin_alerts.template_saved', null, ['event' => $event, 'custom' => array_keys($all[$event] ?? [])]);
        $this->toast(__('Template saved.'));

        return back();
    }

    public function resetTemplate(Request $request, string $alertEvent): RedirectResponse
    {
        $event = $alertEvent;
        abort_unless(isset(AlertEvents::all()[$event]), 404);
        $all = json_decode((string) Settings::get('admin_alerts.templates'), true) ?: [];
        unset($all[$event]);
        Settings::set(['admin_alerts.templates' => json_encode($all ?: new \stdClass)], $request->user());
        Audit::log('admin_alerts.template_reset', null, ['event' => $event]);
        $this->toast(__('Template reset to default.'));

        return back();
    }

    /** "Send test": one message per selected (or every enabled) recipient on the channel, sent now; the result is shown. */
    public function test(Request $request, string $channel, AlertWhatsApp $wa): RedirectResponse
    {
        abort_unless(in_array($channel, ['email', 'whatsapp'], true), 404);
        $data = $request->validate(['recipient_ids' => ['nullable', 'array'], 'recipient_ids.*' => ['integer']]);
        $recipients = AdminAlerts::recipients($channel)->when($data['recipient_ids'] ?? null, fn ($c, $ids) => $c->whereIn('id', $ids))->values();
        if ($recipients->isEmpty()) {
            return back()->with('alertTest', ['channel' => $channel, 'ok' => false, 'results' => [], 'message' => __('No enabled :channel recipients.', ['channel' => $channel === 'email' ? 'e-mail' : 'WhatsApp'])]);
        }
        $when = now()->setTimezone((string) (Settings::get('general.timezone') ?: 'Asia/Kolkata'))->format('d M Y H:i T');
        $ids = [];
        foreach ($recipients as $r) {
            $d = AdminAlertDelivery::create(['event' => 'test', 'channel' => $channel, 'recipient' => $r->address, 'status' => 'queued', 'critical' => true,
                'subject' => 'Test alert from MsgCRM', 'body' => $channel === 'whatsapp' ? "✅ Test alert from MsgCRM admin alerts ({$when}). WhatsApp alerts work." : "This is a test from Admin → System → Admin alerts ({$when}). E-mail alerts work.",
                'payload' => ['intro' => "This is a test from Admin → System → Admin alerts ({$when}). If you can read it, e-mail alerts work.", 'fields' => [['Sent by', $request->user()->name]], 'link' => AdminAlerts::absolute('/admin/admin-alerts')]]);
            $ids[] = $d->id;
            if ($channel === 'email') {
                DeliverAdminAlert::dispatchSync($d->id);
            }
        }
        if ($channel === 'whatsapp') {
            $wa->process(count($ids));
        }
        $rows = AdminAlertDelivery::whereIn('id', $ids)->get();
        $results = $rows->map(fn (AdminAlertDelivery $d) => ['recipient' => $channel === 'whatsapp' ? '+'.$d->recipient : $d->recipient, 'status' => $d->status, 'error' => $d->error, 'message_id' => $d->wa_message_id,
            'from' => $d->sender_number_id ? PlatformWhatsApp::describe(WaNumber::withoutGlobalScopes()->find($d->sender_number_id))['phone'] ?? null : null])->all();
        $ok = $rows->every(fn ($d) => in_array($d->status, ['sent', 'bundled'], true));
        Audit::log('admin_alerts.test_sent', null, ['channel' => $channel, 'results' => collect($results)->map(fn ($r) => ['status' => $r['status']])->all()]);

        return back()->with('alertTest', ['channel' => $channel, 'ok' => $ok, 'results' => $results,
            'message' => $ok ? __('Test sent.') : __('Some test messages did not go out. See the delivery log.')]);
    }

    public function retry(Request $request, int $delivery): RedirectResponse
    {
        $d = AdminAlertDelivery::whereIn('status', ['failed', 'fallback', 'skipped'])->whereIn('channel', ['email', 'whatsapp', 'push'])->findOrFail($delivery);
        $d->forceFill(['status' => 'queued', 'attempts' => 0, 'error' => null, 'send_after' => null])->save();
        if ($d->channel === 'whatsapp') {
            ProcessAdminAlertWhatsApp::dispatch();
        } else {
            DeliverAdminAlert::dispatch($d->id);
        }
        Audit::log('admin_alerts.retry', null, ['delivery' => $d->id, 'channel' => $d->channel]);
        $this->toast(__('Queued again.'));

        return back();
    }
}
