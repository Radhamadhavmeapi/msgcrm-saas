<?php

namespace App\Support\Messaging;

use Illuminate\Validation\Rule;

/**
 * Interactive message templates (beta): quick-reply buttons, call-to-action buttons (URL / call)
 * and lists. Linked-device numbers cannot guarantee these render on every phone, so every send
 * ALSO delivers a plain-text fallback (numbered options, URLs and phone numbers in the text).
 * WhatsApp polls are the reliable alternative for choices.
 */
class Interactive
{
    public const TYPES = ['buttons', 'cta', 'list'];

    /** @return array<string, mixed> validation rules for the template payload */
    public static function rules(string $type): array
    {
        $common = ['header' => ['nullable', 'string', 'max:60'], 'footer' => ['nullable', 'string', 'max:60']];

        return $common + match ($type) {
            'buttons' => ['buttons' => ['required', 'array', 'min:1', 'max:3'], 'buttons.*.title' => ['required', 'string', 'max:25', 'distinct']],
            'cta' => [
                'buttons' => ['required', 'array', 'min:1', 'max:2'],
                'buttons.*.type' => ['required', Rule::in(['url', 'call'])],
                'buttons.*.title' => ['required', 'string', 'max:25'],
                'buttons.*.url' => ['required_if:buttons.*.type,url', 'nullable', 'url:http,https', 'max:2000'],
                'buttons.*.phone' => ['required_if:buttons.*.type,call', 'nullable', 'string', 'regex:/^\+?[\d\s\-()]{8,20}$/'],
            ],
            'list' => [
                'button_text' => ['required', 'string', 'max:20'],
                'sections' => ['required', 'array', 'min:1', 'max:10'],
                'sections.*.title' => ['nullable', 'string', 'max:24'],
                'sections.*.rows' => ['required', 'array', 'min:1', 'max:10'],
                'sections.*.rows.*.title' => ['required', 'string', 'max:24'],
                'sections.*.rows.*.description' => ['nullable', 'string', 'max:72'],
            ],
        };
    }

    /** Normalise a validated payload: ids for buttons/rows, digits for phones. @return array<string, mixed> */
    public static function normalise(string $type, array $p): array
    {
        $out = array_filter(['header' => $p['header'] ?? null, 'footer' => $p['footer'] ?? null]);
        if ($type === 'list') {
            $n = 0;
            $out['button_text'] = $p['button_text'];
            $out['sections'] = array_map(fn ($s) => ['title' => $s['title'] ?? '', 'rows' => array_map(function ($r) use (&$n) {
                $n++;

                return ['id' => (string) $n, 'title' => $r['title'], 'description' => $r['description'] ?? ''];
            }, array_values($s['rows']))], array_values($p['sections']));
        } else {
            $out['buttons'] = array_map(fn ($b, $i) => $type === 'buttons'
                ? ['id' => (string) ($i + 1), 'title' => $b['title']]
                : array_filter(['type' => $b['type'], 'title' => $b['title'], 'url' => $b['type'] === 'url' ? $b['url'] : null, 'phone' => $b['type'] === 'call' ? preg_replace('/\D/', '', (string) $b['phone']) : null]),
                array_values($p['buttons']), array_keys(array_values($p['buttons'])));
        }

        return $out;
    }

    public static function rowCount(array $p): int
    {
        return array_sum(array_map(fn ($s) => count($s['rows'] ?? []), $p['sections'] ?? []));
    }

    /** Plain-text version every device can read. */
    public static function fallback(string $type, string $body, array $p): string
    {
        $lines = [];
        if (! empty($p['header'])) {
            $lines[] = '*'.$p['header'].'*';
        }
        $lines[] = trim($body);
        $lines[] = '';

        if ($type === 'buttons') {
            foreach ($p['buttons'] ?? [] as $i => $b) {
                $lines[] = ($i + 1).'. '.$b['title'];
            }
            $lines[] = '';
            $lines[] = __('Reply with the number of your choice.');
        } elseif ($type === 'cta') {
            foreach ($p['buttons'] ?? [] as $b) {
                $lines[] = ($b['type'] ?? 'url') === 'call' ? '📞 '.$b['title'].': +'.$b['phone'] : '🔗 '.$b['title'].': '.$b['url'];
            }
        } else {
            $n = 0;
            foreach ($p['sections'] ?? [] as $s) {
                if (! empty($s['title'])) {
                    $lines[] = '*'.$s['title'].'*';
                }
                foreach ($s['rows'] as $r) {
                    $n++;
                    $lines[] = $n.'. '.$r['title'].(! empty($r['description']) ? ' – '.$r['description'] : '');
                }
            }
            $lines[] = '';
            $lines[] = __('Reply with the number of your choice.');
        }
        if (! empty($p['footer'])) {
            $lines[] = '_'.$p['footer'].'_';
        }

        return trim(implode("\n", $lines));
    }

    /** Engine payload: the interactive message plus its fallback. @return array<string, mixed> */
    public static function payload(string $type, string $body, array $p): array
    {
        return [
            'type' => 'interactive',
            'interactive' => ['kind' => $type, 'body' => $body, ...$p],
            'fallback' => self::fallback($type, $body, $p),
        ];
    }
}
