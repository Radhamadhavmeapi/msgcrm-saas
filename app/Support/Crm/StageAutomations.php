<?php

namespace App\Support\Crm;

use App\Jobs\DealSequenceStep;
use App\Models\ContactTask;
use App\Models\Deal;
use App\Models\MessageTemplate;
use App\Models\PipelineStage;
use App\Models\Tag;
use App\Models\WaNumber;
use App\Support\Flows\SafeHttp;
use App\Support\Messaging\DirectSender;
use App\Support\Messaging\OutboundPayload;
use App\Support\Messaging\SendRefused;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * "When a deal enters this stage": send a WhatsApp template, assign the owner (a member or round
 * robin), create a task, add a tag, start a sequence (templates after delays, stopped when the deal
 * moves on) or call a webhook. Each action is logged on the deal; one failing action never stops
 * the others or the stage move.
 */
class StageAutomations
{
    public const TYPES = ['send_template', 'send_message', 'assign_owner', 'create_task', 'add_tag', 'sequence', 'webhook'];

    /** @return array<string, mixed> */
    public static function rules(): array
    {
        return [
            'automations' => ['nullable', 'array', 'max:10'],
            'automations.*.type' => ['required', Rule::in(self::TYPES)],
            'automations.*.template_id' => ['nullable', 'integer'],
            'automations.*.text' => ['nullable', 'string', 'max:4096'],
            'automations.*.number_id' => ['nullable', 'integer'],
            'automations.*.user_id' => ['nullable'],
            'automations.*.title' => ['nullable', 'string', 'max:200'],
            'automations.*.due_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'automations.*.tag_id' => ['nullable', 'integer'],
            'automations.*.url' => ['nullable', 'url:https,http', 'max:500'],
            'automations.*.steps' => ['nullable', 'array', 'max:10'],
            'automations.*.steps.*.template_id' => ['required', 'integer'],
            'automations.*.steps.*.delay_hours' => ['required', 'integer', 'min:0', 'max:2160'],
        ];
    }

    public static function run(Deal $deal, PipelineStage $stage): void
    {
        foreach ($stage->automations ?? [] as $i => $a) {
            try {
                $result = self::action($deal, $stage, $a, $i);
            } catch (Throwable $e) {
                report($e);
                $result = 'failed: '.mb_substr($e->getMessage(), 0, 120);
            }
            $deal->log('automation', ['action' => $a['type'] ?? '?', 'stage' => $stage->name, 'result' => $result], null);
        }
    }

    private static function action(Deal $deal, PipelineStage $stage, array $a, int $index): string
    {
        $contact = $deal->contact;

        return match ($a['type'] ?? null) {
            'send_template' => self::sendTemplate($deal, (int) ($a['template_id'] ?? 0), $a['number_id'] ?? null),
            'send_message' => self::sendMessage($deal, (string) ($a['text'] ?? ''), $a['number_id'] ?? null),
            'assign_owner' => self::assign($deal, $a['user_id'] ?? null),
            'create_task' => tap('created', fn () => ContactTask::create([
                'workspace_id' => $deal->workspace_id, 'contact_id' => $contact?->id, 'deal_id' => $deal->id,
                'user_id' => ($a['user_id'] ?? 'owner') === 'owner' ? $deal->owner_id : (int) $a['user_id'],
                'title' => $a['title'] ?: __('Follow up: :deal', ['deal' => $deal->title]),
                'due_at' => now()->addDays((int) ($a['due_days'] ?? 1))->setTime(10, 0), 'remind_at' => now()->addDays((int) ($a['due_days'] ?? 1))->setTime(10, 0),
            ])),
            'add_tag' => ($tag = Tag::find((int) ($a['tag_id'] ?? 0))) ? tap('tagged '.$tag->name, function () use ($deal, $contact, $tag) {
                $deal->tags()->syncWithoutDetaching([$tag->id]);
                $contact?->tags()->syncWithoutDetaching([$tag->id]);
            }) : 'tag missing',
            'sequence' => self::sequence($deal, $stage, $a['steps'] ?? []),
            'webhook' => self::webhook($deal, $stage, (string) ($a['url'] ?? '')),
            default => 'unknown action',
        };
    }

    public static function sendTemplate(Deal $deal, int $templateId, mixed $numberId = null): string
    {
        $contact = $deal->contact;
        $template = MessageTemplate::with('media')->find($templateId);
        if (! $contact || ! $template) {
            return $contact ? 'template missing' : 'no contact';
        }
        $number = ($numberId ? WaNumber::find((int) $numberId) : null) ?? WaNumber::where('status', 'connected')->orderBy('id')->first();
        if (! $number) {
            return 'no connected number';
        }
        try {
            app(DirectSender::class)->send($number, $contact->phone, OutboundPayload::fromTemplate($template, $contact, ['deal' => $deal->title], ['deal' => $deal, 'number' => $number]), 'pipeline');
        } catch (SendRefused $e) {
            return 'not sent: '.$e->getMessage();
        }

        return 'sent '.$template->name;
    }

    /** A written message with deal variables ({{deal_title}}, {{deal_value}}, …). */
    public static function sendMessage(Deal $deal, string $text, mixed $numberId = null): string
    {
        $contact = $deal->contact;
        if (! $contact || trim($text) === '') {
            return $contact ? 'no message' : 'no contact';
        }
        $number = ($numberId ? WaNumber::find((int) $numberId) : null) ?? WaNumber::where('status', 'connected')->orderBy('id')->first();
        if (! $number) {
            return 'no connected number';
        }
        try {
            app(DirectSender::class)->send($number, $contact->phone, OutboundPayload::text($text, $contact, null, ['deal' => $deal, 'number' => $number]), 'pipeline');
        } catch (SendRefused $e) {
            return 'not sent: '.$e->getMessage();
        }

        return 'sent message';
    }

    private static function assign(Deal $deal, mixed $user): string
    {
        $id = $user === 'round_robin' ? Assignment::next($deal->workspace)?->id : (int) $user;
        if (! $id || ! $deal->workspace->users()->whereKey($id)->exists()) {
            return 'no member available';
        }
        $deal->forceFill(['owner_id' => $id])->save();
        $user === 'round_robin' && Assignment::touch($deal->workspace, $id);

        return 'owner '.$id;
    }

    private static function sequence(Deal $deal, PipelineStage $stage, array $steps): string
    {
        $v = Validator::make(['steps' => $steps], ['steps' => ['array', 'max:10'], 'steps.*.template_id' => ['required', 'integer'], 'steps.*.delay_hours' => ['required', 'integer', 'min:0']]);
        if ($v->fails() || ! $steps) {
            return 'no steps';
        }
        $hours = 0;
        foreach (array_values($steps) as $i => $s) {
            $hours += (int) $s['delay_hours'];
            DealSequenceStep::dispatch($deal->id, $stage->id, (int) $s['template_id'], $deal->stage_entered_at?->timestamp ?? now()->timestamp)->delay(now()->addHours($hours));
        }

        return count($steps).' steps scheduled';
    }

    private static function webhook(Deal $deal, PipelineStage $stage, string $url): string
    {
        if (! SafeHttp::allowed($url)) {
            return 'url not allowed';
        }
        $r = SafeHttp::request('POST', $url, [], json_encode(['event' => 'deal.stage_entered', 'stage' => $stage->name, 'deal' => $deal->toCard(), 'sent_at' => now()->toIso8601String()]));

        return $r['ok'] ? 'delivered' : 'failed';
    }
}
