<?php

namespace App\Jobs;

use App\Models\Message;
use App\Models\WaGroup;
use App\Models\Workspace;
use App\Services\WhatsAppEngine;
use App\Support\Messaging\OutboundPayload;
use App\Support\Messaging\TemplateRenderer;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/** Greets the members who joined in the last few seconds, @mentioning them. */
class SendGroupWelcome implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $groupId) {}

    public function handle(CurrentWorkspace $current, WhatsAppEngine $engine): void
    {
        $group = WaGroup::withoutGlobalScopes()->find($this->groupId);
        $key = "group-welcome:{$this->groupId}";
        $members = collect(Cache::pull($key, []))->unique('jid')->take(20)->values();
        if (! $group || ! $group->welcome_enabled || $members->isEmpty()) {
            return;
        }

        $current->runAs(Workspace::findOrFail($group->workspace_id), function () use ($group, $members, $engine) {
            $number = $group->number;
            if (! $number || $number->status !== 'connected') {
                return;
            }
            // WhatsApp shows "@<number>" as a mention when the JID is passed alongside.
            $tags = $members->map(fn ($m) => '@'.preg_replace('/[:@].*$/', '', (string) $m['jid']))->join(', ');
            $text = TemplateRenderer::render(str_replace(['{{members}}', '{{member}}'], $tags, (string) ($group->welcome_text ?: WaGroup::DEFAULT_WELCOME)), ['group' => (string) $group->subject, 'count' => (string) $members->count()]);
            $id = rescue(fn () => $engine->sendToGroup($number, $group->jid, OutboundPayload::text($text), $members->pluck('jid')->all()), null);
            if ($id) {
                Message::create(['wa_number_id' => $number->id, 'direction' => 'out', 'type' => 'text', 'body' => mb_substr($text, 0, 4096), 'wa_message_id' => $id,
                    'remote_phone' => mb_substr(preg_replace('/\D/', '', $group->jid), 0, 20), 'status' => 'sent', 'source' => 'group', 'sent_at' => now()]);
            }
        });
    }
}
