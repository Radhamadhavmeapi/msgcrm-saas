<?php

namespace App\Support\Automation;

use App\Models\Contact;
use App\Models\Flow;
use App\Models\KeywordRule;
use App\Models\LifecycleStage;
use App\Models\MessageTemplate;
use App\Models\NumberAutomation;
use App\Models\Tag;
use App\Models\User;
use App\Models\WaNumber;
use App\Support\Messaging\OutboundPayload;
use App\Support\Messaging\TemplateRenderer;

/**
 * Dry run of incoming-message automation for the "Test it" box: the same matching as live
 * (flows first, then rules in order, then welcome / holiday / away), with replies rendered for the
 * chosen contact. Nothing is sent, saved or counted.
 */
class RuleTester
{
    /** @return array<string, mixed> */
    public function run(WaNumber $number, string $message, ?Contact $contact, string $event = 'message'): array
    {
        $text = trim($message);
        $first = $event === 'first_message';
        $out = ['number' => ['id' => $number->id, 'name' => $number->name ?: ($number->phone ? '+'.$number->phone : '#'.$number->id)], 'flow' => null, 'rules' => [], 'stopped' => false, 'fallback' => null, 'note' => null];

        if ($contact?->opted_out_at) {
            $out['note'] = __('This contact has opted out, so no automation replies to them.');

            return $out;
        }

        if ($event !== 'resolved' && ($flow = $this->flow($number, $text, $first))) {
            $out['flow'] = ['id' => $flow->id, 'name' => $flow->name];
            $out['note'] = __('A chatbot flow answers this message first, so rules don\'t run.');

            return $out;
        }

        $matched = Rules::matching($event === 'resolved' ? 'resolved' : 'message', $number, $text, $contact, $first);
        $phone = (string) ($contact?->phone ?? '');
        foreach ($matched['rules'] as $rule) {
            $out['rules'][] = ['id' => $rule->id, 'name' => $rule->name, 'actions' => $this->describe($rule, $number, $contact, $phone)];
        }
        $out['stopped'] = $matched['stopped'];

        if ($event !== 'resolved' && ! $matched['stopped']) {
            $out['fallback'] = $this->fallback($number, $text, $contact, $first);
        }
        if ($out['rules'] === [] && ! $out['fallback']) {
            $out['note'] = __('Nothing would reply to this message.');
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function describe(KeywordRule $rule, WaNumber $number, ?Contact $contact, string $phone): array
    {
        $steps = $rule->actionSteps();
        $optingOut = collect($steps)->contains('type', 'opt_out');
        $cooling = $phone !== '' && Rules::coolingDown($rule, $phone);
        $ctx = ['number' => $number];

        return array_map(function (array $s) use ($contact, $ctx, $optingOut, $cooling) {
            $type = $s['type'] ?? '';
            $row = ['type' => $type];
            if (in_array($type, Rules::MESSAGE_STEPS, true) && ($optingOut || $cooling)) {
                $row['skipped'] = $optingOut ? __('Skipped: the contact is being opted out.') : __('Skipped: already replied to this contact recently ("Reply only once every …").');
            }

            switch ($type) {
                case 'reply_text':
                    $row['text'] = OutboundPayload::text((string) ($s['text'] ?? ''), $contact, null, $ctx)['text'] ?? '';
                    break;
                case 'reply_template':
                    $tpl = MessageTemplate::with('media')->find((int) ($s['template_id'] ?? 0));
                    $row['label'] = $tpl?->name;
                    $row['text'] = $tpl ? TemplateRenderer::render((string) $tpl->body, TemplateRenderer::variables($contact, [], $ctx)) : null;
                    break;
                case 'start_flow':
                    $row['label'] = Flow::find((int) ($s['flow_id'] ?? 0))?->name;
                    break;
                case 'add_tag':
                    $row['label'] = Tag::whereIn('id', (array) ($s['tag_ids'] ?? []))->pluck('name')->implode(', ');
                    break;
                case 'move_stage':
                    $row['label'] = LifecycleStage::find((int) ($s['stage_id'] ?? 0))?->name;
                    break;
                case 'assign_agent':
                case 'notify_me':
                    $row['label'] = ! empty($s['user_id']) ? User::find((int) $s['user_id'])?->name : null;
                    break;
                case 'webhook':
                    $row['label'] = parse_url((string) ($s['url'] ?? ''), PHP_URL_HOST);
                    break;
            }

            return $row;
        }, $steps);
    }

    /** @return array{kind: string, text: string}|null */
    private function fallback(WaNumber $number, string $text, ?Contact $contact, bool $first): ?array
    {
        $auto = NumberAutomation::where('wa_number_id', $number->id)->first();
        if (! $auto) {
            return null;
        }
        $render = fn (string $t) => OutboundPayload::text($t, $contact, null, ['number' => $number])['text'] ?? '';

        if (! $auto->onHoliday() && $auto->get('ai_enabled') && $text !== '') {
            return ['kind' => 'ai', 'text' => __('The AI assistant writes a reply.')];
        }
        if ($first && $auto->get('welcome_enabled')) {
            $tpl = $auto->get('welcome_template_id') ? MessageTemplate::find($auto->get('welcome_template_id')) : null;

            return ['kind' => 'welcome', 'text' => $tpl ? TemplateRenderer::render((string) $tpl->body, TemplateRenderer::variables($contact)) : $render((string) $auto->get('welcome_text'))];
        }
        if ($auto->onHoliday()) {
            return ['kind' => 'holiday', 'text' => $render((string) $auto->get('holiday_text'))];
        }
        if ($auto->get('away_enabled') && ! $auto->isOpen()) {
            return ['kind' => 'away', 'text' => $render((string) $auto->get('away_text'))];
        }

        return null;
    }

    private function flow(WaNumber $number, string $text, bool $first): ?Flow
    {
        $order = ['keyword' => 0, 'first_message' => 3, 'any_message' => 4];
        $flows = Flow::where('status', 'active')->whereNotNull('published_graph')->get()
            ->filter(fn (Flow $f) => isset($order[$f->trigger['type'] ?? '']) && (empty($f->trigger['number_ids']) || in_array($number->id, array_map('intval', $f->trigger['number_ids']), true)))
            ->sortBy(fn (Flow $f) => [$order[$f->trigger['type']], $f->id]);

        foreach ($flows as $f) {
            $t = $f->trigger;
            $hit = match ($t['type']) {
                'keyword' => $text !== '' && (new KeywordRule(['match_type' => $t['match'] ?? 'contains', 'keywords' => $t['keywords'] ?? [], 'number_ids' => null]))->matches($text, $number->id),
                'first_message' => $first,
                default => true,
            };
            if ($hit) {
                return $f;
            }
        }

        return null;
    }
}
