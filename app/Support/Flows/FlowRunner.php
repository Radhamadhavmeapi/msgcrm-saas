<?php

namespace App\Support\Flows;

use App\Models\Flow;
use App\Models\MessageTemplate;
use App\Support\Messaging\AttachmentError;
use App\Support\Messaging\Interactive;
use App\Support\Messaging\OutboundPayload;
use App\Support\Messaging\TemplateRenderer;
use App\Support\Phone;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

/**
 * Walks a flow graph (React Flow JSON: nodes + edges). Stateless apart from $state, which the
 * caller stores (FlowSession) or keeps client-side (test mode).
 *
 * state = ['node' => current node id, 'wait' => null|question|menu|delay, 'vars' => [...], 'attempts' => int, 'done' => null|completed|handoff|exited]
 */
class FlowRunner
{
    private const MAX_STEPS = 60;

    /** @var array<string, array<string, mixed>> */
    private array $nodes = [];

    /** @var array<string, string> "source|handle" => target */
    private array $edges = [];

    public function __construct(array $graph, private readonly ?Flow $flow = null)
    {
        foreach ($graph['nodes'] ?? [] as $n) {
            $this->nodes[(string) $n['id']] = $n;
        }
        foreach ($graph['edges'] ?? [] as $e) {
            $this->edges[$e['source'].'|'.($e['sourceHandle'] ?? 'next')] = (string) $e['target'];
        }
    }

    public function startNode(): ?string
    {
        foreach ($this->nodes as $id => $n) {
            if (($n['type'] ?? '') === 'start') {
                return $id;
            }
        }

        return null;
    }

    /** @return array<string, mixed> */
    public function start(FlowIO $io, array $vars = []): array
    {
        $state = ['node' => null, 'wait' => null, 'vars' => $vars, 'attempts' => 0, 'done' => null];
        $start = $this->startNode();

        if (! $start) {
            return [...$state, 'done' => 'completed'];
        }

        $io->hit($start);

        return $this->run($this->next($start), $state, $io);
    }

    /** Continue a waiting session with the customer's reply. @return array<string, mixed> */
    public function input(array $state, string $text, FlowIO $io): array
    {
        $node = $this->nodes[$state['node'] ?? ''] ?? null;

        if (! $node || $state['wait'] === null || $state['wait'] === 'delay') {
            return $state;
        }

        $d = $node['data'] ?? [];
        $text = trim($text);

        if ($state['wait'] === 'menu') {
            $options = array_values($d['options'] ?? []);
            // The native button / list choice ("Title (id)"), its number or its title: all the same choice.
            $i = Interactive::choice($text, array_map(fn ($o) => (string) ($o['label'] ?? ''), $options));
            $pick = $i === null ? null : $options[$i];

            if (! $pick) {
                if (($state['attempts'] ?? 0) >= 1) {
                    $fallback = $this->next($node['id'], 'fallback');

                    return $fallback ? $this->run($fallback, [...$state, 'wait' => null, 'attempts' => 0], $io) : [...$state, 'wait' => null, 'done' => 'completed'];
                }
                $io->send(OutboundPayload::text(__('Please reply with a number from 1 to :n.', ['n' => count($options)])."\n\n".$this->menuText($d, $state, $io)));

                return [...$state, 'attempts' => ($state['attempts'] ?? 0) + 1];
            }

            $vars = $state['vars'];
            if (! empty($d['save_to'])) {
                $vars = $this->save($d['save_to'], (string) $pick['label'], $vars, $io);
            }

            return $this->run($this->next($node['id'], (string) $pick['id']), [...$state, 'vars' => $vars, 'wait' => null, 'attempts' => 0], $io);
        }

        // question
        [$ok, $value] = self::validate($text, (string) ($d['validation'] ?? 'text'));
        if (! $ok) {
            if (($state['attempts'] ?? 0) >= 2) {
                $io->send(OutboundPayload::text(__('Sorry, I could not understand that. A team member will help you.')));
                $io->handoff(null);

                return [...$state, 'wait' => null, 'done' => 'handoff'];
            }
            $io->send(OutboundPayload::text($this->render((string) ($d['error_text'] ?? '') ?: __('That does not look right. Please try again.'), $state, $io)));

            return [...$state, 'attempts' => ($state['attempts'] ?? 0) + 1];
        }

        $vars = ! empty($d['save_to']) ? $this->save((string) $d['save_to'], $value, $state['vars'], $io) : $state['vars'];

        return $this->run($this->next($node['id']), [...$state, 'vars' => $vars, 'wait' => null, 'attempts' => 0], $io);
    }

    /** Resume after a delay node. @return array<string, mixed> */
    public function resume(array $state, FlowIO $io): array
    {
        if (($state['wait'] ?? null) !== 'delay') {
            return $state;
        }

        return $this->run($this->next((string) $state['node']), [...$state, 'wait' => null], $io);
    }

    /** @return array<string, mixed> */
    private function run(?string $id, array $state, FlowIO $io): array
    {
        for ($steps = 0; $id !== null && $steps < self::MAX_STEPS; $steps++) {
            $node = $this->nodes[$id] ?? null;
            if (! $node) {
                break;
            }

            $io->hit($id);
            $state['node'] = $id;
            $d = $node['data'] ?? [];

            switch ($node['type']) {
                case 'message':
                    try {
                        $io->send($this->messagePayload($d, $state, $io));
                    } catch (AttachmentError $e) {
                        Log::warning('flow message not sent', ['node' => $id, 'error' => $e->getMessage()]); // never the text alone
                    }
                    $id = $this->next($id);
                    break;

                case 'menu':
                    // Native reply buttons (≤ 3) or a list (≤ 10); the numbered text menu when WhatsApp refuses it.
                    $io->send(Interactive::menu($this->render((string) ($d['text'] ?? ''), $state, $io), array_map(fn ($o) => (string) ($o['label'] ?? ''), array_values($d['options'] ?? [])), $d['button_text'] ?? null));

                    return [...$state, 'wait' => 'menu', 'attempts' => 0];

                case 'question':
                    $io->send(OutboundPayload::text($this->render((string) ($d['text'] ?? ''), $state, $io)));

                    return [...$state, 'wait' => 'question', 'attempts' => 0];

                case 'condition':
                    $id = $this->next($id, $this->condition($d, $state, $io) ? 'true' : 'false');
                    break;

                case 'action':
                    $io->action($d);
                    if (! empty($d['set_var']['key'])) {
                        $state['vars'][(string) $d['set_var']['key']] = $this->render((string) ($d['set_var']['value'] ?? ''), $state, $io);
                    }
                    $id = $this->next($id);
                    break;

                case 'delay':
                    $io->delay(max(1, (int) ($d['minutes'] ?? 1)));

                    return [...$state, 'wait' => 'delay'];

                case 'handoff':
                    if (filled($d['text'] ?? null)) {
                        $io->send(OutboundPayload::text($this->render((string) $d['text'], $state, $io)));
                    }
                    $io->handoff(! empty($d['assign_to']) ? (int) $d['assign_to'] : null);

                    return [...$state, 'wait' => null, 'done' => 'handoff'];

                case 'http':
                    $headers = [];
                    foreach ($d['headers'] ?? [] as $h) {
                        if (! empty($h['key'])) {
                            $headers[(string) $h['key']] = $this->render((string) ($h['value'] ?? ''), $state, $io);
                        }
                    }
                    $res = $io->http((string) ($d['method'] ?? 'GET'), $this->render((string) ($d['url'] ?? ''), $state, $io), $headers, isset($d['body']) ? $this->render((string) $d['body'], $state, $io) : null);
                    if ($res['ok']) {
                        foreach ($d['save'] ?? [] as $map) {
                            if (! empty($map['path']) && ! empty($map['to'])) {
                                $value = data_get($res['json'], (string) $map['path']);
                                $state['vars'] = $this->save((string) $map['to'], is_scalar($value) ? (string) $value : json_encode($value), $state['vars'], $io);
                            }
                        }
                    }
                    $id = $this->next($id, $res['ok'] ? 'success' : 'failure') ?? ($res['ok'] ? null : $this->next($id, 'success'));
                    break;

                case 'webhook':
                    $io->webhook($this->render((string) ($d['url'] ?? ''), $state, $io), $state['vars']);
                    $id = $this->next($id);
                    break;

                case 'ai':
                    $reply = $io->ai((string) ($d['prompt'] ?? ''), $state['vars']);
                    if ($reply !== null) {
                        $io->send(OutboundPayload::text($reply));
                        $id = $this->next($id);
                    } else {
                        $id = $this->next($id, 'fallback');
                    }
                    break;

                case 'jump':
                    // Jumps are resolved by the engine (another flow); here we finish this one.
                    return [...$state, 'wait' => null, 'done' => 'jump', 'jump' => (int) ($d['flow_id'] ?? 0)];

                case 'end':
                    if (filled($d['text'] ?? null)) {
                        $io->send(OutboundPayload::text($this->render((string) $d['text'], $state, $io)));
                    }

                    return [...$state, 'wait' => null, 'done' => 'completed'];

                default:
                    $id = $this->next($id);
            }
        }

        return [...$state, 'wait' => null, 'done' => 'completed'];
    }

    private function next(string $id, string $handle = 'next'): ?string
    {
        return $this->edges[$id.'|'.$handle] ?? null;
    }

    /** @return array<string, mixed> */
    private function messagePayload(array $d, array $state, FlowIO $io): array
    {
        if (! empty($d['template_id']) && ($tpl = MessageTemplate::with('media')->find($d['template_id']))) {
            return OutboundPayload::fromTemplate($tpl, null, $this->vars($state, $io));
        }

        $media = OutboundPayload::required(! empty($d['media_id']) ? (int) $d['media_id'] : null); // deleted file: error, never the text alone
        $text = $this->render((string) ($d['text'] ?? ''), $state, $io);

        if ($media) {
            return OutboundPayload::forMedia($media, $text);
        }

        return ['type' => 'text', 'text' => $text !== '' ? $text : '…'];
    }

    private function menuText(array $d, array $state, FlowIO $io): string
    {
        $lines = [$this->render((string) ($d['text'] ?? ''), $state, $io), ''];
        foreach (array_values($d['options'] ?? []) as $i => $o) {
            $lines[] = ($i + 1).'. '.($o['label'] ?? '');
        }

        return trim(implode("\n", $lines));
    }

    private function condition(array $d, array $state, FlowIO $io): bool
    {
        $results = [];
        foreach ($d['rules'] ?? [] as $r) {
            $subject = (string) ($r['subject'] ?? 'var');
            $value = (string) ($r['value'] ?? '');
            $results[] = match ($subject) {
                'tag' => $io->hasTag((int) $value) === (($r['op'] ?? 'has') !== 'not_has'),
                'business_hours' => $io->isBusinessOpen() === (($r['op'] ?? 'open') === 'open'),
                'time' => self::compare(CarbonImmutable::now((string) ($r['timezone'] ?? 'Asia/Kolkata'))->format('H:i'), (string) ($r['op'] ?? 'gt'), $value),
                'field' => self::compare($io->contactValue((string) ($r['key'] ?? '')), (string) ($r['op'] ?? 'eq'), $value),
                default => self::compare(isset($state['vars'][$r['key'] ?? '']) ? (string) $state['vars'][$r['key']] : null, (string) ($r['op'] ?? 'eq'), $value),
            };
        }

        if ($results === []) {
            return true;
        }

        return ($d['match'] ?? 'all') === 'any' ? in_array(true, $results, true) : ! in_array(false, $results, true);
    }

    public static function compare(?string $a, string $op, string $b): bool
    {
        return match ($op) {
            'exists' => $a !== null && $a !== '',
            'empty' => $a === null || $a === '',
            'neq' => mb_strtolower((string) $a) !== mb_strtolower($b),
            'contains' => $a !== null && str_contains(mb_strtolower($a), mb_strtolower($b)),
            'gt' => is_numeric($a) && is_numeric($b) ? $a + 0 > $b + 0 : strcmp((string) $a, $b) > 0,
            'lt' => is_numeric($a) && is_numeric($b) ? $a + 0 < $b + 0 : strcmp((string) $a, $b) < 0,
            default => mb_strtolower((string) $a) === mb_strtolower($b),
        };
    }

    /** @return array{0: bool, 1: string} */
    public static function validate(string $text, string $type): array
    {
        return match ($type) {
            'number' => [is_numeric(str_replace(',', '', $text)), str_replace(',', '', $text)],
            'email' => [(bool) filter_var($text, FILTER_VALIDATE_EMAIL), mb_strtolower($text)],
            'phone' => ($p = Phone::normalize($text)) ? [true, $p] : [false, $text],
            'date' => ($ts = strtotime(str_replace('/', '-', $text))) ? [true, date('Y-m-d', $ts)] : [false, $text],
            default => [$text !== '' && mb_strlen($text) <= 1000, $text],
        };
    }

    private function save(string $to, string $value, array $vars, FlowIO $io): array
    {
        if (str_starts_with($to, 'var.')) {
            $vars[substr($to, 4)] = $value;
        } else {
            $io->action(['set_field' => ['key' => $to, 'value' => $value]]);
            $vars[$to] = $value;
        }

        return $vars;
    }

    /** @return array<string, string> */
    private function vars(array $state, FlowIO $io): array
    {
        $out = [];
        foreach ($state['vars'] ?? [] as $k => $v) {
            $out['var.'.$k] = is_scalar($v) ? (string) $v : '';
        }

        return $io->variables($out);
    }

    private function render(string $text, array $state, FlowIO $io): string
    {
        return TemplateRenderer::render($text, $this->vars($state, $io));
    }
}
