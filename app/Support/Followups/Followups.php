<?php

namespace App\Support\Followups;

use App\Jobs\ProcessFollowups;
use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\Contact;
use App\Models\ContactImport;
use App\Models\Coupon;
use App\Models\Flow;
use App\Models\FollowupMessage;
use App\Models\FollowupPerson;
use App\Models\MarketingLead;
use App\Models\Message;
use App\Models\Payment;
use App\Models\User;
use App\Models\WaNumber;
use App\Models\Workspace;
use App\Support\AdminAlerts\AdminAlerts;
use App\Support\Billing\Pricing;
use App\Support\Platform\PlatformWhatsApp;
use App\Support\Settings\Settings;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use App\Support\Time;

/**
 * Admin → Sales & growth → Follow-ups. Keeps one followup_people row per direct MsgCRM person:
 *  - qualified website leads that have not signed up (not test, not not-fit, not an approved partner);
 *  - direct sign-ups: owners of a workspace with no reseller, who are not super admins, not tied to a reseller
 *    and not referred by a partner (partners' and legacy resellers' customers never appear).
 * sync() recomputes stage chips and the WhatsApp opt-in; queue()/bulk() add follow-up messages that
 * FollowupSender sends through a throttled queue (daily cap, 60-90 s spacing, 10:00-19:00 IST window).
 */
class Followups
{
    public const OPTIN = ['in', 'email', 'out'];

    // ---------------------------------------------------------------- settings

    /** The Platform WhatsApp number (its fallback while it is down; the main one, disconnected, when neither is up). */
    public static function sender(): ?WaNumber
    {
        return PlatformWhatsApp::active() ?? PlatformWhatsApp::main();
    }

    /** @return array{address: string, name: string, reply_to: ?string} the Admin alerts From addresses, with the follow-up name */
    public static function mailFrom(): array
    {
        $choices = AdminAlerts::fromChoices();
        $chosen = mb_strtolower(trim((string) Settings::get('followups.mail_from_address')));
        $base = AdminAlerts::from();

        return ['address' => in_array($chosen, $choices, true) ? $chosen : $base['address'], 'name' => trim((string) Settings::get('followups.mail_from_name')) ?: 'MsgCRM', 'reply_to' => $base['reply_to']];
    }

    public static function tz(): string
    {
        return (string) (Settings::get('general.timezone') ?: 'Asia/Kolkata');
    }

    public static function inWindow(?CarbonInterface $at = null): bool
    {
        $t = ($at ?? now())->setTimezone(self::tz())->format('H:i');

        return $t >= (string) Settings::get('followups.window_start') && $t < (string) Settings::get('followups.window_end');
    }

    /** @return list<array{id: string, stage: string, wait_hours: int, channel: string, repeats: int, every_days: int, enabled: bool}> */
    public static function rules(): array
    {
        $rules = json_decode((string) Settings::get('followups.rules'), true);

        return is_array($rules) ? array_values(array_filter($rules, 'is_array')) : self::defaultRules();
    }

    /** Suggested rules (automation itself stays off until switched on). */
    public static function defaultRules(): array
    {
        $r = fn (string $stage, int $wait, int $repeats, int $every, bool $on = true) => ['id' => $stage.'-1', 'stage' => $stage, 'wait_hours' => $wait, 'channel' => 'whatsapp', 'repeats' => $repeats, 'every_days' => $every, 'enabled' => $on];

        return [$r('lead_new', 2, 1, 3), $r('email_unverified', 24, 0, 3), $r('wa_not_connected', 24, 1, 3), $r('trial_active', 24, 0, 3),
            $r('trial_ended', 12, 1, 4), $r('payment_pending', 6, 0, 2), $r('renewal_due', 0, 1, 3), $r('expired', 48, 0, 7, false)];
    }

    // ---------------------------------------------------------------- sync

    /** Recompute everyone. Small data (direct people only), so it runs in one pass every few minutes and on demand. */
    public static function sync(): int
    {
        $now = now();
        $users = User::query()->where('is_super_admin', false)->whereNull('reseller_id')->whereNull('referred_by_reseller_id')->get();
        $owned = Workspace::withoutGlobalScopes()->whereIn('owner_id', $users->pluck('id'))->orderBy('id')->get()->groupBy('owner_id');
        $allUsers = User::withTrashed()->get(['id', 'email', 'phone', 'is_super_admin', 'reseller_id', 'referred_by_reseller_id']);
        $byEmail = $allUsers->keyBy(fn ($u) => mb_strtolower((string) $u->email));
        $byPhone = $allUsers->filter(fn ($u) => $u->phone)->keyBy(fn ($u) => preg_replace('/\D/', '', (string) $u->phone));

        $leads = MarketingLead::where('status', 'qualified')->where('is_test', false)->whereNull('reseller_id')->orderBy('id')->get()
            ->reject(fn (MarketingLead $l) => str_starts_with(mb_strtoupper(trim((string) $l->name)), 'TEST'));
        $leadUser = fn (MarketingLead $l) => $l->user_id ?: ($byEmail[mb_strtolower((string) $l->email)]->id ?? ($l->phone ? ($byPhone[$l->phone]->id ?? null) : null));

        $seen = [];
        $leadForUser = [];
        foreach ($leads as $l) {
            if ($uid = $leadUser($l)) {
                $leadForUser[$uid] = $l; // the latest lead wins
            }
        }

        $sender = self::sender();
        $logins = AuditLog::where('action', 'auth.login')->whereIn('actor_id', $users->pluck('id'))->groupBy('actor_id')->selectRaw('actor_id, max(created_at) as at')->pluck('at', 'actor_id');

        foreach ($users as $u) {
            $ws = ($owned[$u->id] ?? collect())->first(fn ($w) => ! $w->reseller_id);
            if (! $ws || ($owned[$u->id] ?? collect())->contains(fn ($w) => $w->reseller_id)) {
                continue; // invited team members, and customers of a reseller / partner
            }
            $lead = $leadForUser[$u->id] ?? null;
            $person = FollowupPerson::where('user_id', $u->id)->first()
                ?? ($lead ? FollowupPerson::where('marketing_lead_id', $lead->id)->first() : null)
                ?? new FollowupPerson;
            self::fillUser($person, $u, $ws, $lead, $logins[$u->id] ?? null);
            $seen[] = self::save($person, $now);
        }

        foreach ($leads as $l) {
            $uid = $leadUser($l);
            if ($uid) {
                continue; // signed up: shown as the user (or excluded with them)
            }
            $person = FollowupPerson::where('marketing_lead_id', $l->id)->first() ?? new FollowupPerson;
            $person->forceFill([
                'kind' => 'lead', 'user_id' => null, 'marketing_lead_id' => $l->id, 'workspace_id' => null,
                'name' => $l->name, 'business' => $l->business_name ?: $l->agency_name, 'email' => $l->email, 'phone' => $l->phone,
                ...self::source($l), 'signed_up_at' => null, 'first_seen_at' => $l->created_at, 'trial_days_left' => null, 'paid_at' => null,
            ]);
            $person->stages = array_values(array_filter(['lead_new', $person->had_demo ? 'had_demo' : null]));
            $seen[] = self::save($person, $now);
        }

        // People who no longer qualify (became a partner, merged, deleted): drop them unless they have history.
        FollowupPerson::whereNotIn('id', $seen ?: [0])->whereDoesntHave('messages')->delete();
        FollowupPerson::whereNotIn('id', $seen ?: [0])->whereNull('done_at')->update(['done_at' => $now, 'done_reason' => 'left']);

        self::refreshOptin($sender);
        self::refreshRevenue();

        return count($seen);
    }

    private static function source(?MarketingLead $l): array
    {
        if (! $l) {
            return ['source' => 'direct', 'source_detail' => 'Direct sign-up'];
        }
        $ad = $l->ad_name || in_array(mb_strtolower((string) $l->utm_source), ['meta', 'facebook', 'fb', 'instagram', 'ig'], true) || $l->fbclid;
        $utm = collect([$l->utm_source, $l->utm_campaign])->filter()->implode(' / ');
        $form = $l->form === 'partner' ? 'partner form' : 'demo form';

        return ['source' => $ad ? 'ad' : 'organic', 'source_detail' => Str::limit(trim(($ad ? 'Ad'.($l->ad_name ? ': '.$l->ad_name : '') : 'Website lead').' · '.$form.($utm ? ' · utm '.$utm : '')), 250, '…')];
    }

    private static function fillUser(FollowupPerson $p, User $u, Workspace $ws, ?MarketingLead $lead, ?string $lastLogin): void
    {
        $now = CarbonImmutable::now();
        $payments = Payment::withoutGlobalScopes()->where('workspace_id', $ws->id)->where(fn ($q) => $q->where('collected_by_reseller', false)->orWhereNull('collected_by_reseller'))->where('purpose', '!=', 'partner')->get(['id', 'status', 'purpose', 'total', 'created_at', 'reviewed_at']);
        $paidRows = $payments->where('status', 'approved')->where('purpose', 'plan')->filter(fn ($x) => (float) $x->total > 0);
        $paidEver = $paidRows->isNotEmpty();
        $lastApproved = $payments->where('status', 'approved')->max('created_at');
        $pending = $payments->whereIn('status', ['pending', 'review'])->isNotEmpty()
            || $payments->whereIn('status', ['failed', 'rejected'])->filter(fn ($x) => $x->created_at->gt($now->subDays(14)) && (! $lastApproved || $x->created_at->gt($lastApproved)))->isNotEmpty();
        $expires = $ws->plan_expires_at ? CarbonImmutable::parse($ws->plan_expires_at) : null;
        $connected = WaNumber::withoutGlobalScopes()->where('workspace_id', $ws->id)->whereNotNull('first_linked_at')->exists();
        $notUsed = $connected && WaNumber::withoutGlobalScopes()->where('workspace_id', $ws->id)->where('first_linked_at', '<=', $now->subDay())->exists() && ! self::usedProduct($ws->id);
        $trialActive = ! $paidEver && $expires && $expires->isFuture();
        $trialEnded = ! $paidEver && $expires && $expires->isPast();
        $expired = ($paidEver && $expires && $expires->isPast()) || in_array($ws->status, ['cancelled', 'canceled'], true);
        $neverLoggedIn = $u->created_at->lt($now->subDay()) && (! $lastLogin || CarbonImmutable::parse($lastLogin)->lte($u->created_at->addMinutes(30)));
        $hadDemo = $p->had_demo || ($lead && $lead->form === 'demo');

        $p->forceFill([
            'kind' => 'user', 'user_id' => $u->id, 'marketing_lead_id' => $lead?->id ?? $p->marketing_lead_id, 'workspace_id' => $ws->id,
            'name' => $u->name, 'business' => $lead?->business_name ?: ($ws->name !== $u->name."'s workspace" ? $ws->name : null),
            'email' => $u->email, 'phone' => $u->phone ? preg_replace('/\D/', '', (string) $u->phone) : $lead?->phone,
            ...self::source($lead), 'signed_up_at' => $u->created_at, 'first_seen_at' => $lead?->created_at ?? $u->created_at,
            'trial_days_left' => $trialActive ? max(0, (int) ceil($now->diffInHours($expires) / 24)) : null,
            'paid_at' => $paidEver ? $paidRows->min('created_at') : null, 'had_demo' => $hadDemo,
            'wa_consent' => $u->whatsapp_optin, 'locale' => $u->locale, // the sign-up form's WhatsApp tick (null = signed up before it existed)
        ]);
        $p->stages = array_values(array_filter([
            ! $u->email_verified_at ? 'email_unverified' : null,
            $neverLoggedIn ? 'never_logged_in' : null,
            ! $connected ? 'wa_not_connected' : null,
            $notUsed ? 'connected_not_used' : null,
            $connected && ! $paidEver && ! $trialActive && ! $trialEnded && ! $expired ? 'connected_no_plan' : null,
            $trialActive ? 'trial_active' : null,
            $trialEnded ? 'trial_ended' : null,
            $pending ? 'payment_pending' : null,
            $paidEver && $expires && $expires->isFuture() && $expires->lte($now->addDays(7)) ? 'renewal_due' : null,
            $expired ? 'expired' : null,
            $hadDemo ? 'had_demo' : null,
        ]));
    }

    /** Any real use of the product: a message sent (not number warm-up), a campaign, a chatbot flow or imported contacts. */
    public static function usedProduct(int $workspaceId): bool
    {
        return Message::withoutGlobalScopes()->where('workspace_id', $workspaceId)->where('direction', 'out')->where(fn ($q) => $q->whereNull('source')->orWhere('source', '!=', 'warmup'))->exists()
            || Campaign::withoutGlobalScopes()->where('workspace_id', $workspaceId)->exists()
            || Flow::withoutGlobalScopes()->where('workspace_id', $workspaceId)->exists()
            || ContactImport::withoutGlobalScopes()->where('workspace_id', $workspaceId)->where('created_count', '>', 0)->exists();
    }

    private static function save(FollowupPerson $p, CarbonInterface $now): int
    {
        $since = (array) $p->stage_since;
        $next = [];
        foreach ($p->stageKeys() as $s) {
            $next[$s] = $since[$s] ?? $now->toIso8601String();
        }
        $p->stage_since = $next;
        $p->synced_at = $now;
        $p->save();

        return $p->id;
    }

    /** WhatsApp opt-in: admin override > opted out / in on the sender's contact > they messaged us > the lead form's tick box. */
    public static function refreshOptin(?WaNumber $sender = null): void
    {
        $sender ??= self::sender();
        $people = FollowupPerson::all();
        $phones = $people->pluck('phone')->filter()->unique()->values();
        $contacts = $sender ? Contact::withoutGlobalScopes()->where('workspace_id', $sender->workspace_id)->whereIn('phone', $phones)->get(['phone', 'opted_in_at', 'opted_out_at'])->keyBy('phone') : collect();
        $wrote = $sender ? Message::withoutGlobalScopes()->where('workspace_id', $sender->workspace_id)->where('direction', 'in')->whereIn('remote_phone', $phones)->distinct()->pluck('remote_phone')->flip() : collect();
        $leads = MarketingLead::whereIn('id', $people->pluck('marketing_lead_id')->filter())->get(['id', 'form', 'checks'])->keyBy('id');
        $rule = (string) Settings::get('followups.lead_optin');

        foreach ($people as $p) {
            $c = $p->phone ? ($contacts[$p->phone] ?? null) : null;
            $lead = $p->marketing_lead_id ? ($leads[$p->marketing_lead_id] ?? null) : null;
            $optin = match (true) {
                in_array($p->optin_manual, ['in', 'out'], true) => $p->optin_manual,
                ! $p->phone => 'email',
                (bool) $c?->opted_out_at, (bool) $p->journey_wa_off_at => 'out',
                $p->wa_consent === true, (bool) $c?->opted_in_at, isset($wrote[$p->phone]) => 'in',
                $lead && (! empty($lead->checks['whatsapp_consent']) || ($rule === 'form' && $lead->form === 'demo')) => 'in',
                default => 'email',
            };
            if ($p->optin !== $optin) {
                $p->forceFill(['optin' => $optin])->save();
            }
        }
    }

    /** Revenue and "paid after a follow-up" for the tracker; a payment after the first follow-up stops the pre-sale automation. */
    private static function refreshRevenue(): void
    {
        FollowupPerson::whereNotNull('first_followup_at')->whereNotNull('workspace_id')->each(function (FollowupPerson $p) {
            $sum = (float) Payment::withoutGlobalScopes()->where('workspace_id', $p->workspace_id)->where('status', 'approved')->where(fn ($q) => $q->where('collected_by_reseller', false)->orWhereNull('collected_by_reseller'))->where('purpose', '!=', 'partner')
                ->where('created_at', '>=', $p->first_followup_at)->sum('total');
            if ((float) $p->revenue !== $sum) {
                $p->forceFill(['revenue' => $sum])->save();
            }
        });
    }

    // ---------------------------------------------------------------- messages

    /**
     * Template variables for a person. $template is a template key (its guide link, and whether {{business}} falls
     * back to the first name); offer templates also get the coupon in their {{payment_link}}.
     *
     * @return array<string, string>
     */
    public static function vars(FollowupPerson $p, ?string $template = null, bool $sample = false): array
    {
        $app = rtrim(AdminAlerts::absolute('/'), '/');
        $def = $template ? (Stages::defaults()[$template] ?? null) : null;
        $guide = $def['guide'] ?? null;
        $first = trim((string) Str::of((string) $p->name)->before(' ')) ?: 'there';
        $coupon = trim((string) Settings::get('followups.winback_coupon'));
        $coupon = $coupon && Coupon::where('code', $coupon)->where('is_active', true)->whereNull('reseller_id')->exists() ? $coupon : '';
        $ws = $p->workspace_id ? Workspace::withoutGlobalScopes()->find($p->workspace_id) : null;
        $offer = $sample ? Offer::sampleVars() : Offer::vars();
        $usesOffer = $template && (Stages::templates()[$template]['needs_offer'] ?? false);

        return [
            'name' => $first, 'business' => $p->business ?: (! empty($def['name_fallback']) ? $first : 'your business'),
            'trial_days_left' => (string) ($p->trial_days_left ?? ''), 'renewal_date' => $ws?->plan_expires_at?->setTimezone(self::tz())->format('j M Y') ?? '',
            'signup_link' => $app.'/register', 'login_link' => $app.'/login', 'pricing_link' => 'https://msgcrm.in/pricing',
            'payment_link' => self::checkoutLink($app, $ws, $usesOffer && $offer['coupon_code'] !== '' ? $offer['coupon_code'] : null), 'renew_link' => $app.'/billing',
            'guide_link' => $guide ? $app.$guide : $app.'/docs', 'coupon_line' => $coupon ? "\nUse code {$coupon} at checkout for a welcome-back discount." : '',
            'connect_link' => $app.'/docs/connect-qr', 'campaign_guide' => $app.'/docs/campaigns', 'flow_guide' => $app.'/docs/flow-builder',
            ...$offer,
        ];
    }

    /**
     * {{payment_link}}: the billing page with the person's workspace and plan picked, so checkout opens straight away
     * (their current plan when it can be bought (and, with a coupon, the coupon covers it), else the coupon's first
     * plan). The coupon is only pre-filled: checkout validates it again.
     */
    public static function checkoutLink(string $app, ?Workspace $ws, ?string $coupon = null): string
    {
        if (! $ws) {
            return $app.'/billing'.($coupon ? '?coupon='.rawurlencode($coupon) : '');
        }
        $buyable = Pricing::plans($ws)->filter(fn ($pl) => (float) $pl->price > 0)->pluck('id')->map(fn ($id) => (int) $id);
        $couponPlans = $coupon ? collect(Coupon::whereNull('reseller_id')->where('code', $coupon)->value('plan_ids') ?? [])->map(fn ($id) => (int) $id) : collect();
        $covered = fn (int $id) => $couponPlans->isEmpty() || $couponPlans->contains($id);
        $plan = $ws->plan_id && $buyable->contains((int) $ws->plan_id) && $covered((int) $ws->plan_id) ? (int) $ws->plan_id
            : ($couponPlans->first(fn ($id) => $buyable->contains($id)) ?? null);

        return $app.'/billing?'.http_build_query(array_filter(['ws' => $ws->id, 'plan' => $plan, 'coupon' => $coupon]));
    }

    /**
     * Render a template for a person. Refuses a template that needs the Current offer while it is off or expired
     * (never sends an empty code); $sample previews use placeholder offer values instead.
     *
     * @return array{subject: string, whatsapp: string, email: string}
     */
    public static function render(FollowupPerson $p, string $template, ?array $override = null, bool $sample = false): array
    {
        $t = $override ?? (Stages::templates()[$template] ?? throw new InvalidArgumentException('Unknown template'));
        if (! $sample && Offer::uses((string) ($t['whatsapp'] ?? ''), (string) ($t['subject'] ?? ''), (string) ($t['email'] ?? '')) && ($why = Offer::problem())) {
            throw new InvalidArgumentException(__('This template uses the current offer and is disabled: :why', ['why' => $why]));
        }
        $vars = self::vars($p, $template, $sample);

        return ['subject' => Stages::render((string) ($t['subject'] ?? ''), $vars), 'whatsapp' => Stages::render((string) ($t['whatsapp'] ?? ''), $vars), 'email' => Stages::render((string) ($t['email'] ?? ''), $vars)];
    }

    /** The same template already queued or sent to this person within $hours (any channel): the duplicate guard. */
    public static function recentlySent(FollowupPerson $p, string $template, int $hours = 24): ?FollowupMessage
    {
        return FollowupMessage::where('followup_person_id', $p->id)->whereNotIn('status', ['cancelled', 'failed'])->where('created_at', '>=', now()->subHours($hours))
            ->where(fn ($q) => $q->where('template', $template)->orWhere(fn ($q) => $q->whereNull('template')->where('stage', $template)))
            ->latest('id')->first();
    }

    /** Which channel can reach this person (WhatsApp only for opted-in people when $strict). */
    public static function channelFor(FollowupPerson $p, string $wanted, bool $strict): ?string
    {
        if ($wanted === 'whatsapp' && $p->phone && ($strict ? $p->optin === 'in' : $p->optin !== 'out')) {
            return 'whatsapp';
        }

        return $p->email ? 'email' : null;
    }

    /**
     * Queue one follow-up. Manual sends ($by set, no rule, not bulk) may use WhatsApp for anyone not opted out
     * (the page asks the admin to confirm they agreed); automatic and bulk sends use WhatsApp for opted-in people only.
     */
    public static function queue(FollowupPerson $p, string $channel, string $template, string $body, ?string $subject = null, ?User $by = null, ?string $ruleId = null, bool $bulk = false): FollowupMessage
    {
        $t = Stages::templates()[$template] ?? throw new InvalidArgumentException('Unknown template');
        if ($t['blocked']) {
            throw new InvalidArgumentException(__('This template uses the current offer and is disabled: :why', ['why' => $t['blocked']]));
        }
        $to = $channel === 'whatsapp' ? $p->phone : $p->email;
        if (! in_array($channel, ['whatsapp', 'email'], true) || ! $to) {
            throw new InvalidArgumentException('No '.$channel.' address for this person.');
        }
        if ($channel === 'whatsapp' && ($p->optin === 'out' || (($ruleId || $bulk) && $p->optin !== 'in'))) {
            throw new InvalidArgumentException('This person has not opted in to WhatsApp.');
        }
        if ($channel === 'whatsapp' && PlatformWhatsApp::isSenderPhone($to)) {
            throw new InvalidArgumentException('That is the sending number itself.');
        }

        $m = FollowupMessage::create(['followup_person_id' => $p->id, 'channel' => $channel, 'stage' => Stages::stageFor($template, $p), 'template' => $template, 'rule_id' => $ruleId, 'bulk' => $bulk,
            'subject' => $channel === 'email' ? Str::limit((string) $subject, 195, '') : null, 'body' => $body, 'to' => $to, 'status' => 'queued', 'sent_by' => $by?->id]);
        if (! $ruleId && ! $bulk) {
            ProcessFollowups::dispatch()->afterCommit();
        }

        return $m;
    }

    /**
     * Bulk "Send to all N": each person gets the template suggested for them (or $template, only to people it applies to:
     * their stage, its condition, and the Current offer for offer templates); WhatsApp for opted-in people (throttled
     * queue, daily cap, sending window), e-mail for everyone else. $confirm must equal the count shown to the admin.
     *
     * @param  Collection<int, FollowupPerson>  $people
     * @return array{whatsapp: int, email: int, skipped: int}
     */
    public static function bulk(Collection $people, ?string $template, int $confirm, User $by): array
    {
        if ($confirm !== $people->count()) {
            throw new InvalidArgumentException('The list changed: '.$people->count().' people now match. Check and confirm again.');
        }
        $tpl = Stages::templates();
        $n = ['whatsapp' => 0, 'email' => 0, 'skipped' => 0];
        foreach ($people as $p) {
            $s = $template ?: Stages::suggest($p, $tpl);
            $channel = self::channelFor($p, 'whatsapp', true);
            if (! $s || ! isset($tpl[$s]) || ! Stages::applies($tpl[$s], $p) || ! $channel || ! $p->contactable() || self::recentlySent($p, $s)) {
                $n['skipped']++;

                continue;
            }
            $r = self::render($p, $s);
            self::queue($p, $channel, $s, $channel === 'whatsapp' ? $r['whatsapp'] : $r['email'], $r['subject'], $by, null, true);
            $n[$channel]++;
        }

        return $n;
    }

    /** Mark people done when stage automation should stop; cancel what is still queued for them. */
    public static function stopAuto(FollowupPerson $p, string $reason): void
    {
        $p->forceFill(['auto_stopped_at' => $p->auto_stopped_at ?? now(), 'auto_stop_reason' => $p->auto_stop_reason ?? $reason])->save();
        $p->messages()->where('status', 'queued')->where(fn ($q) => $q->whereNotNull('rule_id')->orWhere('bulk', true))->update(['status' => 'cancelled', 'error' => 'Stopped: '.$reason]);
    }

    /** An incoming WhatsApp message on the Platform WhatsApp number (or its fallback): a reply to a follow-up stops automation and raises an admin alert. */
    public static function inbound(WaNumber $number, Message $m): void
    {
        try {
            // Runs for every incoming message on the platform: compare ids from the cached settings first.
            if ($m->direction !== 'in' || ! in_array($number->id, [PlatformWhatsApp::mainId(), PlatformWhatsApp::fallbackId()], true) || $number->id === 0) {
                return;
            }
            $keywords = array_filter(array_map(fn ($k) => mb_strtoupper(trim((string) $k)), (array) Settings::get('whatsapp.opt_out_keywords', ['STOP', 'UNSUBSCRIBE'])));
            if ($m->remote_phone && in_array(mb_strtoupper(trim((string) $m->body)), $keywords, true)) {
                Journey::stopWhatsApp((string) $m->remote_phone); // STOP / UNSUBSCRIBE: no more journey WhatsApp (e-mail continues)
            }
            // A reply to a follow-up, or to a customer-journey WhatsApp ("Reply here if you get stuck").
            $p = FollowupPerson::where('phone', $m->remote_phone)->where(fn ($q) => $q->whereNotNull('last_contacted_at')
                ->orWhereHas('messages', fn ($q) => $q->whereNotNull('journey_step')->where('channel', 'whatsapp')->whereNotNull('sent_at')))->first();
            $lastOut = $p ? collect([$p->last_contacted_at, $p->messages()->whereNotNull('journey_step')->where('channel', 'whatsapp')->max('sent_at')])->filter()->map(fn ($t) => now()->parse($t))->max() : null;
            if (! $p || ! $lastOut || ($p->replied_at && $p->replied_at->gte($lastOut))) {
                return;
            }
            $p->forceFill(['replied_at' => now(), 'optin' => $p->optin_manual === 'out' ? 'out' : 'in'])->save();
            self::stopAuto($p, 'replied');
            AdminAlerts::fire('followup_reply', ['name' => $p->name, 'business' => $p->business, 'text' => Str::limit((string) $m->body, 300)],
                [['Name', $p->name], ['Business', $p->business], ['WhatsApp', AdminAlerts::prettyPhone($p->phone)], ['E-mail', $p->email], ['Stages', collect($p->stageKeys())->map(fn ($s) => Stages::all()[$s]['label'] ?? $s)->implode(', ')],
                    ['Reply', Str::limit((string) $m->body, 1000)], ['Follow-ups sent', $p->sent_count]],
                '/admin/followups?person='.$p->id, ['tag' => 'followup-reply-'.$p->id]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    // ---------------------------------------------------------------- summaries

    /** @return array<string, int> "Needs attention" counts for the dashboard card and the daily summary. */
    public static function attention(): array
    {
        $open = FollowupPerson::whereNull('done_at')->get(['stages', 'trial_days_left', 'last_contacted_at', 'snoozed_until']);
        $has = fn (string $s) => $open->filter(fn ($p) => in_array($s, (array) $p->stages, true));

        return [
            'trials_ending' => $has('trial_active')->filter(fn ($p) => $p->trial_days_left !== null && $p->trial_days_left <= 2)->count(),
            'not_connected' => $has('wa_not_connected')->count(),
            'trial_ended' => $has('trial_ended')->count(),
            'payment_pending' => $has('payment_pending')->count(),
            'renewal_due' => $has('renewal_due')->count(),
            'leads_uncontacted' => $has('lead_new')->whereNull('last_contacted_at')->count(),
            'due_today' => self::dueToday()->count(),
        ];
    }

    /** Contactable people with a templated stage who have not been contacted in 3 days. @return Collection<int, FollowupPerson> */
    public static function dueToday(): Collection
    {
        return FollowupPerson::whereNull('done_at')->where(fn ($q) => $q->whereNull('snoozed_until')->orWhere('snoozed_until', '<=', now()))
            ->where(fn ($q) => $q->whereNull('last_contacted_at')->orWhere('last_contacted_at', '<', now()->subDays(3)))
            ->orderBy('first_seen_at')->get()
            ->filter(fn (FollowupPerson $p) => array_intersect($p->stageKeys(), Stages::TEMPLATED) !== [] && ($p->email || ($p->phone && $p->optin !== 'out')))->values();
    }

    /** Daily 9:30 IST e-mail: who needs a follow-up today. */
    public static function digest(): int
    {
        self::sync();
        $due = self::dueToday();
        if ($due->isEmpty()) {
            return 0;
        }
        $labels = Stages::all();
        $a = self::attention();
        $fields = [
            ['Trials ending in 2 days', $a['trials_ending']], ['Never connected WhatsApp', $a['not_connected']], ['Trial ended, no plan', $a['trial_ended']],
            ['Payment pending / failed', $a['payment_pending']], ['Renewal due', $a['renewal_due']], ['New leads not contacted', $a['leads_uncontacted']],
            ...$due->take(25)->map(fn (FollowupPerson $p) => [Str::limit(($p->name ?: $p->email).($p->business ? ' · '.$p->business : ''), 60),
                collect($p->stageKeys())->map(fn ($s) => $labels[$s]['label'] ?? $s)->implode(', ').' · '.($p->last_contacted_at ? 'last contacted '.Time::admin($p->last_contacted_at, true) : 'never contacted')])->all(),
        ];
        AdminAlerts::fire('followups_digest', ['count' => (string) $due->count(), 'date' => now()->setTimezone(self::tz())->format('j M Y')], $fields, '/admin/followups');

        return $due->count();
    }

    public static function markSent(FollowupMessage $m): void
    {
        if ($m->journey_step) { // journey messages are not follow-ups: no "last contacted", count or tracker credit
            $m->forceFill(['status' => 'sent', 'sent_at' => now(), 'error' => null])->save();

            return;
        }
        DB::transaction(function () use ($m) {
            $m->forceFill(['status' => 'sent', 'sent_at' => now(), 'error' => null])->save();
            $p = $m->person;
            $p->forceFill(['last_contacted_at' => now(), 'sent_count' => $p->sent_count + 1, 'first_followup_at' => $p->first_followup_at ?? now()])->save();
        });
    }
}
