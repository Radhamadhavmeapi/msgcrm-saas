<?php

namespace App\Support\Followups;

use App\Models\FollowupMessage;
use App\Models\FollowupPerson;

/**
 * Stage rules (Follow-ups → Automation, off by default): "when a person enters stage X, wait N hours, send template
 * Y by channel Z; repeat up to M times, D days apart". WhatsApp only to opted-in people (others get e-mail);
 * never to people who are done, snoozed, opted out or whose automation stopped (replied / done). Pre-sale stages
 * disappear once someone pays, so their rules stop by themselves; a queued message is re-checked before it goes.
 */
class FollowupAutomation
{
    public static function run(int $max = 50): int
    {
        $templates = Stages::templates();
        $queued = 0;
        $people = FollowupPerson::whereNull('done_at')->whereNull('auto_stopped_at')
            ->where(fn ($q) => $q->whereNull('snoozed_until')->orWhere('snoozed_until', '<=', now()))
            ->whereDoesntHave('messages', fn ($q) => $q->where('status', 'queued'))->get();

        foreach (Followups::rules() as $rule) {
            $stage = (string) ($rule['stage'] ?? '');
            if (empty($rule['enabled']) || ! ($templates[$stage]['enabled'] ?? false)) {
                continue;
            }
            foreach ($people as $p) {
                if ($queued >= $max || ! in_array($stage, $p->stageKeys(), true) || $p->messages()->where('status', 'queued')->exists()) {
                    continue;
                }
                $since = isset($p->stage_since[$stage]) ? now()->parse($p->stage_since[$stage]) : null;
                if (! $since || $since->addHours(max(0, (int) $rule['wait_hours']))->isFuture()) {
                    continue;
                }
                $done = FollowupMessage::where('followup_person_id', $p->id)->where('rule_id', $rule['id'])->whereNotIn('status', ['cancelled', 'failed'])
                    ->where('created_at', '>=', $since)->orderByDesc('id')->get(['created_at', 'sent_at']);
                if ($done->count() >= 1 + max(0, (int) $rule['repeats'])) {
                    continue;
                }
                $last = $done->first();
                if ($last && ($last->sent_at ?? $last->created_at)->addDays(max(1, (int) $rule['every_days']))->isFuture()) {
                    continue;
                }
                $channel = Followups::channelFor($p, (string) $rule['channel'], true);
                if (! $channel) {
                    continue;
                }
                $r = Followups::render($p, $stage);
                Followups::queue($p, $channel, $stage, $channel === 'whatsapp' ? $r['whatsapp'] : $r['email'], $r['subject'], null, (string) $rule['id']);
                $queued++;
            }
        }

        return $queued;
    }
}
