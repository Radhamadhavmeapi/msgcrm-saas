<?php

namespace App\Support\Ai;

use App\Models\Contact;
use App\Models\KnowledgeChunk;
use App\Models\Message;
use App\Models\Workspace;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Provider-neutral AI access (admin chooses Anthropic or OpenAI in Settings -> AI). Plan-gated
 * ("ai" feature) and limited by monthly tokens per workspace; every call is metered in ai_usage.
 */
class Ai
{
    public const ANTHROPIC_DEFAULT_MODEL = 'claude-opus-5-5';

    public const ANTHROPIC_VERSION = '2026-10-21';

    public const OPENAI_DEFAULT_MODEL = 'gpt-4o-mini';

    public const OPENAI_EMBEDDING_MODEL = 'text-embedding-3-small';

    public function configured(): bool
    {
        return in_array(Settings::get('ai.provider'), ['anthropic', 'openai'], true) && filled(Settings::get('ai.api_key'));
    }

    public function provider(): string
    {
        return (string) Settings::get('ai.provider');
    }

    public function model(): string
    {
        return (string) (Settings::get('ai.model') ?: ($this->provider() === 'anthropic' ? self::ANTHROPIC_DEFAULT_MODEL : self::OPENAI_DEFAULT_MODEL));
    }

    public function planAllows(Workspace $ws): bool
    {
        return $ws->hasFeature('ai');
    }

    /** @return array{used: int, limit: int|null} tokens this calendar month */
    public function usage(Workspace $ws): array
    {
        $used = (int) DB::table('ai_usage')->where('workspace_id', $ws->id)->where('created_at', '>=', now()->startOfMonth())->sum(DB::raw('input_tokens + output_tokens'));
        $limit = $ws->plan || array_key_exists('max_ai_tokens_month', $ws->feature_overrides['limits'] ?? []) ? $ws->limit('max_ai_tokens_month') : Settings::get('ai.default_monthly_tokens');

        return ['used' => $used, 'limit' => $limit === null ? null : (int) $limit];
    }

    /** Why AI cannot be used right now, or null when it can. */
    public function unavailableReason(Workspace $ws): ?string
    {
        return match (true) {
            ! $this->configured() => __('AI is not set up on this platform yet.'),
            ! $this->planAllows($ws) => __('AI is not included in your plan.'),
            ($u = $this->usage($ws))['limit'] !== null && $u['used'] >= $u['limit'] => __('This month\'s AI allowance is used up.'),
            default => null,
        };
    }

    /**
     * One completion. $messages = [['role' => 'user'|'assistant', 'content' => '...'], ...]
     *
     * @throws AiException
     */
    public function complete(Workspace $ws, string $system, array $messages, string $purpose, int $maxTokens = 1024): string
    {
        if ($reason = $this->unavailableReason($ws)) {
            throw new AiException($reason);
        }

        $key = (string) Settings::get('ai.api_key');
        $model = $this->model();

        try {
            if ($this->provider() === 'anthropic') {
                $res = Http::timeout(60)->withHeaders(['x-api-key' => $key, 'anthropic-version' => self::ANTHROPIC_VERSION])->acceptJson()
                    ->post('https://api.anthropic.com/v1/messages', [
                        'model' => $model,
                        'max_tokens' => $maxTokens,
                        'system' => $system,
                        'messages' => $messages,
                        'output_config' => ['effort' => 'low'], // short chat replies and rewrites
                    ]);
                $res->throw();
                if ($res->json('stop_reason') === 'refusal') {
                    throw new AiException(__('The AI declined this request.'));
                }
                $text = collect($res->json('content') ?? [])->where('type', 'text')->pluck('text')->implode('');
                $in = (int) $res->json('usage.input_tokens');
                $out = (int) $res->json('usage.output_tokens');
            } else {
                $res = Http::timeout(60)->withToken($key)->acceptJson()->post('https://api.openai.com/v1/chat/completions', [
                    'model' => $model,
                    'max_tokens' => $maxTokens,
                    'messages' => [['role' => 'system', 'content' => $system], ...$messages],
                ]);
                $res->throw();
                $text = (string) $res->json('choices.0.message.content');
                $in = (int) $res->json('usage.prompt_tokens');
                $out = (int) $res->json('usage.completion_tokens');
            }
        } catch (AiException $e) {
            throw $e;
        } catch (Throwable $e) {
            report($e);
            throw new AiException(__('The AI service did not respond. Please try again.'));
        }

        DB::table('ai_usage')->insert(['workspace_id' => $ws->id, 'purpose' => $purpose, 'model' => mb_substr($model, 0, 80), 'input_tokens' => $in, 'output_tokens' => $out, 'created_at' => now()]);

        return trim($text);
    }

    /** Embeddings (OpenAI only; Anthropic has no embeddings API -> keyword search is used). @return list<list<float>>|null */
    public function embed(Workspace $ws, array $texts): ?array
    {
        if ($this->provider() !== 'openai' || $this->unavailableReason($ws) || $texts === []) {
            return null;
        }

        try {
            $res = Http::timeout(60)->withToken((string) Settings::get('ai.api_key'))->acceptJson()
                ->post('https://api.openai.com/v1/embeddings', ['model' => self::OPENAI_EMBEDDING_MODEL, 'input' => array_values($texts)]);
            $res->throw();
            DB::table('ai_usage')->insert(['workspace_id' => $ws->id, 'purpose' => 'embedding', 'model' => self::OPENAI_EMBEDDING_MODEL, 'input_tokens' => (int) $res->json('usage.prompt_tokens'), 'output_tokens' => 0, 'created_at' => now()]);

            return collect($res->json('data'))->sortBy('index')->pluck('embedding')->values()->all();
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /** Most relevant knowledge-base passages for a question (current workspace). @return list<string> */
    public function retrieve(Workspace $ws, string $question, int $k = 4): array
    {
        $chunks = KnowledgeChunk::query()->latest('id')->limit(3000)->get(['id', 'content', 'embedding']);

        if ($chunks->isEmpty()) {
            return [];
        }

        $qv = $chunks->whereNotNull('embedding')->isNotEmpty() ? ($this->embed($ws, [$question])[0] ?? null) : null;
        $terms = array_values(array_filter(array_unique(preg_split('/[^\pL\pN]+/u', mb_strtolower($question)) ?: []), fn ($w) => mb_strlen($w) > 2));

        return $chunks->map(function ($c) use ($qv, $terms) {
            if ($qv && $c->embedding) {
                $v = json_decode($c->embedding, true);
                $dot = $na = $nb = 0.0;
                foreach ($v as $i => $x) {
                    $dot += $x * ($qv[$i] ?? 0);
                    $na += $x * $x;
                    $nb += ($qv[$i] ?? 0) ** 2;
                }
                $score = $na && $nb ? $dot / sqrt($na * $nb) : 0;
            } else {
                $text = mb_strtolower($c->content);
                $score = 0;
                foreach ($terms as $t) {
                    $score += min(3, substr_count($text, $t));
                }
            }

            return ['score' => $score, 'content' => $c->content];
        })->where('score', '>', 0)->sortByDesc('score')->take($k)->pluck('content')->values()->all();
    }

    /**
     * Customer-facing answer grounded in the knowledge base. Returns ['reply' => ?string,
     * 'confidence' => float]; reply is null when the model is unsure (hand over to a human).
     *
     * @param  array<string, mixed>  $persona  name, tone, language, instructions
     * @return array{reply: ?string, confidence: float}
     */
    public function answer(Workspace $ws, string $question, array $history, array $persona): array
    {
        $context = $this->retrieve($ws, $question);
        $system = implode("\n", array_filter([
            'You are '.($persona['name'] ?? 'the assistant').' replying on WhatsApp for the business "'.$ws->name.'".',
            'Tone: '.($persona['tone'] ?? 'friendly and concise').'. Reply in '.($persona['language'] ?? 'the customer\'s language (Hindi, English or Hinglish as they write)').'.',
            filled($persona['instructions'] ?? null) ? 'Business instructions: '.$persona['instructions'] : null,
            'Answer only from the business information below and the conversation. If the information does not cover the question, or the customer wants a person, a refund, a complaint resolved, or anything risky, do not guess.',
            'Keep replies under 80 words, plain text with WhatsApp formatting (*bold*). Never invent prices, dates or policies.',
            'Respond with JSON only: {"reply": "<message to send>", "confidence": <0.0-1.0 how sure you are the reply is correct and complete>}',
            '',
            'Business information:',
            $context ? implode("\n---\n", $context) : '(none provided)',
        ], fn ($l) => $l !== null));

        $raw = $this->complete($ws, $system, [...$history, ['role' => 'user', 'content' => $question]], 'auto_reply', 600);

        if (! preg_match('/\{.*\}/s', $raw, $m) || ! is_array($json = json_decode($m[0], true))) {
            return ['reply' => null, 'confidence' => 0.0];
        }

        $reply = trim((string) ($json['reply'] ?? ''));

        return ['reply' => $reply !== '' ? mb_substr($reply, 0, 1500) : null, 'confidence' => max(0.0, min(1.0, (float) ($json['confidence'] ?? 0)))];
    }

    /** Writing assistant: rewrite / shorten / translate / Hinglish / friendlier / more formal. */
    public function assist(Workspace $ws, string $action, string $text, ?string $language = null): string
    {
        $task = match ($action) {
            'shorten' => 'Make this WhatsApp message shorter and clearer, keeping all key facts.',
            'translate' => 'Translate this WhatsApp message into '.($language ?: 'Hindi').'. Keep {{variables}}, *bold* and emojis unchanged.',
            'hinglish' => 'Rewrite this WhatsApp message in natural Hinglish (Hindi written in Latin letters, mixed with English as Indians text).',
            'friendly' => 'Rewrite this WhatsApp message to sound warmer and friendlier.',
            'formal' => 'Rewrite this WhatsApp message to sound more professional.',
            'fix' => 'Fix spelling and grammar in this WhatsApp message without changing its meaning or tone.',
            default => 'Improve this WhatsApp message: clear, engaging, natural.',
        };

        return $this->complete($ws, $task.' Keep any {{placeholders}} and {spin|tax} exactly as they are. Return only the new message text, nothing else.', [['role' => 'user', 'content' => $text]], 'assist', 800);
    }

    /** Short summary of a contact's recent conversation for the CRM profile. */
    public function summarize(Workspace $ws, Contact $contact): string
    {
        $lines = Message::where(fn ($q) => $q->where('contact_id', $contact->id)->orWhere('remote_phone', $contact->phone))
            ->latest('id')->limit(60)->get()->reverse()
            ->map(fn (Message $m) => ($m->direction === 'in' ? 'Customer' : 'Business').': '.mb_substr((string) $m->body, 0, 400))->implode("\n");

        if ($lines === '') {
            throw new AiException(__('There are no messages to summarise yet.'));
        }

        return $this->complete($ws, 'Summarise this WhatsApp conversation for a sales/support team in 3-5 short bullet points: what the customer wants, what was promised, open questions, and sentiment. Plain text, "- " bullets.', [['role' => 'user', 'content' => $lines]], 'summary', 500);
    }

    /** AI node in chatbot flows: reply to the customer's last message, or null to take the fallback path. */
    public function flowReply(Workspace $ws, string $prompt, string $phone, ?Contact $contact): ?string
    {
        if ($this->unavailableReason($ws)) {
            return null;
        }

        try {
            $last = Message::where('remote_phone', $phone)->where('direction', 'in')->latest('id')->value('body');
            $r = $this->answer($ws, (string) $last, [], ['instructions' => $prompt]);

            return $r['confidence'] >= 0.5 ? $r['reply'] : null;
        } catch (Throwable) {
            return null;
        }
    }
}
