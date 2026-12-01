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

    protected $fillable = ['workspace_id', 'name', 'match_type', 'keywords', 'number_ids', 'reply_type', 'reply_text', 'template_id', 'actions', 'priority', 'cooldown_minutes', 'stop_processing', 'is_active', 'hits', 'last_hit_at'];

    protected function casts(): array
    {
        return ['keywords' => 'array', 'number_ids' => 'array', 'actions' => 'array', 'stop_processing' => 'boolean', 'is_active' => 'boolean', 'last_hit_at' => 'datetime'];
    }

    public function matches(string $text, int $numberId): bool
    {
        if ($this->number_ids && ! in_array($numberId, array_map('intval', $this->number_ids), true)) {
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
