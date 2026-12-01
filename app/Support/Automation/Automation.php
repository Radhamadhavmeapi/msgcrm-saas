<?php

namespace App\Support\Automation;

use App\Jobs\AiAutoReply;
use App\Jobs\SendAutoReply;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\KeywordRule;
use App\Models\LifecycleStage;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\NumberAutomation;
use App\Models\Tag;
use App\Models\WaNumber;
use App\Services\WhatsAppEngine;
use App\Support\Audit;
use App\Support\Messaging\OutboundPayload;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Incoming-message automation, in order: opt-in keyword -> (opted-out contacts get nothing) ->
 * chatbot flows -> keyword rules (by priority) -> welcome (first message) -> holiday -> away.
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

        if ($text !== '') {
            foreach (KeywordRule::where('is_active', true)->orderByDesc('priority')->orderBy('id')->get() as $rule) {
                if ($rule->matches($text, $number->id)) {
                    $this->applyRule($rule, $number, $phone, $contact);

                    if ($rule->stop_processing) {
                        return;
                    }
                }
            }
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

        $first = Message::where('wa_number_id', $number->id)->where('remote_phone', $phone)->count() === 1;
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

    private function applyRule(KeywordRule $rule, WaNumber $number, string $phone, ?Contact $contact): void
    {
        $a = $rule->actions ?? [];
        KeywordRule::whereKey($rule->id)->update(['hits' => $rule->hits + 1, 'last_hit_at' => now()]);

        if ($contact) {
            if (! empty($a['tag_ids'])) {
                $contact->tags()->syncWithoutDetaching(Tag::whereIn('id', (array) $a['tag_ids'])->pluck('id'));
            }
            if (! empty($a['stage_id']) && ($stage = LifecycleStage::find($a['stage_id']))) {
                $contact->forceFill(['lifecycle_stage_id' => $stage->id])->save();
            }
            if (($a['opt'] ?? null) === 'out') {
                $contact->optOut('rule:'.$rule->id);
            } elseif (($a['opt'] ?? null) === 'in' && ! $contact->opted_out_at) {
                $contact->opted_in_at ?? $contact->forceFill(['opted_in_at' => now(), 'opt_in_source' => 'rule:'.$rule->id])->save();
            }
        }

        if (! empty($a['assign_to']) && ($c = Conversation::where('wa_number_id', $number->id)->where('phone', $phone)->first())) {
            $c->forceFill(['assigned_to' => (int) $a['assign_to']])->save();
        }

        if (($a['opt'] ?? null) === 'out' || $rule->reply_type === 'none') {
            return;
        }

        if ($rule->cooldown_minutes > 0 && ! Cache::add("auto:rule:{$rule->id}:{$phone}", 1, $rule->cooldown_minutes * 60)) {
            return;
        }

        $tpl = $rule->reply_type === 'template' && $rule->template_id ? MessageTemplate::with('media')->find($rule->template_id) : null;
        $payload = $tpl ? OutboundPayload::fromTemplate($tpl, $contact) : (filled($rule->reply_text) ? OutboundPayload::text((string) $rule->reply_text, $contact) : null);

        if ($payload) {
            $this->reply($number, $phone, $payload);
        }
    }

    /** @param array<string, mixed> $payload */
    public function reply(WaNumber $number, string $phone, array $payload, string $source = 'automation'): void
    {
        SendAutoReply::dispatch($number->workspace_id, $number->id, $phone, $payload, $source)->delay(now()->addSeconds(random_int(2, 5)));
    }
}
