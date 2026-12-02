<?php

namespace App\Support\Flows;

use App\Support\Messaging\TemplateRenderer;

/** Builder test mode: records what would happen; nothing is sent or changed. */
class SimIO implements FlowIO
{
    /** @var list<array{kind: string, type?: string, text: string}> */
    public array $out = [];

    /** @var array<string, string> */
    private array $fields = [];

    public function send(array $payload): void
    {
        $text = match ($payload['type']) {
            'text' => (string) $payload['text'],
            'poll' => '📊 '.$payload['poll']['name']."\n".implode("\n", array_map(fn ($o) => '○ '.$o, $payload['poll']['options'])),
            'location' => '📍 '.($payload['location']['name'] ?? __('Location')),
            'contact' => '👤 '.$payload['contact']['name'],
            'interactive' => (string) $payload['fallback'],
            default => '['.$payload['type'].'] '.($payload['caption'] ?? ''),
        };
        $this->out[] = ['kind' => 'bot', 'type' => $payload['type'], 'text' => $text];
    }

    public function variables(array $vars): array
    {
        return [...TemplateRenderer::variables(null), 'name' => 'Test User', 'first_name' => 'Test', 'phone' => '+91 98765 43210', ...$this->fields, ...$vars];
    }

    public function action(array $d): void
    {
        if (! empty($d['set_field']['key'])) {
            $this->fields[(string) $d['set_field']['key']] = (string) ($d['set_field']['value'] ?? '');
            $this->note(__('Saved :key = ":value"', ['key' => $d['set_field']['key'], 'value' => $d['set_field']['value'] ?? '']));
        }
        if (! empty($d['add_tags']) || ! empty($d['remove_tags']) || ! empty($d['stage_id'])) {
            $this->note(__('Contact updated (tags / stage)'));
        }
    }

    public function handoff(?int $assignTo): void
    {
        $this->note(__('Handed over to Live Chat'));
    }

    public function http(string $method, string $url, array $headers, ?string $body): array
    {
        $this->note(__('HTTP :method :url skipped in test mode (treated as success)', ['method' => strtoupper($method), 'url' => mb_substr($url, 0, 80)]));

        return ['ok' => true, 'json' => []];
    }

    public function webhook(string $url, array $vars): void
    {
        $this->note(__('Webhook to :url skipped in test mode', ['url' => mb_substr($url, 0, 80)]));
    }

    public function delay(int $minutes): void
    {
        $this->note(__('Waits :n min (press Continue)', ['n' => $minutes]));
    }

    public function hit(string $nodeId): void {}

    public function ai(string $prompt, array $vars): ?string
    {
        $this->note(__('AI reply would be generated here'));

        return null;
    }

    public function contactValue(string $key): ?string
    {
        return $this->fields[$key] ?? ($key === 'name' ? 'Test User' : null);
    }

    public function hasTag(int $tagId): bool
    {
        return false;
    }

    public function isBusinessOpen(): bool
    {
        return true;
    }

    private function note(string $text): void
    {
        $this->out[] = ['kind' => 'note', 'text' => $text];
    }
}
