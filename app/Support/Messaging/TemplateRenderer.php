<?php

namespace App\Support\Messaging;

use App\Models\Contact;

/**
 * Personalises message text.
 *
 *   {{name}} {{first_name}} {{phone}} {{email}} {{company}} {{custom.city}} {{date}}
 *   {{name|there}}   -> fallback when the value is empty
 *   {Hi|Hello|Namaste}  -> spintax: one option picked at random (nesting allowed)
 *
 * Variables are filled first, so a contact's own text is never treated as spintax.
 */
class TemplateRenderer
{
    /** @return array<string, string> */
    public static function variables(?Contact $contact, array $extra = []): array
    {
        $name = trim((string) $contact?->name);

        $vars = [
            'name' => $name,
            'first_name' => $name !== '' ? explode(' ', $name)[0] : '',
            'phone' => $contact ? '+'.$contact->phone : '',
            'email' => (string) $contact?->email,
            'company' => (string) $contact?->company,
            'date' => now()->format('d M Y'),
        ];

        foreach ((array) ($contact?->custom_fields ?? []) as $k => $v) {
            $vars['custom.'.$k] = is_bool($v) ? ($v ? 'Yes' : 'No') : (string) $v;
        }

        return [...$vars, ...array_map('strval', $extra)];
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

            return $value !== '' ? $value : trim($fallback);
        }, $guarded);
    }

    /** Variable names used in a text (for validation / UI). @return list<string> */
    public static function used(?string $text): array
    {
        preg_match_all('/\{\{\s*([a-z0-9_.]+)/i', (string) $text, $m);

        return array_values(array_unique($m[1]));
    }
}
