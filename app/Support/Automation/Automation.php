<?php

namespace App\Support\Automation;

use App\Jobs\AiAutoReply;
use App\Jobs\SendAutoReply;
use App\Jobs\SendFlowWebhook;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Flow;
use App\Models\FlowSession;
use App\Models\KeywordRule;
use App\Models\LifecycleStage;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\NumberAutomation;
use App\Models\Tag;
use App\Models\WaNumber;
use App\Models\Workspace;
use App\Services\WhatsAppEngine;
use App\Support\Audit;
use App\Support\Messaging\OutboundPayload;
use App\Support\Notify;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Incoming-message automation, in order: opt-in keyword -> (opted-out contacts get nothing) ->
 * chatbot flows -> rules (WHEN/IF/THEN, in list order) -> welcome (first message) -> holiday -> away.
 * Replies go out through SendAutoReply after a short human-like pause.
 */
class Automation
{
    public function __construct(private readonly WhatsAppEngine $engine) {}

    public function onIncoming(WaNumber $number, Message $message, ?Contact $contact): void
    {
        $phone = (string) $message->remote_phone;
        $text = trim((string) $message->body);

        $optIn = array_filter(array_map(fn ($k) => mb_strtoupper(trim($k)), (array) Settings::get('whatsapp.opt_in_keywords', ['START', 'SUBSCRIBE'])));
        if ($contact?->opted_out_at && $text !== '' && in_array(mb_strtoupper($text), $optIn, true) && str_starts_with((string) $contact->opt_out_source, 'keyword')) {
            $contact->optIn('keyword:'.mb_strtoupper($text));
            Audit::log('contact.opted_in', $contact, ['source' => 'keyword'], actor: null, workspaceId: $number->workspace_id);

            return;
        }

        if ($contact?->opted_out_at || ($contact === null && Contact::where('phone', $phone)->whereNotNull('opted_out_at')->exists())) {
            return;
        }

        if (class_exists(FlowEngine::class) && app(FlowEngine::class)->handle($number, $message, $contact)) {
            return;
        }

        $first = Message::where('wa_number_id', $number->id)->where('remote_phone', $phone)->count() === 1;
        $matched = Rules::matching('message', $number, $text, $contact, $first);
        foreach ($matched['rules'] as $rule) {
            $this->applyRule($rule, $number, $phone, $contact, $text);
        }
        if ($matched['stopped']) {
            return;
        }

        $auto = NumberAutomation::where('wa_number_id', $number->id)->first();
        if (! $auto) {
            return;
        }

        if ($auto->onHoliday() === false && $auto->get('ai_enabled') && $text !== '') {
            // A person is handling this chat (replied in the last 30 minutes): the AI stays quiet.
            $human = Message::where('wa_number_id', $number->id)->where('remote_phone', $phone)->where('source', 'inbox')->where('created_at', '>=', now()->subMinutes(30))->exists();
            if (! $human) {
                AiAutoReply::dispatch($number->workspace_id, $message->id);
            }

            return;
        }

        if ($first && $auto->get('welcome_enabled')) {
            $tpl = $auto->get('welcome_template_id') ? MessageTemplate::with('media')->find($auto->get('welcome_template_id')) : null;
            $this->reply($number, $phone, $tpl ? OutboundPayload::fromTemplate($tpl, $contact) : OutboundPayload::text((string) $auto->get('welcome_text'), $contact));

            return;
        }

        if ($auto->onHoliday()) {
            if (Cache::add("auto:holiday:{$number->id}:{$phone}", 1, 12 * 3600)) {
                $this->reply($number, $phone, OutboundPayload::text((string) $auto->get('holiday_text'), $contact));
            }

            return;
        }

        if ($auto->get('away_enabled') && ! $auto->isOpen()) {
            if (Cache::add("auto:away:{$number->id}:{$phone}", 1, max(1, (int) $auto->get('away_cooldown')) * 60)) {
                $this->reply($number, $phone, OutboundPayload::text((string) $auto->get('away_text'), $contact));
            }
        }
    }

    public function onCall(WaNumber $number, string $from, string $callId, string $fromJid): void
    {
        $auto = NumberAutomation::where('wa_number_id', $number->id)->first();

        if (! $auto || ! $auto->get('missed_call_enabled')) {
            return;
        }

        if ($auto->get('missed_call_reject') && $fromJid !== '') {
            try {
                $this->engine->rejectCall($number, $callId, $fromJid);
            } catch (Throwable) {
                // The call simply rings out.
            }
        }

        $contact = Contact::where('phone', $from)->first();
        if (! $contact?->opted_out_at && filled($auto->get('missed_call_text')) && Cache::add("auto:call:{$number->id}:{$from}", 1, 1800)) {
            $this->reply($number, $from, OutboundPayload::text((string) $auto->get('missed_call_text'), $contact));
        }
    }

    /** A conversation was marked resolved: "When a chat is resolved" rules (e.g. ask for a review). */
    public function onResolved(Conversation $conversation): void
    {
        $number = WaNumber::find($conversation->wa_number_id);
        $contact = Contact::where('phone', $conversation->phone)->first();
        if (! $number || $contact?->opted_out_at) {
            return;
        }

        foreach (Rules::matching('resolved', $number, '', $contact, false)['rules'] as $rule) {
            $this->applyRule($rule, $number, (string) $conversation->phone, $contact, '');
        }
    }

    /** Runs a rule's THEN actions in order; one failing action never stops the others. */
    public function applyRule(KeywordRule $rule, WaNumber $number, string $phone, ?Contact $contact, string $text = ''): void
    {
        $rule->recordHit();
        $steps = $rule->actionSteps();
        $optingOut = collect($steps)->contains('type', 'opt_out');
        $mayMessage = null; // "Reply only once every …": claimed on the first message step

        foreach ($steps as $step) {
            $type = $step['type'] ?? null;
            if (in_array($type, Rules::MESSAGE_STEPS, true)) {
                if ($optingOut || ! ($mayMessage ??= Rules::claimCooldown($rule, $phone))) {
                    continue;
                }
            }

            try {
                $this->runStep($rule, $step, $number, $phone, $contact, $text);
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    /** @param array<string, mixed> $s */
    private function runStep(KeywordRule $rule, array $s, WaNumber $number, string $phone, ?Contact $contact, string $text): void
    {
        $context = ['number' => $number];

        switch ($s['type'] ?? null) {
            case 'reply_text':
                if (filled($s['text'] ?? null)) {
                    $this->reply($number, $phone, OutboundPayload::text((string) $s['text'], $contact, null, $context));
                }
                break;
            case 'reply_template':
                if ($tpl = MessageTemplate::with('media')->find((int) ($s['template_id'] ?? 0))) {
                    $this->reply($number, $phone, OutboundPayload::fromTemplate($tpl, $contact, [], $context));
                }
                break;
            case 'start_flow':
                $flow = Flow::where('status', 'active')->whereNotNull('published_graph')->find((int) ($s['flow_id'] ?? 0));
                $busy = FlowSession::where('wa_number_id', $number->id)->where('phone', $phone)->where('status', 'active')->exists();
                if ($flow && ! $busy) {
                    app(FlowEngine::class)->start($flow, $number, $phone, $contact);
                }
                break;
            case 'add_tag':
                $contact?->tags()->syncWithoutDetaching(Tag::whereIn('id', (array) ($s['tag_ids'] ?? []))->pluck('id'));
                break;
            case 'move_stage':
                if ($contact && ($stage = LifecycleStage::find((int) ($s['stage_id'] ?? 0)))) {
                    $contact->forceFill(['lifecycle_stage_id' => $stage->id])->save();
                }
                break;
            case 'assign_agent':
                if (! empty($s['user_id']) && ($c = Conversation::where('wa_number_id', $number->id)->where('phone', $phone)->first())) {
                    $c->forceFill(['assigned_to' => (int) $s['user_id']])->save();
                }
                break;
            case 'notify_me':
                $ws = Workspace::find($number->workspace_id);
                $only = ! empty($s['user_id']) ? $ws?->users()->whereKey((int) $s['user_id'])->first() : null;
                $who = $contact?->name ?: '+'.$phone;
                if ($ws) {
                    Notify::managers($ws, 'automation', fn () => [
                        __('Rule ":rule" fired', ['rule' => $rule->name]),
                        $text !== '' ? __(':who wrote: :text', ['who' => $who, 'text' => mb_strimwidth($text, 0, 160, '…')]) : __('Chat with :who', ['who' => $who]),
                    ], '/live-chat?number='.$number->id, $only);
                }
                break;
            case 'webhook':
                if (filled($s['url'] ?? null)) {
                    SendFlowWebhook::dispatch((string) $s['url'], ['event' => 'automation.rule_fired', 'rule_id' => $rule->id, 'rule' => $rule->name, 'number_id' => $number->id, 'phone' => $phone, 'contact_id' => $contact?->id, 'message' => $text, 'at' => now()->toIso8601String()]);
                }
                break;
            case 'opt_out':
                $contact?->optOut('rule:'.$rule->id);
                break;
            case 'opt_in':
                if ($contact && ! $contact->opted_out_at && ! $contact->opted_in_at) {
                    $contact->forceFill(['opted_in_at' => now(), 'opt_in_source' => 'rule:'.$rule->id])->save();
                }
                break;
        }
    }

    /** @param array<string, mixed> $payload */
    public function reply(WaNumber $number, string $phone, array $payload, string $source = 'automation'): void
    {
        SendAutoReply::dispatch($number->workspace_id, $number->id, $phone, $payload, $source)->delay(now()->addSeconds(random_int(2, 5)));
    }
}
