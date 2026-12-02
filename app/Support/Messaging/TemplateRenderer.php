<?php

namespace App\Support\Messaging;

use App\Models\Contact;
use Closure;

/**
 * Personalises message text.
 *
 *   {{first_name}} {{business_name}} {{greeting}} {{custom.city}} … (full list: Variables::catalog)
 *   {{name|there}}   -> fallback when the value is empty
 *   {Hi|Hello|Namaste}  -> spintax: one option picked at random (nesting allowed)
 *
 * Variables are filled first, so a contact's own text is never treated as spintax.
 */
class TemplateRenderer
{
    /**
     * Values for a contact (see Variables for the full list), plus extra values that win.
     *
     * @param  array<string, mixed>  $context  number / deal / campaign (see Variables::values)
     * @return array<string, string|Closure(): string>
     */
    public static function variables(?Contact $contact, array $extra = [], array $context = []): array
    {
        return [...Variables::values($contact, null, $context), ...array_map(fn ($v) => is_scalar($v) || $v === null ? (string) $v : json_encode($v), $extra)];
    }

    public static function render(?string $text, array $vars, ?callable $random = null): string
    {
        if ($text === null || $text === '') {
            return '';
        }

        $random ??= fn (int $max) => random_int(0, $max);

        // 1. Spintax on the template only (protect {{variables}} first).
        $guarded = preg_replace_callback('/\{\{\s*([^{}]+?)\s*\}\}/', fn ($m) => "\x01".$m[1]."\x02", $text);
        while (preg_match('/\{([^{}]*)\}/', $guarded)) {
            $guarded = preg_replace_callback('/\{([^{}]*)\}/', function ($m) use ($random) {
                $options = explode('|', $m[1]);

                return $options[$random(count($options) - 1)];
            }, $guarded, 1);
        }

        // 2. Variables (values are inserted as-is, never re-parsed).
        return preg_replace_callback("/\x01([^\x02]+)\x02/", function ($m) use ($vars) {
            [$key, $fallback] = array_pad(explode('|', $m[1], 2), 2, '');
            $value = $vars[trim($key)] ?? '';
            $value = $value instanceof Closure ? (string) $value() : (string) $value;

            return $value !== '' ? $value : trim($fallback);
        }, $guarded);
    }

    /** Variable names used in a text (for validation / UI). @return list<string> */
    public static function used(?string $text): array
    {
        preg_match_all('/\{\{\s*([a-z0-9_.]+)/i', (string) $text, $m);

        return array_values(array_unique($m[1]));
    }

    /** A few different spins of the same text (for the "preview variants" helper). @return list<string> */
    public static function variants(string $text, array $vars, int $max = 5): array
    {
        $out = [];
        for ($i = 0; $i < $max * 6 && count($out) < $max; $i++) {
            $out[$v = self::render($text, $vars)] = $v;
        }

        return array_values($out);
    }

    /** Number of different texts the spintax can produce (capped). */
    public static function spinCount(string $text, int $cap = 100000): int
    {
        $guarded = preg_replace('/\{\{[^{}]*\}\}/', '', $text);
        $count = 1;
        // Innermost groups first; a group's own options multiply with nested ones already counted.
        while (preg_match('/\{([^{}]*)\}/', $guarded, $m)) {
            $count = min($cap, $count * max(1, count(explode('|', $m[1]))));
            $guarded = preg_replace('/\{([^{}]*)\}/', 'x', $guarded, 1);
        }

        return $count;
    }
}
