<?php

namespace App\Support\Crm;

use App\Models\Contact;
use App\Models\Deal;
use App\Models\Message;
use App\Models\Workspace;

/**
 * Lead score 0-100 from configurable rules (Settings -> CRM): replied, replied recently, came via a
 * link/QR/widget, filled a form, open deal value, minus a penalty after a quiet period.
 * hot >= settings.hot, warm >= settings.warm, else cold.
 */
class LeadScore
{
    public static function compute(Contact $c, ?array $rules = null): int
    {
        $r = $rules ?? CrmSettings::get($c->workspace ?? Workspace::find($c->workspace_id), 'score');
        $lastIn = $c->last_incoming_at ?? Message::withoutGlobalScopes()->where('contact_id', $c->id)->where('direction', 'in')->max('created_at');
        $lastIn = $lastIn ? \Illuminate\Support\Carbon::parse($lastIn) : null;
        $score = 0;
        if ($lastIn) {
            $score += (int) $r['replied'];
            $lastIn->gt(now()->subDays(7)) && $score += (int) $r['replied_recent'];
        }
        in_array($c->source, ['link', 'qr', 'widget'], true) && $score += (int) $r['clicked_link'];
        ($c->source === 'form' || $c->opt_in_source === 'form') && $score += (int) $r['form'];
        $open = (float) Deal::withoutGlobalScopes()->where('contact_id', $c->id)->where('status', 'open')->sum('value');
        if ($open > 0 && (int) $r['deal_value_per'] > 0) {
            $score += min((int) $r['deal_value_max'], (int) floor($open / (int) $r['deal_value_per']));
        }
        $quietSince = $lastIn ?? $c->created_at;
        if ($quietSince && (int) $r['recency_days'] > 0 && $quietSince->lt(now()->subDays((int) $r['recency_days']))) {
            $score -= (int) $r['recency_penalty'];
        }

        return max(0, min(100, $score));
    }

    public static function recalc(Contact $c): int
    {
        $score = self::compute($c);
        if ($score !== (int) $c->score) {
            $c->forceFill(['score' => $score])->saveQuietly();
        }

        return $score;
    }

    public static function label(int $score, array $rules): string
    {
        return $score >= (int) $rules['hot'] ? 'hot' : ($score >= (int) $rules['warm'] ? 'warm' : 'cold');
    }
}
