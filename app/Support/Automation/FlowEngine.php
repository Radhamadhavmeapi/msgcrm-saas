<?php

namespace App\Support\Automation;

use App\Models\CampaignRecipient;
use App\Models\Contact;
use App\Models\Flow;
use App\Models\FlowSession;
use App\Models\KeywordRule;
use App\Models\Message;
use App\Models\WaNumber;
use App\Support\Flows\FlowRunner;
use App\Support\Flows\LiveIO;
use App\Support\Messaging\OutboundPayload;
use App\Support\Webhooks\Webhooks;
use Illuminate\Support\Facades\DB;

/**
 * Runs chatbot flows for incoming messages: continue the contact's active session, or start the
 * first published flow whose trigger matches. Returns true when a flow handled the message.
 */
class FlowEngine
{
    private const ORDER = ['keyword' => 0, 'button_reply' => 1, 'campaign_reply' => 2, 'first_message' => 3, 'any_message' => 4];

    public function handle(WaNumber $number, Message $message, ?Contact $contact): bool
    {
        $phone = (string) $message->remote_phone;
        $text = trim((string) $message->body);
        $session = FlowSession::where('wa_number_id', $number->id)->where('phone', $phone)->where('status', 'active')->latest('id')->first();

        if ($session && (($session->expires_at && $session->expires_at->isPast()) || ! $session->flow || $session->flow->status !== 'active' || ! $session->flow->published_graph)) {
            $this->stop($session, $session->expires_at?->isPast() ? 'timeout' : 'exited');
            $session = null;
        }

        if ($session) {
            $flow = $session->flow;
            $io = new LiveIO($flow, $number, $phone, $contact, $session);

            if ($text !== '' && mb_strtolower($text) === mb_strtolower($flow->escape_keyword)) {
                $io->send(OutboundPayload::text(__('Connecting you to a team member. Please wait a moment.')));
                $io->handoff(null);
                $this->stop($session, 'handoff');

                return true;
            }

            if (($session->state['wait'] ?? null) === 'delay') {
                return false; // the customer wrote during a pause: leave it to the team
            }

            $this->persist($session, (new FlowRunner($flow->published_graph, $flow))->input($session->state, $text, $io), $number, $contact);

            return true;
        }

        $flow = $this->match($number, $message, $phone, $text);

        if (! $flow) {
            return false;
        }

        $this->start($flow, $number, $phone, $contact);

        return true;
    }

    public function start(Flow $flow, WaNumber $number, string $phone, ?Contact $contact, array $vars = []): FlowSession
    {
        $session = FlowSession::create([
            'flow_id' => $flow->id, 'wa_number_id' => $number->id, 'contact_id' => $contact?->id, 'phone' => $phone,
            'status' => 'active', 'state' => ['vars' => $vars], 'expires_at' => now()->addMinutes($flow->timeout_minutes),
        ]);
        Flow::whereKey($flow->id)->increment('entries');

        $state = (new FlowRunner($flow->published_graph ?? [], $flow))->start(new LiveIO($flow, $number, $phone, $contact, $session), $vars);
        $this->persist($session, $state, $number, $contact);

        return $session;
    }

    public function persist(FlowSession $session, array $state, WaNumber $number, ?Contact $contact): void
    {
        $done = $state['done'] ?? null;

        if ($done === 'jump') {
            $session->forceFill(['state' => $state, 'node' => $state['node'], 'status' => 'completed'])->save();
            Flow::whereKey($session->flow_id)->increment('completions');
            $next = Flow::where('status', 'active')->whereNotNull('published_graph')->find((int) ($state['jump'] ?? 0));
            if ($next && $next->id !== $session->flow_id) {
                $this->start($next, $number, $session->phone, $contact, $state['vars'] ?? []);
            }

            return;
        }

        if ($done) {
            Webhooks::dispatch($session->workspace_id, $done === 'handoff' ? 'flow.handoff' : 'flow.completed', ['flow_id' => $session->flow_id, 'session_id' => $session->id, 'phone' => $session->phone, 'contact_id' => $session->contact_id, 'vars' => $state['vars'] ?? []]);
            $session->forceFill(['state' => $state, 'node' => $state['node'], 'status' => $done === 'handoff' ? 'handoff' : 'completed', 'expires_at' => null])->save();
            if ($done === 'completed') {
                Flow::whereKey($session->flow_id)->increment('completions');
            }

            return;
        }

        $session->forceFill([
            'state' => $state,
            'node' => $state['node'],
            'expires_at' => ($state['wait'] ?? null) === 'delay' ? $session->expires_at : now()->addMinutes($session->flow->timeout_minutes),
        ])->save();
    }

    public function stop(FlowSession $session, string $status): void
    {
        $session->forceFill(['status' => $status, 'expires_at' => null])->save();

        if (in_array($status, ['timeout', 'exited'], true) && $session->node) {
            DB::table('flow_node_hits')->upsert([['flow_id' => $session->flow_id, 'node_id' => $session->node, 'hits' => 0, 'stops' => 1]], ['flow_id', 'node_id'], ['stops' => DB::raw('stops + 1')]);
        }
    }

    private function match(WaNumber $number, Message $message, string $phone, string $text): ?Flow
    {
        $flows = Flow::where('status', 'active')->whereNotNull('published_graph')->get()
            ->filter(function (Flow $f) use ($number) {
                $ids = $f->trigger['number_ids'] ?? null;

                return ! $ids || in_array($number->id, array_map('intval', $ids), true);
            })
            ->sortBy(fn (Flow $f) => [self::ORDER[$f->trigger['type'] ?? 'any_message'] ?? 9, $f->id]);

        foreach ($flows as $f) {
            $t = $f->trigger;
            $hit = match ($t['type'] ?? '') {
                'keyword' => $text !== '' && (new KeywordRule(['match_type' => $t['match'] ?? 'contains', 'keywords' => $t['keywords'] ?? [], 'number_ids' => null]))->matches($text, $number->id),
                'button_reply' => str_contains(strtolower((string) $message->type), 'response') || str_contains(strtolower((string) $message->type), 'buttonreply'),
                'campaign_reply' => CampaignRecipient::where('phone', $phone)->where('replied_at', '>=', now()->subMinute())
                    ->when(! empty($t['campaign_id']), fn ($q) => $q->where('campaign_id', (int) $t['campaign_id']))->exists(),
                'first_message' => Message::where('wa_number_id', $number->id)->where('remote_phone', $phone)->count() === 1,
                'any_message' => true,
                default => false,
            };

            if ($hit) {
                return $f;
            }
        }

        return null;
    }
}
