<?php

namespace App\Support\Followups;

use App\Models\FollowupMessage;
use App\Models\FollowupPerson;
use App\Models\MarketingLead;
use App\Models\User;
use Carbon\CarbonImmutable;

/** Follow-ups → Tracker: funnel (leads → sign-ups → connected → trial → paid), follow-ups sent, replies, conversion, revenue. */
class FollowupTracker
{
    /** @return array<string, mixed> */
    public static function build(?string $from, ?string $to, string $source = 'all'): array
    {
        $tz = Followups::tz();
        $start = rescue(fn () => CarbonImmutable::parse((string) $from, $tz)->startOfDay(), null, false) ?? CarbonImmutable::now($tz)->subDays(29)->startOfDay();
        $end = rescue(fn () => CarbonImmutable::parse((string) $to, $tz)->endOfDay(), null, false) ?? CarbonImmutable::now($tz)->endOfDay();
        $source = in_array($source, ['all', 'ad', 'organic', 'direct'], true) ? $source : 'all';
        $range = [$start->utc(), $end->utc()];

        $isAd = fn (MarketingLead $l) => $l->ad_name || $l->fbclid || in_array(mb_strtolower((string) $l->utm_source), ['meta', 'facebook', 'fb', 'instagram', 'ig'], true);
        $leads = MarketingLead::where('status', 'qualified')->where('is_test', false)->whereNull('reseller_id')->whereBetween('created_at', $range)->get()
            ->reject(fn ($l) => str_starts_with(mb_strtoupper(trim((string) $l->name)), 'TEST'))
            ->filter(fn ($l) => match ($source) {
                'ad' => $isAd($l), 'organic' => ! $isAd($l), 'direct' => false, default => true
            });
        $people = FollowupPerson::where('kind', 'user')->whereBetween('signed_up_at', $range)->when($source !== 'all', fn ($q) => $q->where('source', $source))->get();
        $has = fn ($p, array $stages) => array_intersect($stages, $p->stageKeys()) !== [];
        $connected = $people->reject(fn ($p) => $has($p, ['wa_not_connected']));
        $trial = $people->filter(fn ($p) => $has($p, ['trial_active', 'trial_ended']) || $p->paid_at);
        $paid = $people->filter(fn ($p) => $p->paid_at);

        $sent = FollowupMessage::whereIn('status', ['sent', 'delivered', 'read'])->whereBetween('sent_at', $range)
            ->when($source !== 'all', fn ($q) => $q->whereHas('person', fn ($p) => $p->where('source', $source)));
        $followed = FollowupPerson::whereBetween('first_followup_at', $range)->when($source !== 'all', fn ($q) => $q->where('source', $source))->get();
        $converted = $followed->filter(fn ($p) => $p->paid_at && $p->paid_at->gte($p->first_followup_at) || (float) $p->revenue > 0);

        return [
            'from' => $start->toDateString(), 'to' => $end->toDateString(), 'source' => $source,
            'funnel' => [
                ['key' => 'leads', 'label' => 'Leads', 'value' => $leads->count()],
                ['key' => 'signups', 'label' => 'Sign-ups', 'value' => $people->count()],
                ['key' => 'connected', 'label' => 'Connected WhatsApp', 'value' => $connected->count()],
                ['key' => 'trial', 'label' => 'Started trial', 'value' => $trial->count()],
                ['key' => 'paid', 'label' => 'Paid', 'value' => $paid->count()],
            ],
            'partner_referred' => User::where('is_super_admin', false)->whereBetween('created_at', $range)
                ->where(fn ($q) => $q->whereNotNull('referred_by_reseller_id')->orWhereNotNull('reseller_id'))->count(),
            'sent' => ['whatsapp' => (clone $sent)->where('channel', 'whatsapp')->count(), 'email' => (clone $sent)->where('channel', 'email')->count()],
            'replies' => FollowupPerson::whereBetween('replied_at', $range)->when($source !== 'all', fn ($q) => $q->where('source', $source))->count(),
            'followed_up' => $followed->count(),
            'converted' => $converted->count(),
            'conversion_pct' => $followed->count() ? round($converted->count() * 100 / $followed->count(), 1) : null,
            'revenue' => round((float) $followed->sum('revenue'), 2),
        ];
    }
}
