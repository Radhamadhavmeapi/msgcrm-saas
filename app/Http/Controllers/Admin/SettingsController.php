<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\GenerateEmailLogos;
use App\Mail\TestMail;
use App\Models\MarketingLead;
use App\Models\MetaCapiEvent;
use App\Models\Plan;
use App\Models\PlatformAlert;
use App\Models\PushSubscription;
use App\Models\Workspace;
use App\Support\Audit;
use App\Support\Branding\Brand;
use App\Support\Episodes\Episodes;
use App\Support\Marketing\MetaCapi;
use App\Support\Settings\MailTemplates;
use App\Support\Settings\RuntimeConfig;
use App\Support\Settings\Settings;
use App\Support\Settings\SettingsSchema;
use App\Support\Time;
use App\Support\Uploads\BrandImage;
use DateTimeZone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Minishlink\WebPush\VAPID;
use Symfony\Component\HttpFoundation\IpUtils;
use Throwable;

/**
 * Admin -> Settings (tabbed). Values live in the settings table; secrets are encrypted and never
 * sent back to the browser (only "is set"); leaving a secret blank keeps it.
 */
class SettingsController extends Controller
{
    public const TABS = ['general', 'email', 'templates', 'registration', 'whatsapp', 'payments', 'push', 'ai', 'storage', 'alerts', 'marketing', 'security', 'maintenance'];

    /**
     * Tabs with several cards: each card's "Save changes" posts `section` and only its own fields,
     * so one card can never fail (or overwrite) because of another. Entries are keys or key prefixes.
     */
    public const SECTIONS = [
        'general' => [
            'brand' => ['general.platform_name', 'general.logo_light', 'general.logo_dark', 'general.favicon', 'general.footer_text'],
            'support' => ['general.support_email', 'general.support_phone', 'general.support_whatsapp', 'general.terms_url', 'general.privacy_url'],
            'social' => ['general.social_youtube', 'general.social_instagram', 'general.social_facebook'],
            'seo' => ['general.search_indexing', 'general.robots_extra'],
            'regional' => ['general.timezone', 'general.default_locale'],
        ],
        'payments' => [
            'razorpay' => ['payments.razorpay'],
            'upi' => ['payments.upi'],
            'bank' => ['payments.bank'],
            'billing' => ['billing'],
            'manual' => ['payments.manual'],
        ],
        'marketing' => [
            'intake' => ['marketing.enabled', 'marketing.allowed_origins', 'marketing.workspace_id', 'marketing.demo_pipeline', 'marketing.partner_pipeline', 'marketing.stage', 'marketing.alerts'],
            'spam' => ['marketing.turnstile_secret', 'marketing.limit_ip_hour', 'marketing.limit_contact_day', 'marketing.dedupe_hours', 'marketing.disposable_domains'],
            'qualify' => ['marketing.disqualify_business_types', 'marketing.disqualify_keywords'],
            'capi' => ['marketing.capi_enabled', 'marketing.pixel_id', 'marketing.capi_token', 'marketing.capi_test_code', 'marketing.capi_version'],
        ],
    ];

    private const FILES = ['general.logo_light', 'general.logo_dark', 'general.favicon'];

    public function show(Request $request, string $tab = 'general'): Response
    {
        abort_unless(in_array($tab, self::TABS, true), 404);

        $values = [];
        $secretsSet = [];

        foreach (SettingsSchema::keysForTab($tab) as $key) {
            $type = SettingsSchema::fields()[$key]['type'];

            if ($type === 'secret') {
                $secretsSet[$key] = Settings::has($key) || Settings::get($key) !== null;
                $values[$key] = null;
            } elseif ($type === 'path') {
                $values[$key] = Brand::assetUrl(Settings::get($key));
            } else {
                $values[$key] = Settings::get($key);
            }
        }

        return Inertia::render('admin/settings', [
            'tab' => $tab,
            'sections' => self::SECTIONS[$tab] ?? null,
            'values' => $values,
            'secretsSet' => $secretsSet,
            'templates' => $tab === 'templates' ? collect(MailTemplates::TEMPLATES)->map(fn ($t, $name) => [
                'name' => $name,
                'label' => $t['label'],
                'vars' => [...$t['vars'], ...MailTemplates::COMMON_VARS],
                'defaults' => ['subject' => $t['subject'], 'body' => $t['body'], 'action' => $t['action'] ?? null],
            ])->values() : [],
            'timezones' => $tab === 'general' ? DateTimeZone::listIdentifiers() : [],
            'activeAlerts' => $tab === 'alerts' ? PlatformAlert::whereIn('status', ['active', 'resolved'])->latest('id')->limit(15)->get(['id', 'key', 'level', 'title', 'status', 'first_seen_at', 'resolved_at']) : [],
            'marketingWorkspaces' => $tab === 'marketing' ? Workspace::whereNull('reseller_id')->orderBy('name')->limit(500)->get(['id', 'name']) : [],
            'plans' => $tab === 'registration' ? Plan::whereNull('reseller_id')->orderBy('sort')->get(['id', 'name']) : [],
            'locales' => config('msgsaas.locales'),
            'yourIp' => $request->ip(),
            'mailUsesSettings' => (bool) Settings::get('mail.host'),
        ]);
    }

    public function update(Request $request, string $tab): RedirectResponse
    {
        abort_unless(in_array($tab, self::TABS, true), 404);

        $section = $request->input('section');
        abort_if($section !== null && ! isset(self::SECTIONS[$tab][$section]), 422, 'Unknown settings section.');
        $rules = $this->rules($tab, $request);
        if ($section !== null) {
            $prefixes = self::SECTIONS[$tab][$section];
            $rules = array_filter($rules, function ($rule, $field) use ($prefixes) {
                $key = str_replace('__', '.', $field);

                return collect($prefixes)->contains(fn ($p) => $key === $p || str_starts_with($key, $p.'.'));
            }, ARRAY_FILTER_USE_BOTH);
        }

        $data = $request->validate($rules);
        $values = collect($data)->mapWithKeys(fn ($v, $k) => [str_replace('__', '.', $k) => $v])->all();

        if ($tab === 'general') {
            foreach (self::FILES as $key) {
                $field = str_replace('.', '__', $key);
                unset($values[$key]);

                if (! array_key_exists($field, $rules)) {
                    continue; // another section was saved
                }

                if ($request->boolean("remove_{$field}")) {
                    $this->deleteAsset(Settings::get($key));
                    Settings::set([$key => null], $request->user());
                }

                if ($request->hasFile($field)) {
                    $this->deleteAsset(Settings::get($key));
                    $values[$key] = BrandImage::store($request->file($field), 'branding/platform', Str::afterLast($key, '.'));
                }
            }
        }

        if (array_key_exists('general.support_whatsapp', $values) && $values['general.support_whatsapp'] !== null) {
            $values['general.support_whatsapp'] = '+'.preg_replace('/\D/', '', $values['general.support_whatsapp']);
        }

        if ($tab === 'security' && array_key_exists('security.admin_ip_allowlist', $values)) {
            $this->guardAllowlist($request, (string) ($values['security.admin_ip_allowlist'] ?? ''));
        }

        $changed = Settings::set($values, $request->user());
        RuntimeConfig::apply();

        // Social links are part of the episodes API: new answers, and the landing site rebuilds.
        if (array_intersect(['general.social_youtube', 'general.social_instagram', 'general.social_facebook'], (array) $changed)) {
            Episodes::changed('Social links changed');
        }

        // New or removed logo: (re)build the PNG copies emails and PDFs use.
        if ($tab === 'general' && collect(['general__logo_light', 'general__logo_dark'])->contains(fn ($f) => $request->hasFile($f) || $request->boolean("remove_{$f}"))) {
            GenerateEmailLogos::dispatch();
        }

        $this->toast($changed === [] ? __('Nothing changed.') : __('Settings saved.'));

        return back();
    }

    /** Create a VAPID key pair for Web Push. Replacing keys signs out every subscribed browser. */
    public function generateVapid(Request $request): RedirectResponse
    {
        $keys = VAPID::createVapidKeys();
        Settings::set(['push.vapid_public' => $keys['publicKey'], 'push.vapid_private' => $keys['privateKey']], $request->user());
        $dropped = PushSubscription::count();
        PushSubscription::query()->delete(); // old subscriptions were made for the old public key
        Audit::log('settings.push_keys_generated', null, ['subscriptions_reset' => $dropped]);

        return back()->with('success', __('New push keys generated. Browsers will ask to subscribe again.'));
    }

    /** Send a test email with the saved SMTP settings; report the exact error on failure. */
    public function testMail(Request $request): RedirectResponse
    {
        $data = $request->validate(['to' => ['required', 'email']]);
        RuntimeConfig::applyMail();

        try {
            Mail::mailer(config('mail.default'))->to($data['to'])->send(new TestMail);
        } catch (Throwable $e) {
            Audit::log('settings.test_mail_failed', null, ['to' => $data['to'], 'error' => Str::limit($e->getMessage(), 300)]);

            return back()->with('mailTest', ['ok' => false, 'message' => Str::limit($e->getMessage(), 600), 'mailer' => config('mail.default')]);
        }

        Audit::log('settings.test_mail_sent', null, ['to' => $data['to'], 'mailer' => config('mail.default')]);

        return back()->with('mailTest', [
            'ok' => true,
            'message' => config('mail.default') === 'smtp'
                ? __('Sent to :to through :host. Check the inbox (and spam folder).', ['to' => $data['to'], 'host' => config('mail.mailers.smtp.host')])
                : __('No SMTP host is set, so the email went to the :mailer mailer (not delivered).', ['mailer' => config('mail.default')]),
            'mailer' => config('mail.default'),
        ]);
    }

    /** One click from the Meta CAPI card: clear the test event code so real events count for ads. */
    public function clearCapiTestCode(Request $request): RedirectResponse
    {
        Settings::set(['marketing.capi_test_code' => ''], $request->user());
        Audit::log('settings.capi_test_code_cleared', null, []);
        $this->toast(__('Test code cleared. Events now count for ads.'));

        return back();
    }

    /** Meta Conversions API test: one synthetic "Lead" with the test event code (shows in Events Manager → Test events only). */
    public function testCapi(): RedirectResponse
    {
        $code = trim((string) Settings::get('marketing.capi_test_code'));
        if (! MetaCapi::configured() || $code === '') {
            $this->toast(__('Turn on the Conversions API, add the pixel ID, access token and a test event code, and save first.'), 'error');

            return back();
        }
        $lead = new MarketingLead(['name' => 'Test Lead', 'email' => 'test@example.com', 'phone' => '919800000000', 'city' => 'Pune', 'ip' => request()->ip(), 'user_agent' => request()->userAgent(), 'page_url' => 'https://msgcrm.in/']);
        $lead->id = 0;
        $lead->created_at = now();
        $id = 'test-'.now()->format('YmdHis').'-'.Str::lower(Str::random(4));
        $event = MetaCapiEvent::create(['event_name' => 'Lead', 'event_id' => $id, 'status' => 'pending', 'test_event_code' => $code,
            'payload' => MetaCapi::payload($lead, 'Lead', $id, ['content_category' => 'test'])]);
        MetaCapi::send($event);
        $event->refresh();
        Audit::log('settings.capi_test_sent', null, ['status' => $event->status]);
        $event->status === 'sent'
            ? $this->toast(__('Test event sent. Meta received :n event(s); check Events Manager → Test events.', ['n' => (int) $event->events_received]))
            : $this->toast(__('Meta did not accept the test event: :error', ['error' => (string) $event->error]), 'error');

        return back();
    }

    public function previewTemplate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', Rule::in(array_keys(MailTemplates::TEMPLATES))],
            'subject' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:10000'],
            'action' => ['nullable', 'string', 'max:80'],
        ]);

        $sample = ['name' => 'Ravi Kumar', 'email' => 'ravi@example.com', 'workspace' => 'Sharma Traders', 'inviter' => 'Anita', 'role' => __('role.agent'),
            'number' => '+91 98765 43210', 'reason' => 'max_retries', 'amount' => '₹999', 'method' => 'UPI', 'reference' => 'UTR123456', 'plan' => 'Growth',
            'expires_at' => Time::full(now()->addMonth()), 'days_left' => 3, 'expires_minutes' => 60, 'expires_days' => 7, 'action_url' => url('/dashboard')];

        $message = MailTemplates::message($data['name'], $sample, ['subject' => $data['subject'], 'body' => $data['body'], 'action' => $data['action'] ?? null]);

        return response()->json(['subject' => $message->subject, 'html' => (string) $message->render()]);
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(string $tab, Request $request): array
    {
        $k = fn (string $key) => str_replace('.', '__', $key);
        $bool = ['sometimes', 'boolean'];
        $str = fn (int $max = 255) => ['nullable', 'string', 'max:'.$max];
        $int = fn (int $min, int $max) => ['nullable', 'integer', "min:{$min}", "max:{$max}"];

        return match ($tab) {
            'general' => [
                $k('general.platform_name') => ['required', 'string', 'max:60'],
                $k('general.support_email') => ['nullable', 'email', 'max:255'],
                $k('general.support_phone') => $str(32),
                // A phone number with country code (wa.me link), not a URL: digits, spaces, dashes, brackets, optional +.
                $k('general.support_whatsapp') => ['nullable', 'string', 'max:32', function (string $a, mixed $v, \Closure $fail) {
                    $digits = preg_replace('/\D/', '', (string) $v);
                    if (! preg_match('/^\+?[\d\s\-().]+$/', (string) $v) || strlen($digits) < 10 || strlen($digits) > 15 || str_starts_with($digits, '0')) {
                        $fail(__('Enter the WhatsApp number with its country code, e.g. +91 98765 43210 (10–15 digits, no leading 0).'));
                    }
                }],
                $k('general.timezone') => ['required', Rule::in(DateTimeZone::listIdentifiers())],
                $k('general.default_locale') => ['required', Rule::in(array_keys(config('msgsaas.locales')))],
                $k('general.footer_text') => $str(500),
                $k('general.terms_url') => ['nullable', 'url', 'max:255'],
                $k('general.privacy_url') => ['nullable', 'url', 'max:255'],
                $k('general.social_youtube') => ['nullable', 'url:https', 'max:255', 'regex:#^https://(www\.|m\.)?(youtube\.com|youtu\.be)/#'],
                $k('general.social_instagram') => ['nullable', 'url:https', 'max:255', 'regex:#^https://(www\.)?instagram\.com/#'],
                $k('general.social_facebook') => ['nullable', 'url:https', 'max:255', 'regex:#^https://(www\.|m\.)?facebook\.com/#'],
                $k('general.search_indexing') => $bool,
                $k('general.robots_extra') => $str(2000),
                $k('general.logo_light') => BrandImage::rules($request, $k('general.logo_light'), BrandImage::LOGO, 1024),
                $k('general.logo_dark') => BrandImage::rules($request, $k('general.logo_dark'), BrandImage::LOGO, 1024),
                $k('general.favicon') => BrandImage::rules($request, $k('general.favicon'), BrandImage::FAVICON, 256),
            ],
            'email' => [
                $k('mail.host') => ['nullable', 'string', 'max:255', 'regex:/^[a-zA-Z0-9.\-]+$/'],
                $k('mail.port') => ['nullable', 'integer', 'min:1', 'max:65535'],
                $k('mail.encryption') => ['required', 'in:none,ssl,tls'],
                $k('mail.username') => $str(),
                $k('mail.password') => $str(),
                $k('mail.from_address') => ['required', 'email', 'max:255'],
                $k('mail.from_name') => ['required', 'string', 'max:100'],
                $k('mail.reply_to') => ['nullable', 'email', 'max:255'],
            ],
            'templates' => collect(MailTemplates::TEMPLATES)->keys()->flatMap(fn ($name) => [
                $k("templates.{$name}.subject") => ['required', 'string', 'max:200'],
                $k("templates.{$name}.body") => ['required', 'string', 'max:10000'],
                $k("templates.{$name}.action") => ['nullable', 'string', 'max:80'],
            ])->all(),
            'registration' => [
                $k('registration.enabled') => $bool,
                $k('registration.require_verification') => $bool,
                $k('registration.default_plan_id') => ['nullable', 'integer', Rule::exists('plans', 'id')->whereNull('reseller_id')],
                $k('registration.trial_days') => $int(0, 365),
            ],
            'whatsapp' => [
                $k('whatsapp.default_hourly_cap') => $int(1, 10000),
                $k('whatsapp.default_daily_cap') => $int(1, 100000),
                $k('whatsapp.default_max_numbers') => ['required', 'integer', 'min:0', 'max:1000'],
                $k('whatsapp.default_max_messages') => ['required', 'integer', 'min:0'],
                $k('whatsapp.qr_expiry_seconds') => ['required', 'integer', 'min:20', 'max:600'],
                $k('whatsapp.reconnect_attempts') => ['required', 'integer', 'min:1', 'max:50'],
                $k('whatsapp.opt_out_keywords') => $str(500),
                $k('safety.limit_day1_3') => ['required', 'integer', 'min:1', 'max:10000'],
                $k('safety.limit_day4_7') => ['required', 'integer', 'min:1', 'max:10000'],
                $k('safety.limit_week2') => ['required', 'integer', 'min:1', 'max:10000'],
                $k('safety.limit_after') => ['required', 'integer', 'min:1', 'max:100000'],
                $k('safety.min_gap') => ['required', 'integer', 'min:1', 'max:600'],
                $k('safety.max_gap') => ['required', 'integer', 'gte:'.$k('safety.min_gap'), 'max:900'],
                $k('safety.batch_size') => ['required', 'integer', 'min:0', 'max:5000'],
                $k('safety.break_min') => ['required', 'integer', 'min:0', 'max:240'],
                $k('safety.break_max') => ['required', 'integer', 'gte:'.$k('safety.break_min'), 'max:240'],
                $k('safety.window_start') => ['required', 'date_format:H:i'],
                $k('safety.window_end') => ['required', 'date_format:H:i'],
                $k('safety.fail_pct') => ['required', 'integer', 'min:1', 'max:100'],
                $k('safety.not_on_wa_pct') => ['required', 'integer', 'min:1', 'max:100'],
                $k('safety.opt_out_pct') => ['required', 'integer', 'min:1', 'max:100'],
                $k('safety.min_sample') => ['required', 'integer', 'min:5', 'max:50'],
            ],
            'payments' => [
                $k('payments.razorpay.enabled') => $bool,
                $k('payments.razorpay.key_id') => $str(),
                $k('payments.razorpay.key_secret') => $str(),
                $k('payments.razorpay.webhook_secret') => $str(),
                $k('payments.upi.enabled') => $bool,
                $k('payments.upi.vpa') => ['nullable', 'string', 'max:100', 'regex:/^[a-zA-Z0-9.\-_]{2,256}@[a-zA-Z]{2,64}$/'],
                $k('payments.upi.payee_name') => $str(100),
                $k('payments.bank.enabled') => $bool,
                $k('payments.bank.account_name') => $str(),
                $k('payments.bank.account_number') => ['nullable', 'string', 'max:34', 'regex:/^[0-9A-Za-z]+$/'],
                $k('payments.bank.ifsc') => ['nullable', 'string', 'regex:/^[A-Z]{4}0[A-Z0-9]{6}$/'],
                $k('payments.bank.bank_name') => $str(),
                $k('payments.bank.branch') => $str(),
                $k('payments.manual.enabled') => $bool,
                $k('payments.manual.instructions') => $str(2000),
                $k('billing.company_name') => $str(150),
                $k('billing.gstin') => ['nullable', 'string', 'regex:/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/'],
                $k('billing.state_code') => ['nullable', 'string', 'regex:/^[0-9]{2}$/'],
                $k('billing.address') => $str(500),
                $k('billing.gst_rate') => ['required', 'integer', 'min:0', 'max:28'],
                $k('billing.invoice_prefix') => ['required', 'string', 'max:12', 'regex:/^[A-Za-z0-9\-\/]+$/'],
                $k('billing.grace_days') => ['required', 'integer', 'min:0', 'max:60'],
                $k('billing.wallet_min_topup') => ['required', 'integer', 'min:1', 'max:100000'],
                $k('billing.addon_number_price') => ['required', 'integer', 'min:0', 'max:100000'],
                $k('billing.addon_messages_price') => ['required', 'integer', 'min:0', 'max:100000'],
            ],
            'push' => [
                $k('push.vapid_public') => ['nullable', 'string', 'max:200', 'regex:/^[A-Za-z0-9_\-]+$/'],
                $k('push.vapid_private') => ['nullable', 'string', 'max:200'],
                $k('push.subject') => ['nullable', 'string', 'max:200', 'regex:/^(mailto:|https:\/\/)/'],
            ],
            'ai' => [
                $k('ai.provider') => ['nullable', 'in:openai,anthropic'],
                $k('ai.api_key') => $str(500),
                $k('ai.model') => $str(100),
            ],
            'storage' => [
                $k('storage.driver') => ['required', 'in:local,s3'],
                $k('storage.s3_key') => $str(),
                $k('storage.s3_secret') => $str(),
                $k('storage.s3_region') => $str(50),
                $k('storage.s3_bucket') => ['nullable', 'required_if:storage__driver,s3', 'string', 'max:100'],
                $k('storage.s3_endpoint') => ['nullable', 'url', 'max:255'],
                $k('storage.s3_url') => ['nullable', 'url', 'max:255'],
            ],
            'alerts' => [
                $k('alerts.enabled') => $bool,
                $k('alerts.remind_hours') => ['required', 'integer', 'min:0', 'max:168'],
                $k('alerts.queue_stuck_jobs') => ['required', 'integer', 'min:1', 'max:100000'],
                $k('alerts.failed_jobs_spike') => ['required', 'integer', 'min:1', 'max:10000'],
                $k('alerts.disk_pct') => ['required', 'integer', 'min:50', 'max:99'],
                $k('alerts.memory_pct') => ['required', 'integer', 'min:50', 'max:99'],
                $k('alerts.number_down_minutes') => ['required', 'integer', 'min:1', 'max:1440'],
                $k('alerts.ssl_days') => ['required', 'integer', 'min:1', 'max:60'],
                $k('alerts.extra_ssl_hosts') => ['nullable', 'string', 'max:300', 'regex:/^[a-z0-9.,\s-]*$/i'],
            ],
            'marketing' => [
                $k('marketing.enabled') => $bool,
                $k('marketing.allowed_origins') => ['required', 'string', 'max:500', function ($attr, $value, $fail) {
                    foreach (array_filter(array_map('trim', explode(',', (string) $value))) as $o) {
                        if (! preg_match('#^https://[a-z0-9.-]+(:\d+)?/?$#i', $o)) {
                            $fail(__(':origin is not a valid origin (https://domain, no path).', ['origin' => $o]));
                        }
                    }
                }],
                $k('marketing.workspace_id') => ['nullable', 'integer', Rule::exists('workspaces', 'id')],
                $k('marketing.demo_pipeline') => ['required', 'string', 'max:60'],
                $k('marketing.partner_pipeline') => ['required', 'string', 'max:60'],
                $k('marketing.stage') => ['required', 'string', 'max:60'],
                $k('marketing.alerts') => $bool,
                $k('marketing.turnstile_secret') => $str(200),
                $k('marketing.limit_ip_hour') => ['required', 'integer', 'min:1', 'max:1000'],
                $k('marketing.limit_contact_day') => ['required', 'integer', 'min:1', 'max:100'],
                $k('marketing.dedupe_hours') => ['required', 'integer', 'min:0', 'max:720'],
                $k('marketing.disposable_domains') => ['nullable', 'string', 'max:20000', 'regex:/^[a-z0-9.\-\s,#]*$/i'],
                $k('marketing.disqualify_business_types') => $str(1000),
                $k('marketing.disqualify_keywords') => $str(5000),
                $k('marketing.capi_enabled') => $bool,
                $k('marketing.pixel_id') => ['nullable', 'string', 'max:30', 'regex:/^\d+$/'],
                $k('marketing.capi_token') => $str(1000),
                $k('marketing.capi_test_code') => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9_]+$/'],
                $k('marketing.capi_version') => ['required', 'string', 'regex:/^v\d{2}\.\d$/'],
            ],
            'security' => [
                $k('security.force_admin_2fa') => $bool,
                $k('security.session_lifetime') => ['required', 'integer', 'min:5', 'max:43200'],
                $k('security.login_attempts_per_email') => ['required', 'integer', 'min:1', 'max:100'],
                $k('security.login_attempts_per_ip') => ['required', 'integer', 'min:1', 'max:1000'],
                $k('security.admin_ip_allowlist') => $str(2000),
                $k('security.turnstile_enabled') => $bool,
                $k('security.turnstile_site_key') => ['nullable', 'string', 'max:100', 'regex:/^[0-9A-Za-z_-]*$/'],
                $k('security.reset_per_email_hour') => ['sometimes', 'integer', 'min:1', 'max:50'],
                $k('security.reset_per_ip_hour') => ['sometimes', 'integer', 'min:1', 'max:500'],
                $k('security.lockout_attempts') => ['sometimes', 'integer', 'min:3', 'max:50'],
                $k('security.lockout_minutes') => ['sometimes', 'integer', 'min:1', 'max:1440'],
                $k('security.signups_per_ip_day') => ['sometimes', 'integer', 'min:1', 'max:1000'],
                $k('security.attack_threshold') => ['sometimes', 'integer', 'min:5', 'max:100000'],
            ],
            'maintenance' => [
                $k('maintenance.enabled') => $bool,
                $k('maintenance.message') => $str(1000),
            ],
        };
    }

    /** Refuse an allowlist that is invalid or would lock out the admin saving it. */
    private function guardAllowlist(Request $request, string $list): void
    {
        $entries = array_values(array_filter(array_map('trim', preg_split('/[\s,]+/', $list) ?: [])));

        foreach ($entries as $entry) {
            [$ip, $bits] = array_pad(explode('/', $entry, 2), 2, null);

            if (! filter_var($ip, FILTER_VALIDATE_IP) || ($bits !== null && (! ctype_digit($bits) || (int) $bits > 128))) {
                throw ValidationException::withMessages(['security__admin_ip_allowlist' => __(':entry is not a valid IP address or CIDR range.', ['entry' => $entry])]);
            }
        }

        if ($entries !== [] && ! IpUtils::checkIp((string) $request->ip(), $entries)) {
            throw ValidationException::withMessages(['security__admin_ip_allowlist' => __('Your current IP (:ip) is not in the list; saving it would lock you out.', ['ip' => $request->ip()])]);
        }
    }

    private function deleteAsset(?string $path): void
    {
        if ($path) {
            Storage::disk(config('msgsaas.branding_disk'))->delete($path);
        }
    }
}
