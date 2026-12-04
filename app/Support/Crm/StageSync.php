<?php

namespace App\Support\Crm;

use App\Models\Contact;
use App\Models\Deal;
use App\Models\LifecycleStage;
use App\Models\Workspace;
use App\Support\Audit;

/**
 * Keeps a person's contact stage (Lead → Prospect → Customer) in step with their deals. Each rule can be switched
 * off in Settings → Pipelines (crm_settings.stage_sync); all are on by default.
 *
 *  - A deal is created (or reopened) for someone with no stage or "Lead"        → "Prospect".
 *  - A deal is won                                                             → "Customer".
 *  - All of their deals are lost, none open, and they are "Prospect"           → back to "Lead"
 *    (never demotes a Customer); optionally "Inactive" N days after the last loss (crm:tick, once a day).
 *
 * Stages are found by name in the deal's workspace; a missing stage just skips the rule. A change made here sets
 * contacts.stage_auto (the small "auto" icon); any manual change clears it (Contact::saving). Every change is written
 * to the contact's audit log ("contact.stage_changed" with auto = true), the same as a manual change.
 */
class StageSync
{
    public static function dealOpened(Deal $deal): void
    {
        $contact = self::contactFor($deal, 'prospect_on_deal');
        if (! $contact) {
            return;
        }
        $current = self::currentName($contact);
        if ($current === null || $current === 'lead') {
            self::set($contact, 'Prospect', 'deal_opened', $deal);
        }
    }

    /** After a deal is won or lost. */
    public static function dealClosed(Deal $deal): void
    {
        if ($deal->status === 'won') {
            ($contact = self::contactFor($deal, 'customer_on_won')) && self::currentName($contact) !== 'customer' && self::set($contact, 'Customer', 'deal_won', $deal);

            return;
        }
        if ($deal->status !== 'lost' || ! ($contact = self::contactFor($deal, 'lead_on_all_lost'))) {
            return;
        }
        $deals = Deal::withoutGlobalScopes()->where('workspace_id', $deal->workspace_id)->where('contact_id', $contact->id)->whereNull('deleted_at')->pluck('status');
        if ($deals->isNotEmpty() && $deals->every(fn ($s) => $s === 'lost') && self::currentName($contact) === 'prospect') {
            self::set($contact, 'Lead', 'all_deals_lost', $deal);
        }
    }

    /** Optional "Inactive after N days" (crm:tick, daily): Leads set by the rules whose deals were all lost N+ days ago. */
    public static function sweepInactive(Workspace $ws): int
    {
        $s = self::settings($ws);
        $days = (int) ($s['inactive_days'] ?? 0);
        if (! $s['enabled'] || ! $s['lead_on_all_lost'] || $days < 1) {
            return 0;
        }
        $lead = self::stage($ws->id, 'Lead');
        if (! $lead || ! self::stage($ws->id, 'Inactive')) {
            return 0;
        }
        $n = 0;
        Contact::withoutGlobalScopes()->where('workspace_id', $ws->id)->where('lifecycle_stage_id', $lead->id)->where('stage_auto', true)
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('deals')->whereColumn('deals.contact_id', 'contacts.id')->whereNull('deals.deleted_at'))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('deals')->whereColumn('deals.contact_id', 'contacts.id')->whereNull('deals.deleted_at')
                ->where(fn ($w) => $w->where('status', '!=', 'lost')->orWhere('closed_at', '>', now()->subDays($days))))
            ->limit(500)->get()
            ->each(function (Contact $c) use (&$n) {
                self::set($c, 'Inactive', 'inactive_after_loss', null);
                $n++;
            });

        return $n;
    }

    /** @return array{enabled: bool, prospect_on_deal: bool, customer_on_won: bool, lead_on_all_lost: bool, inactive_days: int} */
    public static function settings(Workspace $ws): array
    {
        return [...CrmSettings::DEFAULTS['stage_sync'], ...(array) CrmSettings::get($ws, 'stage_sync')];
    }

    private static function contactFor(Deal $deal, string $rule): ?Contact
    {
        if (! $deal->contact_id || ! ($ws = $deal->workspace ?? Workspace::find($deal->workspace_id))) {
            return null;
        }
        $s = self::settings($ws);
        if (! $s['enabled'] || empty($s[$rule])) {
            return null;
        }

        return Contact::withoutGlobalScopes()->where('workspace_id', $deal->workspace_id)->find($deal->contact_id);
    }

    /** Lower-case name of the contact's current stage, or null for "No stage". */
    private static function currentName(Contact $c): ?string
    {
        if (! $c->lifecycle_stage_id) {
            return null;
        }
        $name = LifecycleStage::withoutGlobalScopes()->whereKey($c->lifecycle_stage_id)->value('name');

        return $name === null ? null : mb_strtolower(trim($name));
    }

    private static function stage(int $workspaceId, string $name): ?LifecycleStage
    {
        return LifecycleStage::withoutGlobalScopes()->where('workspace_id', $workspaceId)->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->orderBy('sort')->first();
    }

    private static function set(Contact $c, string $name, string $rule, ?Deal $deal): bool
    {
        $stage = self::stage($c->workspace_id, $name);
        if (! $stage || $stage->id === $c->lifecycle_stage_id) {
            return false;
        }
        $c->autoStageChange = true;
        $c->forceFill(['lifecycle_stage_id' => $stage->id, 'stage_auto' => true])->save();
        Audit::log('contact.stage_changed', $c, array_filter(['stage_id' => $stage->id, 'stage' => $stage->name, 'auto' => true, 'rule' => $rule, 'deal_id' => $deal?->id]), workspaceId: $c->workspace_id);

        return true;
    }
}
