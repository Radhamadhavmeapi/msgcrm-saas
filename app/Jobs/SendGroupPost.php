<?php

namespace App\Jobs;

use App\Models\GroupPost;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\WaNumber;
use App\Models\Workspace;
use App\Services\EngineException;
use App\Services\WhatsAppEngine;
use App\Support\Messaging\AttachmentError;
use App\Support\Messaging\OutboundPayload;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;

/**
 * Posts to one group, then schedules itself for the next with a 15-45 s gap. Spintax is rendered
 * separately for every group so identical text is not blasted everywhere.
 */
class SendGroupPost implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public function __construct(public int $postId) {}

    public function handle(CurrentWorkspace $current, WhatsAppEngine $engine): void
    {
        $lock = Cache::lock('group-post:'.$this->postId, 60);
        if (! $lock->get()) {
            return;
        }

        try {
            $post = GroupPost::withoutGlobalScopes()->find($this->postId);
            if (! $post || ! in_array($post->status, ['scheduled', 'sending'], true)) {
                return;
            }

            $more = $current->runAs(Workspace::findOrFail($post->workspace_id), fn () => $this->step($post, $engine));
        } finally {
            $lock->release();
        }

        if ($more && config('queue.default') !== 'sync') {
            $post = GroupPost::withoutGlobalScopes()->find($this->postId);
            $min = max(5, (int) ($post->delay_min ?? 15));
            self::dispatch($this->postId)->delay(now()->addSeconds(random_int($min, max($min, (int) ($post->delay_max ?? 45)))));
        } elseif ($more) {
            self::dispatchSync($this->postId);
        }
    }

    private function step(GroupPost $post, WhatsAppEngine $engine): bool
    {
        $jids = array_values($post->group_jids ?? []);
        $i = $post->cursor;
        $number = WaNumber::find($post->wa_number_id);

        if ($i >= count($jids)) {
            $this->finish($post);

            return false;
        }

        $jid = $jids[$i];
        $results = $post->results ?? [];

        // Group posting cap reached: pause and continue tomorrow morning from the same group.
        if ($number && $number->group_daily_cap && Message::where('wa_number_id', $number->id)->where('source', 'group')->where('direction', 'out')->where('created_at', '>=', now()->startOfDay())->count() >= $number->group_daily_cap) {
            $tz = Workspace::find($post->workspace_id)?->timezone ?? 'Asia/Kolkata';
            $post->forceFill(['status' => 'scheduled', 'scheduled_at' => now()->setTimezone($tz)->addDay()->setTime(9, random_int(0, 30))->utc()])->save();

            return false;
        }

        if (! $number || $number->status !== 'connected') {
            $results[$jid] = 'number_not_connected';
        } elseif ($number->daily_cap && Message::where('wa_number_id', $number->id)->where('direction', 'out')->where('created_at', '>=', now()->startOfDay())->count() >= $number->daily_cap) {
            $results[$jid] = 'daily_cap_reached';
        } else {
            try {
                $tpl = $post->template_id ? MessageTemplate::withTrashed()->with('media')->find($post->template_id) : null;
                $payload = $tpl ? OutboundPayload::fromTemplate($tpl, null, [], ['number' => $number]) : OutboundPayload::text((string) $post->text, null, OutboundPayload::required($post->media_id ? (int) $post->media_id : null), ['number' => $number]);
                $waId = $engine->sendToGroup($number, $jid, $payload);
                Message::create(['wa_number_id' => $number->id, 'direction' => 'out', 'type' => $payload['type'], 'body' => mb_substr(OutboundPayload::summary($payload), 0, 4096), 'media_id' => OutboundPayload::mediaId($payload), 'wa_message_id' => $waId,
                    'remote_phone' => mb_substr(preg_replace('/\D/', '', $jid), 0, 20), 'status' => 'sent', 'source' => 'group', 'sent_at' => now()]);
                $results[$jid] = 'sent';
            } catch (AttachmentError $e) {
                $results[$jid] = mb_substr($e->getMessage(), 0, 120); // never the text alone
            } catch (EngineException $e) {
                $results[$jid] = mb_substr($e->getMessage(), 0, 60);
            }
        }

        $post->forceFill(['status' => 'sending', 'cursor' => $i + 1, 'results' => $results])->save();

        if ($i + 1 >= count($jids)) {
            $this->finish($post);

            return false;
        }

        return true;
    }

    private function finish(GroupPost $post): void
    {
        $next = match ($post->repeat) {
            'daily' => $post->scheduled_at?->copy()->addDay(),
            'weekly' => $post->scheduled_at?->copy()->addWeek(),
            default => null,
        };
        while ($next && $next->isPast()) {
            $next = $post->repeat === 'daily' ? $next->addDay() : $next->addWeek();
        }

        $post->forceFill($next
            ? ['status' => 'scheduled', 'scheduled_at' => $next, 'cursor' => 0, 'runs' => $post->runs + 1]
            : ['status' => 'done', 'runs' => $post->runs + 1])->save();
    }
}
