<?php

namespace App\Jobs;

use App\Models\Contact;
use App\Models\GroupModerationLog;
use App\Models\KeywordRule;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\WaGroup;
use App\Models\Workspace;
use App\Services\WhatsAppEngine;
use App\Support\Groups\GroupStats;
use App\Support\Messaging\OutboundPayload;
use App\Support\Messaging\TemplateRenderer;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

/**
 * A message in a watched group: moderation first (links, spam words; group admins are exempt),
 * then keyword auto-replies when the group opted in.
 */
class HandleGroupMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** @param array<string, mixed> $p */
    public function __construct(public int $workspaceId, public int $groupId, public array $p) {}

    public function handle(CurrentWorkspace $current, WhatsAppEngine $engine): void
    {
        $ws = Workspace::find($this->workspaceId);
        if (! $ws) {
            return;
        }
        $current->runAs($ws, function () use ($engine) {
            $group = WaGroup::with('number')->find($this->groupId);
            if (! $group || ! $group->number || $group->number->status !== 'connected') {
                return;
            }
            $text = trim((string) ($this->p['body'] ?? ''));
            $phone = $this->p['from'] ?? null;
            $jid = (string) ($this->p['participant_jid'] ?? '');
            if ($phone === $group->number->phone) {
                return; // our own number
            }

            if ($group->moderates() && $jid !== '' && $text !== '' && ! $this->isAdmin($group, $engine, $phone, $jid)) {
                if ($this->moderate($group, $engine, $text, $phone, $jid)) {
                    return; // removed / deleted: no auto-reply
                }
            }
            if ($group->auto_reply && $text !== '') {
                $this->autoReply($group, $engine, $text, $phone);
            }
        });
    }

    private function isAdmin(WaGroup $group, WhatsAppEngine $engine, ?string $phone, string $jid): bool
    {
        if (! $group->admins_synced_at || $group->admins_synced_at->lt(now()->subMinutes(30))) {
            self::syncAdmins($group, $engine);
        }

        return $group->isGroupAdmin($phone, $jid);
    }

    /** Refresh the admin list from WhatsApp. */
    public static function syncAdmins(WaGroup $group, WhatsAppEngine $engine): void
    {
        try {
            $members = $engine->group($group->number, $group->jid)['participants'] ?? [];
            $admins = collect($members)->filter(fn ($m) => ! empty($m['admin']))->flatMap(fn ($m) => array_filter([$m['phone'] ?? null, isset($m['jid']) ? preg_replace('/:\d+@/', '@', $m['jid']) : null]))->unique()->values()->all();
            $group->forceFill(['admins' => $admins, 'admins_synced_at' => now(), 'size' => count($members) ?: $group->size])->save();
        } catch (Throwable) {
            // keep the old list
        }
    }

    /** @return bool true when the message was deleted / the member removed */
    private function moderate(WaGroup $group, WhatsAppEngine $engine, string $text, ?string $phone, string $jid): bool
    {
        $m = $group->moderation ?? [];
        $reason = null;
        if (! empty($m['links']) && self::hasBlockedLink($text, (array) ($m['allow_domains'] ?? []))) {
            $reason = 'link';
        } elseif (! empty($m['spam']) && self::hasSpam($text, (array) ($m['spam_keywords'] ?? []))) {
            $reason = 'spam';
        }
        if (! $reason) {
            return false;
        }

        $log = fn (string $action) => GroupModerationLog::create(['wa_group_id' => $group->id, 'phone' => $phone, 'member_jid' => mb_substr($jid, 0, 64), 'name' => mb_substr((string) ($this->p['push_name'] ?? ''), 0, 100) ?: null,
            'reason' => $reason, 'action' => $action, 'excerpt' => Str::limit($text, 190)]);

        try {
            $engine->deleteGroupMessage($group->number, $group->jid, (string) $this->p['wa_message_id'], $jid);
            $log('deleted');
        } catch (Throwable) {
            $log('failed');
        }
        GroupStats::bump($group, ['moderated' => 1]);

        if ($reason !== 'spam') {
            return true;
        }

        // Spam: warn, then remove after max_warnings (counted over 30 days).
        $max = max(1, min(5, (int) ($m['max_warnings'] ?? 1)));
        $warnings = GroupModerationLog::where('wa_group_id', $group->id)->where('member_jid', mb_substr($jid, 0, 64))->where('action', 'warned')->where('created_at', '>=', now()->subDays(30))->count();
        if ($warnings < $max) {
            $tag = '@'.preg_replace('/[:@].*$/', '', $jid);
            $text = str_replace(['{{member}}', '{{count}}', '{{max}}', '{{reason}}'], [$tag, (string) ($warnings + 1), (string) $max, __('spam')], (string) (($m['warn_text'] ?? null) ?: WaGroup::DEFAULT_WARNING));
            rescue(fn () => $engine->sendToGroup($group->number, $group->jid, OutboundPayload::text($text), [$jid]), null, false);
            $log('warned');
        } else {
            try {
                $engine->groupParticipants($group->number, $group->jid, 'remove', [], [$jid]);
                $log('removed');
            } catch (Throwable) {
                $log('failed');
            }
        }

        return true;
    }

    /** @param list<string> $allow */
    public static function hasBlockedLink(string $text, array $allow): bool
    {
        preg_match_all('~(?:https?://)?(?:www\.)?((?:[a-z0-9-]+\.)+[a-z]{2,})(?=[/\s?#:]|$)~i', $text, $m);
        $allow = array_filter(array_map(fn ($d) => strtolower(trim(preg_replace('~^(https?://)?(www\.)?~i', '', (string) $d), " /\t")), $allow));
        foreach (array_unique(array_map('strtolower', $m[1])) as $domain) {
            // Skip things that look like decimals / file names ("3.5", "photo.jpg").
            if (preg_match('/\.(jpg|jpeg|png|gif|pdf|txt)$/', $domain)) {
                continue;
            }
            $ok = collect($allow)->contains(fn ($a) => $domain === $a || str_ends_with($domain, '.'.$a));
            if (! $ok) {
                return true;
            }
        }

        return false;
    }

    /** @param list<string> $keywords */
    public static function hasSpam(string $text, array $keywords): bool
    {
        $t = mb_strtolower($text);
        foreach ($keywords as $k) {
            $k = mb_strtolower(trim((string) $k));
            if ($k !== '' && preg_match('/(^|[^\p{L}\p{N}])'.preg_quote($k, '/').'($|[^\p{L}\p{N}])/u', $t)) {
                return true;
            }
        }

        return false;
    }

    private function autoReply(WaGroup $group, WhatsAppEngine $engine, string $text, ?string $phone): void
    {
        foreach (KeywordRule::where('is_active', true)->orderByDesc('priority')->orderBy('id')->get() as $rule) {
            if (! $rule->matches($text, $group->wa_number_id) || $rule->reply_type === 'none') {
                continue;
            }
            // At most one reply per rule per group every 5 minutes (or the rule's own cooldown).
            if (! Cache::add("group-rule:{$group->id}:{$rule->id}", 1, max(5, (int) $rule->cooldown_minutes) * 60)) {
                return;
            }
            $contact = $phone ? Contact::where('phone', $phone)->first() : null;
            $tpl = $rule->reply_type === 'template' && $rule->template_id ? MessageTemplate::with('media')->find($rule->template_id) : null;
            $payload = $tpl ? OutboundPayload::fromTemplate($tpl, $contact) : (filled($rule->reply_text) ? OutboundPayload::text((string) $rule->reply_text, $contact) : null);
            if ($payload) {
                $id = rescue(fn () => $engine->sendToGroup($group->number, $group->jid, $payload), null, false);
                KeywordRule::whereKey($rule->id)->update(['hits' => $rule->hits + 1, 'last_hit_at' => now()]);
                $id && Message::create(['wa_number_id' => $group->wa_number_id, 'direction' => 'out', 'type' => $payload['type'], 'body' => mb_substr(OutboundPayload::summary($payload), 0, 4096), 'wa_message_id' => $id,
                    'remote_phone' => mb_substr(preg_replace('/\D/', '', $group->jid), 0, 20), 'status' => 'sent', 'source' => 'group', 'sent_at' => now()]);
            }

            return;
        }
    }
}
