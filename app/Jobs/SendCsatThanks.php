<?php

namespace App\Jobs;

use App\Models\Conversation;
use App\Support\Crm\CrmSettings;
use App\Support\Messaging\DirectSender;
use App\Support\Messaging\OutboundPayload;
use App\Support\Messaging\SendRefused;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** CSAT: the rating question after a chat is resolved ("ask"), or the thank-you after a rating ("thanks"). */
class SendCsatThanks implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public function __construct(public int $conversationId, public string $what = 'thanks') {}

    public function handle(DirectSender $sender, CurrentWorkspace $current): void
    {
        $c = Conversation::withoutGlobalScopes()->with(['number', 'contact', 'workspace'])->find($this->conversationId);
        if (! $c || ! $c->number || ! $c->workspace || $c->contact?->opted_out_at) {
            return;
        }
        $csat = CrmSettings::get($c->workspace, 'csat');
        $text = $this->what === 'ask' ? $csat['message'] : $csat['thanks'];
        if (! $text) {
            return;
        }
        $current->runAs($c->workspace, function () use ($sender, $c, $text) {
            try {
                $sender->send($c->number, $c->phone, OutboundPayload::text($text, $c->contact), 'csat');
            } catch (SendRefused) {
                // number disconnected / capped: no survey this time
            }
        });
    }
}
