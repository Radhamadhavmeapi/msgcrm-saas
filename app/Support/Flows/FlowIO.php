<?php

namespace App\Support\Flows;

/** Side effects of running a flow: real (WhatsApp, CRM) or simulated (builder test mode). */
interface FlowIO
{
    /** @param array<string, mixed> $payload */
    public function send(array $payload): void;

    /** @return array<string, string> variables for {{...}} (contact + session vars) */
    public function variables(array $vars): array;

    public function action(array $data): void;

    public function handoff(?int $assignTo): void;

    /** @return array{ok: bool, json: mixed} */
    public function http(string $method, string $url, array $headers, ?string $body): array;

    public function webhook(string $url, array $vars): void;

    public function delay(int $minutes): void;

    public function hit(string $nodeId): void;

    /** @return string|null reply text for the AI node, or null when AI is unavailable */
    public function ai(string $prompt, array $vars): ?string;

    public function contactValue(string $key): ?string;

    public function hasTag(int $tagId): bool;

    public function isBusinessOpen(): bool;
}
