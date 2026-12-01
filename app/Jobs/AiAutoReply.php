<?php

namespace App\Jobs;

use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\NumberAutomation;
use App\Models\WaNumber;
use App\Models\Workspace;
use App\Support\Ai\Ai;
use App\Support\Automation\Automation;
use App\Support\Inbox\Inbox;
use App\Support\Messaging\OutboundPayload;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;
use Throwable;

/** AI answer to one incoming message; below the confidence threshold the chat goes to a human. */
class AiAutoReply implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 90;

    public function __construct(public int $workspaceId, public int $messageId) {}

    public function handle(CurrentWorkspace $current, Ai $ai, Automation $automation): void
    {
        $current->runAs(Workspace::findOrFail($this->workspaceId), function () use ($ai, $automation) {
            $m = Message::find($this->messageId);
            $number = $m ? WaNumber::find($m->wa_number_id) : null;
            $auto = $number ? NumberAutomation::where('wa_number_id', $number->id)->first() : null;

            if (! $m || ! $number || ! $auto?->get('ai_enabled')) {
                return;
            }

            // A newer message arrived: answer that one instead (its own job).
            if (Message::where('wa_number_id', $number->id)->where('remote_phone', $m->remote_phone)->where('direction', 'in')->where('id', '>', $m->id)->exists()) {
                return;
            }

            $contact = Contact::where('phone', $m->remote_phone)->first();
            $history = Message::where('wa_number_id', $number->id)->where('remote_phone', $m->remote_phone)->where('id', '<', $m->id)->latest('id')->limit(10)->get()->reverse()
                ->map(fn (Message $x) => ['role' => $x->direction === 'in' ? 'user' : 'assistant', 'content' => mb_substr((string) ($x->body ?: '['.$x->type.']'), 0, 800)])->values()->all();
            // Providers want alternating turns starting with the customer.
            $history = collect($history)->reduce(function ($carry, $turn) {
                if ($carry && end($carry)['role'] === $turn['role']) {
                    $carry[array_key_last($carry)]['content'] .= "\n".$turn['content'];
                } elseif ($carry || $turn['role'] === 'user') {
                    $carry[] = $turn;
                }

                return $carry;
            }, []);
            if ($history && end($history)['role'] === 'user') {
                array_pop($history);
            }

            try {
                $r = $ai->answer($number->workspace, (string) $m->body, $history, ['name' => $auto->get('ai_name'), 'tone' => $auto->get('ai_tone'), 'language' => $auto->get('ai_language'), 'instructions' => $auto->get('ai_instructions')]);
            } catch (Throwable) {
                $r = ['reply' => null, 'confidence' => 0.0];
            }

            if ($r['reply'] !== null && $r['confidence'] >= (float) $auto->get('ai_threshold')) {
                $automation->reply($number, (string) $m->remote_phone, OutboundPayload::text($r['reply']), 'ai');

                return;
            }

            // Not sure: leave it for the team (once per 6 hours tell the customer).
            if (($c = Conversation::where('wa_number_id', $number->id)->where('phone', $m->remote_phone)->first())) {
                $c->forceFill(['status' => 'open', 'awaiting_since' => $c->awaiting_since ?? now()])->save();
                Inbox::push($c);
            }
            if (filled($auto->get('ai_handoff_text')) && Cache::add("ai:handoff:{$number->id}:{$m->remote_phone}", 1, 6 * 3600)) {
                $automation->reply($number, (string) $m->remote_phone, OutboundPayload::text((string) $auto->get('ai_handoff_text'), $contact), 'ai');
            }
        });
    }
}
