<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $match_type
 * @property array<int, string> $keywords
 * @property array<string, mixed>|null $actions
 */
class KeywordRule extends Model
{
    use BelongsToWorkspace;

    public const MATCH = ['exact', 'contains', 'starts_with', 'regex'];

    /** WHEN: a message arrives with keywords / any message / a new contact's first message / a chat is resolved. */
    public const TRIGGERS = ['keyword', 'any_message', 'first_message', 'resolved'];

    /** THEN: the actions, in order. */
    public const STEPS = ['reply_text', 'reply_template', 'start_flow', 'add_tag', 'move_stage', 'assign_agent', 'notify_me', 'webhook', 'opt_out', 'opt_in'];

    /** IF (optional): every condition must hold. */
    public const CONDITIONS = ['has_tag', 'not_tag', 'stage_is', 'hours'];

    protected $fillable = ['workspace_id', 'name', 'trigger', 'match_type', 'keywords', 'number_ids', 'conditions', 'steps', 'reply_type', 'reply_text', 'template_id', 'actions', 'priority', 'cooldown_minutes', 'stop_processing', 'is_active', 'hits', 'last_hit_at', 'daily_hits'];

    protected $attributes = ['trigger' => 'keyword'];

    protected function casts(): array
    {
        return ['keywords' => 'array', 'number_ids' => 'array', 'actions' => 'array', 'conditions' => 'array', 'steps' => 'array', 'daily_hits' => 'array', 'stop_processing' => 'boolean', 'is_active' => 'boolean', 'last_hit_at' => 'datetime'];
    }

    /** THEN actions; rules saved before the builder are read from their old columns. @return list<array<string, mixed>> */
    public function actionSteps(): array
    {
        if (is_array($this->steps)) {
            return array_values($this->steps);
        }

        $a = $this->actions ?? [];
        $steps = [];
        if (($a['opt'] ?? null) === 'out') {
            $steps[] = ['type' => 'opt_out'];
        } elseif ($this->reply_type === 'text' && filled($this->reply_text)) {
            $steps[] = ['type' => 'reply_text', 'text' => $this->reply_text];
        } elseif ($this->reply_type === 'template' && $this->template_id) {
            $steps[] = ['type' => 'reply_template', 'template_id' => (int) $this->template_id];
        }
        if (! empty($a['tag_ids'])) {
            $steps[] = ['type' => 'add_tag', 'tag_ids' => array_map('intval', (array) $a['tag_ids'])];
        }
        if (! empty($a['stage_id'])) {
            $steps[] = ['type' => 'move_stage', 'stage_id' => (int) $a['stage_id']];
        }
        if (! empty($a['assign_to'])) {
            $steps[] = ['type' => 'assign_agent', 'user_id' => (int) $a['assign_to']];
        }
        if (($a['opt'] ?? null) === 'in') {
            $steps[] = ['type' => 'opt_in'];
        }

        return $steps;
    }

    /** Fired count over the last 7 days (today included). */
    public function firedLast7Days(): int
    {
        $from = now()->subDays(6)->toDateString();

        return (int) collect($this->daily_hits ?? [])->filter(fn ($n, $day) => $day >= $from)->sum();
    }

    public function recordHit(): void
    {
        $today = now()->toDateString();
        $from = now()->subDays(7)->toDateString();
        $days = collect($this->daily_hits ?? [])->filter(fn ($n, $day) => $day >= $from)->all();
        $days[$today] = ($days[$today] ?? 0) + 1;
        static::whereKey($this->id)->update(['hits' => $this->hits + 1, 'last_hit_at' => now(), 'daily_hits' => json_encode($days)]);
    }

    public function onNumber(int $numberId): bool
    {
        return ! $this->number_ids || in_array($numberId, array_map('intval', $this->number_ids), true);
    }

    public function matches(string $text, int $numberId): bool
    {
        if (! $this->onNumber($numberId)) {
            return false;
        }

        $hay = mb_strtolower(trim($text));

        foreach ($this->keywords as $kw) {
            $needle = mb_strtolower(trim((string) $kw));
            if ($needle === '') {
                continue;
            }

            $hit = match ($this->match_type) {
                'exact' => $hay === $needle,
                'starts_with' => str_starts_with($hay, $needle),
                'regex' => self::safeRegex((string) $kw, $text),
                default => str_contains($hay, $needle),
            };

            if ($hit) {
                return true;
            }
        }

        return false;
    }

    /** User regexes run with a backtrack limit and never throw. */
    public static function safeRegex(string $pattern, string $text): bool
    {
        if (mb_strlen($pattern) > 200) {
            return false;
        }

        $old = ini_set('pcre.backtrack_limit', '10000');
        $result = @preg_match('~'.str_replace('~', '\~', $pattern).'~iu', $text) === 1;
        ini_set('pcre.backtrack_limit', (string) $old);

        return $result;
    }

    public static function validRegex(string $pattern): bool
    {
        return @preg_match('~'.str_replace('~', '\~', $pattern).'~iu', '') !== false;
    }
}
