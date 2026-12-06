<?php

namespace App\Support\AdminAlerts;

use App\Models\Invoice;
use App\Models\MarketingLead;
use App\Models\Payment;
use App\Models\Reseller;
use App\Models\SupportTicket;
use App\Models\User;
use App\Models\WaNumber;
use App\Models\Workspace;
use App\Support\Admin\AbuseSignals;
use App\Support\Admin\ClientInfo;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use libphonenumber\PhoneNumberUtil;

/**
 * Builds the admin alerts for platform events (payments, sign-ups, tickets, abuse, the not-fit digest), so the
 * places that raise them stay one line long. Only payments the platform collects alert; reseller-collected ones
 * are the reseller's business.
 */
class PlatformEvents
{
    private static function money(float|string|null $v): string
    {
        return '₹'.number_format((float) $v, 2);
    }

    /** @return list<array{0: string, 1: mixed, 2?: string}> */
    private static function paymentFields(Payment $p, ?Workspace $ws): array
    {
        $o = $ws?->owner;
        $digits = preg_replace('/\D/', '', (string) $o?->phone);

        return [['Customer', $o?->name], ['Phone', AdminAlerts::prettyPhone($o?->phone), $digits ? 'https://wa.me/'.$digits : null], ['Email', $o?->email, $o?->email ? 'mailto:'.$o->email : null],
            ['Workspace', $ws?->name], ['Plan', $p->describe()], ['Amount (incl. GST)', self::money($p->total)],
            ['Breakdown', 'Subtotal '.self::money($p->subtotal).((float) $p->discount > 0 ? ' − discount '.self::money($p->discount) : '').' + GST '.self::money($p->tax)],
            ['Method', strtoupper((string) $p->method)], ['Invoice', self::invoiceNo($p)], ['Reference', $p->reference], ['Payment', '#'.$p->id]];
    }

    private static function invoiceNo(Payment $p): string
    {
        return (string) (Invoice::withoutGlobalScopes()->where('payment_id', $p->id)->value('number') ?? ($p->status === 'approved' ? '–' : 'issued on approval'));
    }

    /** @return array<string, mixed> the WhatsApp / subject variables shared by the payment alerts */
    private static function paymentVars(Payment $p, ?Workspace $ws): array
    {
        $o = $ws?->owner;

        return ['amount' => self::money($p->total), 'what' => $p->describe(), 'workspace' => $ws?->name, 'method' => strtoupper((string) $p->method),
            'customer' => $o?->name, 'phone' => AdminAlerts::prettyPhone($o?->phone), 'email' => $o?->email, 'invoice' => self::invoiceNo($p)];
    }

    private static function platformCollected(Payment $p): bool
    {
        return ! $p->collected_by_reseller && $p->purpose !== 'partner';
    }

    /** Approved payment: the workspace's first one, or a plan (new subscription / renewal). */
    public static function paymentApproved(Payment $p): void
    {
        if (! self::platformCollected($p) || (float) $p->total <= 0 || $p->method === 'wallet') {
            return;
        }
        $first = ! Payment::withoutGlobalScopes()->where('workspace_id', $p->workspace_id)->where('status', 'approved')->whereKeyNot($p->id)->exists();
        if (! $first && $p->purpose !== 'plan') {
            return;
        }
        $ws = Workspace::withoutGlobalScopes()->with('owner')->find($p->workspace_id);
        AdminAlerts::fire('payment_received', ['kind' => $first ? 'First payment' : 'Subscription payment', ...self::paymentVars($p, $ws)], self::paymentFields($p, $ws), '/admin/payments');
    }

    /** UPI / bank proof submitted, Razorpay failure or amount mismatch. */
    public static function paymentAttention(Payment $p, string $state, ?string $reason = null): void
    {
        if (! self::platformCollected($p)) {
            return;
        }
        $ws = Workspace::withoutGlobalScopes()->with('owner')->find($p->workspace_id);
        AdminAlerts::fire('payment_attention', ['state' => $state, ...self::paymentVars($p, $ws), 'reason' => $reason], [...self::paymentFields($p, $ws), ['Status', $state], ['Note', $reason]], '/admin/payments');
    }

    public static function refund(Payment $p, User $by, string $reason): void
    {
        $ws = Workspace::withoutGlobalScopes()->with('owner')->find($p->workspace_id);
        AdminAlerts::fire('refund_marked', ['amount' => self::money($p->total), 'workspace' => $ws?->name, 'by' => $by->name],
            [...self::paymentFields($p, $ws), ['Reason', $reason], ['Marked by', $by->name]], '/admin/payments');
    }

    public static function planExpired(Workspace $ws, string $plan): void
    {
        if ($ws->reseller_id) {
            return; // the reseller's customer: their business
        }
        AdminAlerts::fire('subscription_ended', ['state' => 'Plan expired', 'plan' => $plan, 'workspace' => $ws->name],
            [['Workspace', $ws->name], ['Owner', $ws->owner?->email], ['Plan', $plan], ['Expired', $ws->plan_expires_at?->toFormattedDateString()]], '/admin/workspaces/'.$ws->id);
    }

    /** New account. Runs inside the registration request, so the request carries the IP country and first-touch cookie. */
    public static function signup(User $user): void
    {
        $ws = $user->currentWorkspace ?? $user->workspaces()->first();
        $plan = $ws?->plan?->name;
        $until = $ws?->plan_expires_at; // a new account's plan with an end date is its trial
        $planText = $until ? ($plan ?: 'Trial').' (trial until '.$until->toFormattedDateString().')' : ($plan ?: 'No plan yet');
        $partner = $user->referred_by_reseller_id ? Reseller::find($user->referred_by_reseller_id) : null;
        $ref = $partner ? 'Partner: '.$partner->name.($partner->referral_code ? ' ('.$partner->referral_code.')' : '') : null;
        $reseller = $ws?->reseller_id ? Reseller::find($ws->reseller_id) : null;

        $touch = self::firstTouch();
        if (self::looksLikeTest($touch['utm_source'] ?? null, $touch['utm_campaign'] ?? null, $touch['utm_content'] ?? null)) {
            $touch = []; // a test link (utm "test", "endpoint-check", …) is not a source
        }
        // Only a real lead from the last 30 days: never test leads, leads from test commands or with test UTM / ad values.
        $lead = MarketingLead::where(fn ($q) => $q->where('email', mb_strtolower((string) $user->email))->when($user->phone, fn ($q) => $q->orWhere('phone', preg_replace('/\D/', '', (string) $user->phone))))
            ->where('created_at', '>=', now()->subDays(30))->where('is_test', false)->latest('id')->get()
            ->first(fn (MarketingLead $l) => ! str_starts_with(mb_strtoupper(trim((string) $l->name)), 'TEST') && ! self::looksLikeTest($l->utm_source, $l->utm_campaign, $l->ad_name, $l->utm_content ?? null));
        $utm = collect([$touch['utm_source'] ?? $lead?->utm_source, $touch['utm_campaign'] ?? $lead?->utm_campaign])->filter()->implode(' / ');
        $origin = $lead?->ad_name ? 'Meta ad "'.$lead->ad_name.'"'.($utm ? ' · utm '.$utm : '') : ($utm ? 'utm '.$utm : ($lead ? 'marketing-site lead #'.$lead->id : (($touch['referrer'] ?? null) ? 'referrer '.$touch['referrer'] : null)));
        $source = implode(' · ', array_filter([$ref, $origin])) ?: 'Direct'; // partner ref code + name, Meta ad / UTM, or Direct
        $country = request() ? ClientInfo::location(request()) : null;
        $phoneCountry = self::phoneCountry($user->phone);
        $digits = preg_replace('/\D/', '', (string) $user->phone);
        $tz = (string) (Settings::get('general.timezone') ?: 'Asia/Kolkata');
        $trialEnd = $until?->setTimezone($tz)->format('j M Y, g:i A');
        $time = ($user->created_at ?? now())->setTimezone($tz)->format('j M Y, g:i A').' IST';
        $verified = $user->email_verified_at ? 'yes' : 'no';

        AdminAlerts::fire('signup', [
            'name' => $user->name, 'email' => $user->email, 'verified' => $verified, 'phone' => AdminAlerts::prettyPhone($user->phone), 'wa_link' => $digits ? 'wa.me/'.$digits : null,
            'workspace' => $ws?->name, 'plan' => $plan ? $plan.($until ? ' (trial)' : '') : 'No plan yet', 'trial_end' => $trialEnd,
            'ref' => $ref, 'source' => $source, 'country' => $phoneCountry ?? $country, 'time' => $time,
        ], [
            ['Name', $user->name], ['Phone', AdminAlerts::prettyPhone($user->phone) ?: 'not given', $digits ? 'https://wa.me/'.$digits : null],
            ['Email', $user->email.' (verified: '.$verified.')', 'mailto:'.$user->email],
            ['WhatsApp updates', $user->whatsapp_optin === null ? null : ($user->whatsapp_optin ? 'yes (ticked)' : 'no, e-mail only')],
            ['Workspace', $ws?->name], ['Plan', $planText], ['Trial ends', $trialEnd], ['Reseller', $reseller?->name], ['Referred by', $ref],
            ['Source', $source], ['UTM campaign', $touch['utm_campaign'] ?? $lead?->utm_campaign], ['Landing page', $touch['landing'] ?? null],
            ['Country (phone)', $phoneCountry], ['Country (IP)', $country ?? 'unknown'], ['Signed up', $time], ['IP', request()?->ip()],
        ], '/admin/users/'.$user->id, ['tag' => 'signup-'.$user->id]);
    }

    /** UTM / ad values used by tests and endpoint checks ("test", "endpoint-check", "smoke", "e2e", …). */
    public static function looksLikeTest(?string ...$values): bool
    {
        foreach ($values as $v) {
            if ($v !== null && preg_match('/\b(test|testing|endpoint[-_ ]?check|smoke|e2e|qa|dummy)\b/i', $v)) {
                return true;
            }
        }

        return false;
    }

    /** "India (+91)" from a phone number's country code. */
    public static function phoneCountry(?string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $phone);
        if (! $digits) {
            return null;
        }
        try {
            $util = PhoneNumberUtil::getInstance();
            $n = $util->parse('+'.$digits, 'IN');
            $region = $util->getRegionCodeForNumber($n);
            $name = $region && class_exists(\Locale::class) ? \Locale::getDisplayRegion('-'.$region, 'en') : $region;

            return trim(($name ?: 'Unknown').' (+'.$n->getCountryCode().')');
        } catch (\Throwable) {
            return null;
        }
    }

    /** Daily 9:30 IST: direct trials that ended in the last 24 hours without a payment (name, phone, plan). */
    public static function trialEndedDigest(): int
    {
        $ws = Workspace::withoutGlobalScopes()->with(['owner', 'plan'])->whereNull('reseller_id')->whereBetween('plan_expires_at', [now()->subDay(), now()])->get()
            ->filter(fn (Workspace $w) => $w->owner && ! $w->owner->is_super_admin && ! $w->owner->referred_by_reseller_id && ! $w->owner->reseller_id
                && ! Payment::withoutGlobalScopes()->where('workspace_id', $w->id)->where('status', 'approved')->where('purpose', 'plan')->where('total', '>', 0)->exists())
            ->values();
        if ($ws->isEmpty()) {
            return 0;
        }
        $tz = (string) (Settings::get('general.timezone') ?: 'Asia/Kolkata');
        $line = fn (Workspace $w) => [$w->owner->name, AdminAlerts::prettyPhone($w->owner->phone) ?: $w->owner->email, $w->plan?->name ?? 'Trial'];
        AdminAlerts::fire('trial_ended_digest', [
            'count' => (string) $ws->count(), 'date' => now()->setTimezone($tz)->format('j M Y'),
            'list' => $ws->take(20)->map(fn ($w) => '• '.implode(' · ', array_filter($line($w))))->implode("\n").($ws->count() > 20 ? "\n…and ".($ws->count() - 20).' more' : ''),
        ], $ws->map(fn (Workspace $w) => [Str::limit($w->owner->name.' ('.$w->name.')', 60), implode(' · ', array_filter([...$line($w), $w->owner->email, 'ended '.$w->plan_expires_at->setTimezone($tz)->format('j M, g:i A')])),
            ''])->all(), '/admin/followups?stages[]=trial_ended');

        return $ws->count();
    }

    /** @return array<string, string> utm_* / referrer / landing captured on the register page (first touch, 60 days) */
    public static function firstTouch(): array
    {
        $raw = request()?->cookie('first_touch');
        $d = is_string($raw) ? json_decode($raw, true) : null;

        return is_array($d) ? array_map(fn ($v) => Str::limit((string) $v, 200, ''), array_filter($d, 'is_scalar')) : [];
    }

    public static function emailVerified(User $user): void
    {
        $ws = $user->currentWorkspace ?? $user->workspaces()->first();
        AdminAlerts::fire('signup_milestone', ['milestone' => 'E-mail verified', 'name' => $user->name, 'email' => $user->email, 'workspace' => $ws?->name],
            [['Name', $user->name], ['Email', $user->email], ['Workspace', $ws?->name], ['Signed up', $user->created_at?->diffForHumans()]], '/admin/users/'.$user->id);
    }

    /** The workspace's first number ever connected. */
    public static function firstNumber(WaNumber $number): void
    {
        $ws = Workspace::withoutGlobalScopes()->with('owner')->find($number->workspace_id);
        if (! $ws || WaNumber::withoutGlobalScopes()->where('workspace_id', $ws->id)->whereKeyNot($number->id)->whereNotNull('first_linked_at')->exists()) {
            return;
        }
        AdminAlerts::fire('signup_milestone', ['milestone' => 'First number connected', 'name' => $ws->owner?->name, 'email' => $ws->owner?->email, 'workspace' => $ws->name],
            [['Workspace', $ws->name], ['Owner', $ws->owner?->email], ['Number', AdminAlerts::prettyPhone($number->phone)], ['Signed up', $ws->created_at?->diffForHumans()]], '/admin/workspaces/'.$ws->id);
    }

    public static function ticket(SupportTicket $t, User $by, string $body): void
    {
        $ws = $t->workspace_id ? Workspace::withoutGlobalScopes()->find($t->workspace_id) : null;
        AdminAlerts::fire('ticket_new', ['ref' => $t->reference(), 'subject' => $t->subject, 'priority' => $t->priority, 'workspace' => $ws?->name, 'name' => $by->name],
            [['Ticket', $t->reference()], ['Subject', $t->subject], ['Priority', $t->priority], ['From', $by->name.' <'.$by->email.'>'], ['Workspace', $ws?->name], ['Message', Str::limit($body, 1500)]],
            '/admin/tickets/'.$t->id, ['urgent' => $t->priority === 'urgent']);
    }

    /** Workspaces newly showing abuse signals (checked every 15 minutes; each alerts once a day). */
    public static function abuseScan(): int
    {
        $n = 0;
        foreach (AbuseSignals::flagged() as $row) {
            $id = $row['workspace']['id'];
            if (! Cache::add("admin-alerts:abuse:{$id}", 1, 86400)) {
                continue;
            }
            $signals = collect($row['signals'])->map(fn ($s) => match ($s) {
                'failures' => $row['failure_rate'].'% failed', 'optouts' => $row['optouts'].' opt-outs', 'spike' => $row['sent'].' sent (daily avg '.$row['daily_avg'].')', default => $s,
            })->implode(', ');
            AdminAlerts::fire('abuse', ['workspace' => $row['workspace']['name'], 'signals' => $signals],
                [['Workspace', $row['workspace']['name']], ['Owner', $row['workspace']['owner']['email'] ?? null], ['Plan', $row['workspace']['plan']], ['Signals', $signals], ['Sent (24 h)', $row['sent']], ['Failed', $row['failed']], ['Opt-outs', $row['optouts']]],
                '/admin/abuse');
            $n++;
        }

        return $n;
    }

    /** Daily e-mail summary of not-fit leads from the last 24 hours (9:00 IST). */
    public static function notFitDigest(): int
    {
        $leads = MarketingLead::where('status', 'not_fit')->where('created_at', '>=', now()->subDay())->orderBy('id')->get();
        if ($leads->isEmpty()) {
            return 0;
        }
        $fields = $leads->map(fn (MarketingLead $l) => [
            Str::limit($l->business_name.($l->city ? ', '.$l->city : ''), 60),
            trim($l->name.' · '.Str::headline(str_replace('_', ' ', (string) $l->business_type)).' · '.collect((array) $l->reasons)->map(fn ($r) => str_replace(['business_type:', 'keyword:'], ['type: ', 'word: '], (string) $r))->implode(', ').($l->ad_name ? ' · ad: '.$l->ad_name : '')),
        ])->all();
        $tz = (string) (Settings::get('general.timezone') ?: 'Asia/Kolkata');
        AdminAlerts::fire('lead_not_fit_digest', ['count' => (string) $leads->count(), 'date' => now()->setTimezone($tz)->format('j M Y')], $fields, '/admin/marketing-leads?status=not_fit');

        return $leads->count();
    }
}
