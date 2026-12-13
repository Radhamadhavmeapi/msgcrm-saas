<?php

namespace App\Support\Messaging;

use App\Models\InteractiveSend;
use App\Models\WaNumber;
use App\Models\Workspace;
use App\Support\AdminAlerts\AdminAlerts;
use App\Support\Crm\CrmSettings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Interactive messages: quick-reply buttons, call-to-action buttons (URL / call / copy code) and lists.
 * QR-linked numbers are not the official API, so WhatsApp may refuse native ones. Delivery (Settings → WhatsApp,
 * per workspace): auto = native, the numbered text menu (fallback()) only when refused; text = always the text
 * menu; native = native only. Every send is logged (InteractiveSend) for the success rate in Admin → System;
 * 3 native failures in a row switch that number to text menus for 24 h and alert the admins.
 * Replies: the native choice ("Title (id)"), its number or its title all count as the same choice (choice()).
 */
class Interactive
{
    public const TYPES = ['buttons', 'cta', 'list'];

    /** Files a buttons / list / CTA message may carry (sent first, then the menu). */
    public const ATTACHMENT_KINDS = ['image', 'video', 'document'];

    public const MODES = ['auto', 'text', 'native'];

    /** Native failures in a row (per number) that switch it to text menus, and for how long. */
    public const FAILS_TO_SWITCH = 3;

    public const SWITCH_HOURS = 24;

    /** @return array<string, mixed> validation rules for the template payload */
    public static function rules(string $type): array
    {
        $common = ['header' => ['nullable', 'string', 'max:60'], 'footer' => ['nullable', 'string', 'max:60']];

        return $common + match ($type) {
            'buttons' => ['buttons' => ['required', 'array', 'min:1', 'max:3'], 'buttons.*.title' => ['required', 'string', 'max:25', 'distinct']],
            'cta' => [
                'buttons' => ['required', 'array', 'min:1', 'max:2'],
                'buttons.*.type' => ['required', Rule::in(['url', 'call', 'copy'])],
                'buttons.*.title' => ['required', 'string', 'max:25'],
                'buttons.*.url' => ['required_if:buttons.*.type,url', 'nullable', 'url:http,https', 'max:2000'],
                'buttons.*.phone' => ['required_if:buttons.*.type,call', 'nullable', 'string', 'regex:/^\+?[\d\s\-()]{8,20}$/'],
                'buttons.*.code' => ['required_if:buttons.*.type,copy', 'nullable', 'string', 'max:60'],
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
                : array_filter(['type' => $b['type'], 'title' => $b['title'], 'url' => $b['type'] === 'url' ? ($b['url'] ?? null) : null, 'phone' => $b['type'] === 'call' ? preg_replace('/\D/', '', (string) ($b['phone'] ?? '')) : null, 'code' => $b['type'] === 'copy' ? trim((string) ($b['code'] ?? '')) : null]),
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
                $lines[] = match ($b['type'] ?? 'url') {
                    'call' => '📞 '.$b['title'].': +'.$b['phone'],
                    'copy' => '📋 '.$b['title'].': '.$b['code'],
                    default => '🔗 '.$b['title'].': '.$b['url'],
                };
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

    /** Delivery mode for this number: the workspace setting, or text while the number is switched to text menus. */
    public static function modeFor(WaNumber $number): string
    {
        if ($number->interactive_text_until?->isFuture()) {
            return 'text';
        }
        $ws = Workspace::withoutGlobalScopes()->find($number->workspace_id);
        $mode = $ws ? (string) CrmSettings::get($ws, 'whatsapp.interactive') : 'auto';

        return in_array($mode, self::MODES, true) ? $mode : 'auto';
    }

    /**
     * Log one send; after FAILS_TO_SWITCH native failures in a row (fallback / failed) the number uses text menus for
     * SWITCH_HOURS and the admins get one alert.
     *
     * @param  array<string, mixed>  $payload
     */
    public static function record(WaNumber $number, array $payload, string $mode, string $result, ?string $waId = null, ?string $error = null): void
    {
        try {
            InteractiveSend::create(['workspace_id' => $number->workspace_id, 'wa_number_id' => $number->id, 'wa_message_id' => $waId,
                'kind' => (string) ($payload['interactive']['kind'] ?? '?'), 'mode' => $mode, 'result' => $result, 'error' => $error ? mb_substr($error, 0, 191) : null]);
            if ($waId) {
                Cache::put('interactive-sent:'.$waId, ['kind' => $payload['interactive']['kind'] ?? null, ...self::structure($payload), 'delivery' => $result], 600);
            }
            if (in_array($result, ['fallback', 'failed'], true) && ! $number->interactive_text_until?->isFuture()) {
                $last = InteractiveSend::where('wa_number_id', $number->id)->whereIn('result', ['native', 'fallback', 'failed'])->latest('id')->limit(self::FAILS_TO_SWITCH)->pluck('result');
                if ($last->count() === self::FAILS_TO_SWITCH && $last->every(fn ($r) => $r !== 'native')) {
                    $number->forceFill(['interactive_text_until' => now()->addHours(self::SWITCH_HOURS)])->save();
                    $which = $number->phone ? '+'.$number->phone : 'number #'.$number->id;
                    AdminAlerts::fire('interactive_text_mode', [
                        'icon' => '🟠 Warning', 'title' => "Interactive messages switched to text menus on {$which}",
                        'detail' => 'WhatsApp refused native buttons/lists '.self::FAILS_TO_SWITCH.' times in a row. This number sends numbered text menus for the next '.self::SWITCH_HOURS.' hours, then tries native again.',
                    ], [], '/admin/system');
                }
            }
        } catch (Throwable $e) {
            report($e); // logging must never break a send
        }
    }

    /** The structure + delivery noted for a message we just sent (Message::creating attaches it). @return array<string, mixed>|null */
    public static function pullSent(string $waId): ?array
    {
        return Cache::pull('interactive-sent:'.$waId);
    }

    /** What Live Chat draws: header, body, footer, buttons, list sections. @return array<string, mixed> */
    public static function structure(array $payload): array
    {
        $i = $payload['interactive'] ?? [];

        return array_filter([
            'kind' => $i['kind'] ?? null, 'header' => $i['header'] ?? null, 'body' => $i['body'] ?? null, 'footer' => $i['footer'] ?? null,
            'buttons' => $i['buttons'] ?? null, 'button_text' => $i['button_text'] ?? null, 'sections' => $i['sections'] ?? null,
        ], fn ($v) => $v !== null && $v !== []);
    }

    /**
     * A chatbot menu: up to 3 options as reply buttons, up to 10 as a list, more as a text menu. Ids are the option
     * numbers, so the native choice and a typed number mean the same thing.
     *
     * @param  list<string>  $options
     * @return array<string, mixed>
     */
    public static function menu(string $body, array $options, ?string $buttonText = null): array
    {
        $options = array_values(array_filter(array_map(fn ($o) => trim((string) $o), $options), fn ($o) => $o !== ''));
        if ($options === [] || count($options) > 10 || trim($body) === '') {
            return ['type' => 'text', 'text' => trim($body."\n\n".implode("\n", array_map(fn ($o, $i) => ($i + 1).'. '.$o, $options, array_keys($options))))];
        }
        // The text menu always lists the full option labels (list rows are cut to 24 characters).
        $text = trim($body)."\n\n".implode("\n", array_map(fn ($o, $i) => ($i + 1).'. '.$o, $options, array_keys($options)))."\n\n".__('Reply with the number of your choice.');
        if (count($options) <= 3 && collect($options)->every(fn ($o) => mb_strlen($o) <= 25)) {
            return [...self::payload('buttons', $body, ['buttons' => array_map(fn ($o, $i) => ['id' => (string) ($i + 1), 'title' => $o], $options, array_keys($options))]), 'fallback' => $text];
        }

        return [...self::payload('list', $body, ['button_text' => mb_substr($buttonText ?: __('Options'), 0, 20), 'sections' => [['title' => '', 'rows' => array_map(fn ($o, $i) => [
            'id' => (string) ($i + 1), 'title' => mb_strlen($o) > 24 ? mb_substr($o, 0, 23).'…' : $o, 'description' => mb_strlen($o) > 24 ? mb_substr($o, 0, 72) : '',
        ], $options, array_keys($options))]]]), 'fallback' => $text];
    }

    /**
     * Which option a reply picks: a native choice ("Title (id)" from the engine), the option number, or its title.
     *
     * @param  list<string>  $options
     */
    public static function choice(string $reply, array $options): ?int
    {
        $reply = trim($reply);
        $candidates = [$reply];
        if (preg_match('/^(.*)\s\(([^()]+)\)$/u', $reply, $m)) {
            $candidates = [$m[2], $m[1], $reply];
        }
        foreach ($candidates as $c) {
            foreach (array_values($options) as $i => $o) {
                $o = trim((string) $o);
                if ($c === (string) ($i + 1) || mb_strtolower($c) === mb_strtolower($o) || (mb_strlen($o) > 24 && mb_strtolower($c) === mb_strtolower(mb_substr($o, 0, 23).'…'))) {
                    return $i;
                }
            }
        }

        return null;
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
