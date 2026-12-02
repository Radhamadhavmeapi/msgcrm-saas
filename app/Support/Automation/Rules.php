<?php

namespace App\Support\Automation;

use App\Models\Contact;
use App\Models\KeywordRule;
use App\Models\NumberAutomation;
use App\Models\WaNumber;
use Illuminate\Support\Facades\Cache;

/**
 * Which rules fire (WHEN + IF), shared by live processing and the "Test it" dry run.
 * Rules run in list order (priority, highest first); a rule with "Don't run other rules after this
 * one" ends the list, and also skips the welcome / away messages.
 */
class Rules
{
    /** Message steps that "Reply only once every …" limits. */
    public const MESSAGE_STEPS = ['reply_text', 'reply_template', 'start_flow'];

    /**
     * @param  'message'|'resolved'  $event
     * @return array{rules: list<KeywordRule>, stopped: bool}
     */
    public static function matching(string $event, WaNumber $number, string $text, ?Contact $contact, bool $first): array
    {
        $out = [];
        $hours = null;

        foreach (KeywordRule::where('is_active', true)->orderByDesc('priority')->orderBy('id')->get() as $rule) {
            if (! self::when($rule, $event, $number, $text, $first)) {
                continue;
            }

            $hours ??= NumberAutomation::for($number);
            if (! self::conditionsHold($rule, $contact, $hours)) {
                continue;
            }

            $out[] = $rule;
            if ($rule->stop_processing) {
                return ['rules' => $out, 'stopped' => true];
            }
        }

        return ['rules' => $out, 'stopped' => false];
    }

    public static function when(KeywordRule $rule, string $event, WaNumber $number, string $text, bool $first): bool
    {
        if (! $rule->onNumber($number->id)) {
            return false;
        }

        return match ($rule->trigger ?: 'keyword') {
            'keyword' => $event === 'message' && $text !== '' && $rule->matches($text, $number->id),
            'any_message' => $event === 'message',
            'first_message' => $event === 'message' && $first,
            'resolved' => $event === 'resolved',
            default => false,
        };
    }

    public static function conditionsHold(KeywordRule $rule, ?Contact $contact, NumberAutomation $hours): bool
    {
        foreach ($rule->conditions ?? [] as $c) {
            $ids = array_map('intval', (array) ($c['ids'] ?? []));
            $ok = match ($c['type'] ?? null) {
                'has_tag' => $contact !== null && $contact->tags()->whereIn('tags.id', $ids)->exists(),
                'not_tag' => $contact === null || ! $contact->tags()->whereIn('tags.id', $ids)->exists(),
                'stage_is' => $contact !== null && in_array((int) $contact->lifecycle_stage_id, $ids, true),
                'hours' => ($c['value'] ?? 'open') === 'open' ? $hours->isOpen() : ! $hours->isOpen(),
                default => true,
            };
            if (! $ok) {
                return false;
            }
        }

        return true;
    }

    public static function cooldownKey(KeywordRule $rule, string $phone): string
    {
        return "auto:rule:{$rule->id}:{$phone}";
    }

    /** True while "Reply only once every …" is still holding back this rule's messages for the phone. */
    public static function coolingDown(KeywordRule $rule, string $phone): bool
    {
        return $rule->cooldown_minutes > 0 && Cache::has(self::cooldownKey($rule, $phone));
    }

    /** Starts the "reply only once every …" window. Returns false if it was already running. */
    public static function claimCooldown(KeywordRule $rule, string $phone): bool
    {
        return $rule->cooldown_minutes <= 0 || Cache::add(self::cooldownKey($rule, $phone), 1, $rule->cooldown_minutes * 60);
    }
}
