<?php

namespace App\Support\Marketing;

use App\Jobs\StartJourney;
use App\Models\MarketingLead;
use App\Models\PartnerPlan;
use App\Support\Phone;
use App\Support\Settings\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * POST /api/public/leads from the marketing site. Order: honeypot → per-IP limit → validation →
 * Turnstile → disposable e-mail → per-phone / per-email limit → 24 h de-duplication → qualification
 * → store → (qualified) CRM contact + deal + admin alert → Meta CAPI Lead / QualifiedLead.
 * Returns [HTTP status, JSON body] (contract: docs/MARKETING_LEADS.md).
 */
class LeadIntake
{
    public const FORMS = ['demo', 'partner'];

    /** @return array{0: int, 1: array<string, mixed>} */
    public static function handle(Request $request): array
    {
        if (! Settings::get('marketing.enabled')) {
            return [503, ['ok' => false, 'error' => 'disabled', 'message' => 'The form is closed right now. Please try again later.']];
        }

        // Honeypot: real people never fill the hidden "hp" field. Answer like a normal not-fit lead, store nothing.
        if (trim((string) $request->input('hp', '')) !== '') {
            return [200, ['ok' => true, 'status' => 'not_fit', 'duplicate' => false, 'event_id' => null, 'qualified_event_id' => null]];
        }

        $ip = (string) $request->ip();
        $ipKey = 'leads:ip:'.$ip;
        $perIp = max(1, (int) (Settings::get('marketing.limit_ip_hour') ?? 10));
        if (RateLimiter::tooManyAttempts($ipKey, $perIp)) {
            return self::limited(RateLimiter::availableIn($ipKey));
        }
        RateLimiter::hit($ipKey, 3600);

        // Partner applications (msgcrm.in/partners) send source "partners" (and/or form "partner"): normalise to the partner form.
        if ($request->input('source') === 'partners' || $request->input('form') === 'partner') {
            $request->merge(array_filter([
                'form' => 'partner',
                'business_name' => $request->filled('business_name') ? null : $request->input('agency_name'),
                'business_type' => $request->filled('business_type') ? null : 'agency',
            ], fn ($v) => $v !== null));
        }

        $v = Validator::make($request->all(), self::rules($request));
        $v->after(function ($v) use ($request) {
            if ($request->filled('phone') && ! Phone::normalize((string) $request->input('phone'))) {
                $v->errors()->add('phone', 'Enter a valid mobile number, e.g. +91 98765 43210.');
            }
            if ($request->filled('email') && SpamChecks::disposable((string) $request->input('email'))) {
                $v->errors()->add('email', 'Please use your business or personal e-mail, not a temporary one.');
            }
        });
        if ($v->fails()) {
            return [422, ['ok' => false, 'error' => 'validation_failed', 'message' => $v->errors()->first(), 'errors' => $v->errors()->toArray()]];
        }
        $d = $v->validated();
        $phone = (string) Phone::normalize($d['phone']);
        $email = mb_strtolower(trim($d['email']));

        $hosts = array_map(fn ($o) => (string) parse_url($o, PHP_URL_HOST), self::origins());
        $turnstile = SpamChecks::turnstile($request->input('turnstile_token') ?? $request->input('cf-turnstile-response'), $ip, array_values(array_filter($hosts)));
        if ($turnstile === 'failed') {
            return [422, ['ok' => false, 'error' => 'captcha_failed', 'message' => 'Please complete the "I am human" check and try again.']];
        }

        // De-duplicate first: the same phone again within the window gets the earlier answer, nothing new is stored.
        $hours = max(0, (int) (Settings::get('marketing.dedupe_hours') ?? 24));
        if ($hours > 0 && ($prev = MarketingLead::where('phone', $phone)->where('created_at', '>=', now()->subHours($hours))->latest('id')->first())) {
            return [200, self::answer($prev, true)];
        }

        $perContact = max(1, (int) (Settings::get('marketing.limit_contact_day') ?? 3));
        foreach (['leads:phone:'.$phone, 'leads:email:'.sha1($email)] as $key) {
            if (RateLimiter::tooManyAttempts($key, $perContact)) {
                return self::limited(RateLimiter::availableIn($key));
            }
        }
        RateLimiter::hit('leads:phone:'.$phone, 86400);
        RateLimiter::hit('leads:email:'.sha1($email), 86400);

        // Partner applications that passed Turnstile and the honeypot are always qualified (they go to Admin → Partners → Applications).
        $isPartner = $d['form'] === 'partner';
        $reasons = $isPartner ? [] : LeadQualifier::reasons($d);
        $lead = DB::transaction(fn () => MarketingLead::create([
            'form' => $d['form'],
            'status' => $reasons ? 'not_fit' : 'qualified',
            'reasons' => $reasons ?: null,
            'name' => trim($d['name']),
            'business_name' => trim($d['business_name']),
            'email' => $email,
            'phone' => $phone,
            'business_type' => LeadQualifier::slug($d['business_type']),
            'team_size' => $d['team_size'] ?? null,
            'monthly_customers' => $d['monthly_customers'] ?? null,
            'city' => isset($d['city']) ? trim($d['city']) : null,
            'interests' => $d['interests'] ?? null,
            'message' => $d['message'] ?? null,
            'website' => $d['website'] ?? null,
            'clients_count' => $d['clients_range'] ?? $d['clients_count'] ?? null,
            'source' => $d['source'] ?? null,
            'agency_name' => isset($d['agency_name']) ? trim($d['agency_name']) : null,
            'partner_plan' => $d['partner_plan'] ?? null,
            'application_status' => $isPartner ? 'new' : null,
            'is_test' => str_starts_with(mb_strtoupper(trim((string) $d['name'])), 'TEST'),
            'services' => $d['services'] ?? null,
            'utm_source' => $d['utm_source'] ?? null,
            'utm_medium' => $d['utm_medium'] ?? null,
            'utm_campaign' => $d['utm_campaign'] ?? null,
            'utm_content' => $d['utm_content'] ?? null,
            'utm_term' => $d['utm_term'] ?? null,
            'ad_name' => self::adName($d),
            'fbclid' => $d['fbclid'] ?? null,
            'fbc' => $d['fbc'] ?? null,
            'fbp' => $d['fbp'] ?? null,
            'event_id' => $d['event_id'] ?? null,
            'page_url' => $d['page_url'] ?? null,
            'ip' => $ip,
            'user_agent' => Str::limit((string) ($request->userAgent() ?: ($d['user_agent'] ?? '')), 497) ?: null,
            'checks' => ['turnstile' => $turnstile, ...(! empty($d['whatsapp_consent']) ? ['whatsapp_consent' => true] : [])],
        ]));

        if ($lead->isQualified()) {
            rescue(fn () => LeadCrm::push($lead));
            rescue(fn () => LeadCrm::alert($lead));
            rescue(fn () => StartJourney::dispatch('lead', $lead->id)->afterCommit()); // customer journey J2 / J3
        }

        // Meta: "Lead" only for qualified leads (as the browser pixel does, same event_id so Meta de-duplicates);
        // not-fit leads are a custom "LeadNotFit" (no value), so ads optimise on real leads only.
        $custom = ['content_category' => $lead->form, 'business_type' => $lead->business_type];
        if ($lead->isQualified()) {
            MetaCapi::queue($lead, 'Lead', self::eventId($lead), $custom);
            MetaCapi::queue($lead, 'QualifiedLead', self::eventId($lead).'-q', $custom);
        } else {
            MetaCapi::queue($lead, 'LeadNotFit', self::eventId($lead), $custom);
        }

        return [200, self::answer($lead->fresh(), false)];
    }

    /** @return array<string, mixed> */
    private static function rules(Request $request): array
    {
        $partner = $request->input('form') === 'partner';
        $str = fn (int $max, bool $required = false) => [$required ? 'required' : 'nullable', 'string', "max:{$max}"];
        $list = fn () => ['nullable', 'array', 'max:20'];

        return [
            'form' => ['required', 'in:'.implode(',', self::FORMS)],
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'business_name' => $str(150, true),
            'email' => ['required', 'string', 'email:rfc', 'max:190'],
            'phone' => ['required', 'string', 'max:30'],
            'business_type' => [...$str(50, true), 'regex:/^[\pL\pN _\/&.-]+$/u'],
            'team_size' => $str(30),
            'monthly_customers' => $str(30),
            'city' => $str(80),
            'interests' => $list(),
            'interests.*' => ['string', 'max:60'],
            'message' => $str(1000),
            'website' => $partner ? ['nullable', 'string', 'max:200', 'regex:/^(https?:\/\/)?[a-z0-9.-]+\.[a-z]{2,}(\/\S*)?$/i'] : ['prohibited'],
            'clients_count' => $partner ? $str(30) : ['prohibited'],
            'source' => ['nullable', 'string', 'max:20', 'regex:/^[a-z0-9_-]+$/'],
            'agency_name' => $partner ? $str(150) : ['prohibited'],
            'clients_range' => $partner ? ['nullable', 'in:1-10,11-50,51-200,200+'] : ['prohibited'],
            'partner_plan' => $partner ? ['nullable', 'in:'.implode(',', [...PartnerPlan::pluck('slug')->all(), 'not-sure'])] : ['prohibited'],
            'services' => $partner ? $list() : ['prohibited'],
            'services.*' => ['string', 'max:60'],
            'utm_source' => $str(200), 'utm_medium' => $str(200), 'utm_campaign' => $str(200), 'utm_content' => $str(200), 'utm_term' => $str(200),
            'fbclid' => [...$str(500), 'regex:/^[A-Za-z0-9_-]+$/'],
            'fbc' => [...$str(500), 'regex:/^fb\.\d\.\d+\.[A-Za-z0-9_-]+$/'],
            'fbp' => [...$str(200), 'regex:/^fb\.\d\.\d+\.\d+$/'],
            'event_id' => [...$str(100), 'regex:/^[A-Za-z0-9._:-]+$/'],
            'page_url' => ['nullable', 'string', 'max:500', 'url:https,http'],
            'user_agent' => $str(500),
            // Optional "OK to message me on WhatsApp" tick box: Follow-ups count the lead as opted in (Admin → Follow-ups → Settings).
            'whatsapp_consent' => ['nullable', 'boolean'],
        ];
    }

    /** Ad name for reports and tags: utm_content (Meta: {{ad.name}}), else utm_campaign. */
    private static function adName(array $d): ?string
    {
        $name = trim((string) ($d['utm_content'] ?? '')) ?: trim((string) ($d['utm_campaign'] ?? ''));

        return $name !== '' ? Str::limit($name, 197) : null;
    }

    public static function eventId(MarketingLead $lead): string
    {
        return $lead->event_id ?: 'lead-'.$lead->id;
    }

    /** @return array<string, mixed> */
    private static function answer(MarketingLead $lead, bool $duplicate): array
    {
        return [
            'ok' => true,
            'status' => $lead->status,
            'duplicate' => $duplicate,
            'event_id' => self::eventId($lead),
            'qualified_event_id' => $lead->isQualified() ? self::eventId($lead).'-q' : null,
        ];
    }

    /** @return array{0: int, 1: array<string, mixed>} */
    private static function limited(int $seconds): array
    {
        return [429, ['ok' => false, 'error' => 'rate_limited', 'message' => 'Too many requests. Please try again later.', 'retry_after' => $seconds]];
    }

    /** @return list<string> e.g. https://msgcrm.in */
    public static function origins(): array
    {
        return array_values(array_filter(array_map(fn ($o) => rtrim(trim($o), '/'), explode(',', (string) Settings::get('marketing.allowed_origins')))));
    }
}
