<?php

namespace App\Support\Flows;

use App\Jobs\ResumeFlow;
use App\Jobs\SendAutoReply;
use App\Jobs\SendFlowWebhook;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Flow;
use App\Models\FlowSession;
use App\Models\LifecycleStage;
use App\Models\NumberAutomation;
use App\Models\Tag;
use App\Models\WaNumber;
use App\Support\Ai\Ai;
use App\Support\Messaging\TemplateRenderer;
use App\Support\Messaging\Typing;
use Illuminate\Support\Facades\DB;

/** Real side effects: WhatsApp replies (queued in order), CRM updates, handoff to Live Chat. */
class LiveIO implements FlowIO
{
    /** Seconds after the first reply at which the next one in this burst may start (after the previous one's typing). */
    private int $offset = 2;

    public function __construct(
        private readonly Flow $flow,
        private readonly WaNumber $number,
        private readonly string $phone,
        private ?Contact $contact,
        private readonly ?FlowSession $session = null,
    ) {}

    public function send(array $payload): void
    {
        // Messages in one burst keep their order: each starts after the previous one finished "typing" + 2 s.
        $typing = Typing::enabled($this->number->workspace, 'typing_auto') ? Typing::for($payload) : null;
        SendAutoReply::dispatch($this->number->workspace_id, $this->number->id, $this->phone, $payload, 'flow', $typing)
            ->delay(now()->addSeconds($this->offset));
        $this->offset += 2 + (int) ceil(($typing['ms'] ?? 0) / 1000);
    }

    public function variables(array $vars): array
    {
        return TemplateRenderer::variables($this->contact?->fresh(), $vars);
    }

    public function action(array $d): void
    {
        $this->contact ??= Contact::where('phone', $this->phone)->first();
        if (! $this->contact) {
            return;
        }

        if (! empty($d['add_tags'])) {
            $this->contact->tags()->syncWithoutDetaching(Tag::whereIn('id', (array) $d['add_tags'])->pluck('id'));
        }
        if (! empty($d['remove_tags'])) {
            $this->contact->tags()->detach(Tag::whereIn('id', (array) $d['remove_tags'])->pluck('id'));
        }
        if (! empty($d['stage_id']) && ($stage = LifecycleStage::find($d['stage_id']))) {
            $this->contact->forceFill(['lifecycle_stage_id' => $stage->id])->save();
        }
        if (! empty($d['set_field']['key'])) {
            $key = (string) $d['set_field']['key'];
            $value = mb_substr((string) ($d['set_field']['value'] ?? ''), 0, 500);
            if (in_array($key, ['name', 'email', 'company'], true)) {
                if ($key !== 'email' || filter_var($value, FILTER_VALIDATE_EMAIL)) {
                    $this->contact->forceFill([$key => $value])->save();
                }
            } elseif (str_starts_with($key, 'custom.')) {
                $this->contact->custom_fields = [...($this->contact->custom_fields ?? []), substr($key, 7) => $value];
                $this->contact->save();
            }
        }
    }

    public function handoff(?int $assignTo): void
    {
        $c = Conversation::where('wa_number_id', $this->number->id)->where('phone', $this->phone)->first();
        $c?->forceFill(['status' => 'open', 'assigned_to' => $assignTo ?? $c->assigned_to, 'awaiting_since' => $c->awaiting_since ?? now()])->save();
        Flow::whereKey($this->flow->id)->increment('handoffs');
    }

    public function http(string $method, string $url, array $headers, ?string $body): array
    {
        return SafeHttp::request($method, $url, $headers, $body);
    }

    public function webhook(string $url, array $vars): void
    {
        SendFlowWebhook::dispatch($url, ['flow_id' => $this->flow->id, 'phone' => $this->phone, 'contact_id' => $this->contact?->id, 'vars' => $vars, 'at' => now()->toIso8601String()]);
    }

    public function delay(int $minutes): void
    {
        if ($this->session) {
            $this->session->forceFill(['expires_at' => now()->addMinutes($minutes + $this->flow->timeout_minutes)])->save();
            ResumeFlow::dispatch($this->session->id, $this->session->updated_at?->getTimestamp() ?? 0)->delay(now()->addMinutes($minutes));
        }
    }

    public function hit(string $nodeId): void
    {
        DB::table('flow_node_hits')->upsert([['flow_id' => $this->flow->id, 'node_id' => mb_substr($nodeId, 0, 64), 'hits' => 1, 'stops' => 0]], ['flow_id', 'node_id'], ['hits' => DB::raw('hits + 1')]);
    }

    public function ai(string $prompt, array $vars): ?string
    {
        return class_exists(Ai::class) ? app(Ai::class)->flowReply($this->number->workspace, $prompt, $this->phone, $this->contact) : null;
    }

    public function contactValue(string $key): ?string
    {
        $c = $this->contact?->fresh();

        return match (true) {
            $c === null => null,
            str_starts_with($key, 'custom.') => isset($c->custom_fields[substr($key, 7)]) ? (string) $c->custom_fields[substr($key, 7)] : null,
            in_array($key, ['name', 'email', 'company', 'phone'], true) => $c->{$key} !== null ? (string) $c->{$key} : null,
            $key === 'stage' => $c->stage?->name,
            default => null,
        };
    }

    public function hasTag(int $tagId): bool
    {
        return $this->contact !== null && $this->contact->tags()->whereKey($tagId)->exists();
    }

    public function isBusinessOpen(): bool
    {
        $auto = NumberAutomation::where('wa_number_id', $this->number->id)->first();

        return $auto ? $auto->isOpen() : true;
    }
}
