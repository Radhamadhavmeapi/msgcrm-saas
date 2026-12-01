<?php

namespace App\Support\Flows;

/** Checks a graph before publishing; returns human-readable problems (empty = ok). */
class FlowValidator
{
    public const TYPES = ['start', 'message', 'menu', 'question', 'condition', 'action', 'delay', 'handoff', 'http', 'webhook', 'ai', 'jump', 'end'];

    /** @return list<string> */
    public static function problems(array $graph): array
    {
        $nodes = collect($graph['nodes'] ?? []);
        $ids = $nodes->pluck('id')->map(fn ($i) => (string) $i);
        $p = [];

        if ($nodes->count() > 200) {
            $p[] = __('A flow can have at most 200 steps.');
        }
        if ($nodes->where('type', 'start')->count() !== 1) {
            $p[] = __('The flow needs exactly one Start step.');
        }
        foreach ($nodes as $n) {
            $d = $n['data'] ?? [];
            $label = ($d['label'] ?? null) ?: ucfirst((string) ($n['type'] ?? '?'));
            if (! in_array($n['type'] ?? '', self::TYPES, true)) {
                $p[] = __('Unknown step type in ":label".', ['label' => $label]);
            }
            match ($n['type'] ?? '') {
                'message' => blank($d['text'] ?? null) && empty($d['template_id']) && empty($d['media_id']) ? $p[] = __('":label" has no message.', ['label' => $label]) : null,
                'menu' => count($d['options'] ?? []) < 2 || blank($d['text'] ?? null) ? $p[] = __('":label" needs a question and at least two options.', ['label' => $label]) : null,
                'question' => blank($d['text'] ?? null) ? $p[] = __('":label" has no question.', ['label' => $label]) : null,
                'http', 'webhook' => ! preg_match('#^https?://#i', (string) ($d['url'] ?? '')) ? $p[] = __('":label" needs an http(s) URL.', ['label' => $label]) : null,
                'delay' => (int) ($d['minutes'] ?? 0) < 1 ? $p[] = __('":label" needs a delay of at least 1 minute.', ['label' => $label]) : null,
                'jump' => empty($d['flow_id']) ? $p[] = __('":label" must point to another flow.', ['label' => $label]) : null,
                default => null,
            };
        }
        foreach ($graph['edges'] ?? [] as $e) {
            if (! $ids->contains((string) ($e['source'] ?? '')) || ! $ids->contains((string) ($e['target'] ?? ''))) {
                $p[] = __('A connection points to a step that no longer exists.');
                break;
            }
        }
        $start = $nodes->firstWhere('type', 'start');
        if ($start && ! collect($graph['edges'] ?? [])->contains(fn ($e) => (string) $e['source'] === (string) $start['id'])) {
            $p[] = __('Connect the Start step to the first step.');
        }

        return array_values(array_unique($p));
    }
}
