<?php

namespace App\Support\Messaging;

use App\Models\Contact;
use App\Models\Media;
use App\Models\MessageTemplate;
use App\Models\Sticker;

/** Builds the engine's /messages body (type + content) from a template or free text. */
class OutboundPayload
{
    /** @return array<string, mixed> */
    public static function fromTemplate(MessageTemplate $template, ?Contact $contact = null, array $extra = [], array $context = []): array
    {
        $vars = TemplateRenderer::variables($contact, $extra, $context);
        $text = TemplateRenderer::render($template->body, $vars);
        $p = $template->payload ?? [];

        return match ($template->type) {
            'text' => ['type' => 'text', 'text' => $text],
            'image' => Sticker::isSticker($template->media) && trim($text) === '' ? self::sticker($template->media) : ['type' => 'image', 'media' => self::media($template->media), 'caption' => $text ?: null],
            'video', 'document' => ['type' => $template->type, 'media' => self::media($template->media), 'caption' => $text ?: null],
            'audio' => ['type' => 'audio', 'media' => self::media($template->media)],
            'location' => ['type' => 'location', 'location' => ['lat' => (float) ($p['lat'] ?? 0), 'lng' => (float) ($p['lng'] ?? 0), 'name' => $p['name'] ?? null, 'address' => $p['address'] ?? null]],
            'contact' => ['type' => 'contact', 'contact' => ['name' => (string) ($p['name'] ?? ''), 'phone' => (string) ($p['phone'] ?? '')]],
            'poll' => ['type' => 'poll', 'poll' => ['name' => TemplateRenderer::render((string) ($p['question'] ?? ''), $vars), 'options' => array_values($p['options'] ?? []), 'selectable' => (int) ($p['selectable'] ?? 1)]],
            // Buttons / list / CTA may carry an attachment: it goes out first, the menu right after (never the menu alone).
            'buttons', 'cta', 'list' => [...Interactive::payload($template->type, $text, $p), ...($template->media_id ? ['attachment' => self::forMedia(self::required($template->media_id, $template->media))] : [])],
        };
    }

    /** @return array<string, mixed> */
    public static function text(string $text, ?Contact $contact = null, ?Media $media = null, array $context = []): array
    {
        $rendered = TemplateRenderer::render($text, TemplateRenderer::variables($contact, [], $context));

        if ($media && Sticker::isSticker($media) && trim($rendered) === '') {
            return self::sticker($media); // a library sticker (quick replies, flows) goes out as a real sticker
        }
        if ($media) {
            return $media->kind === 'audio'
                ? ['type' => 'audio', 'media' => self::media($media)]
                : ['type' => $media->kind, 'media' => self::media($media), 'caption' => $rendered ?: null];
        }

        return ['type' => 'text', 'text' => $rendered];
    }

    /** Mark a recorded Ogg/Opus clip as a voice note (WhatsApp plays only Opus as one). @return array<string, mixed> */
    public static function voice(array $payload, bool $voice): array
    {
        $mime = strtolower((string) ($payload['media']['mime'] ?? ''));

        return $voice && ($payload['type'] ?? '') === 'audio' && (str_contains($mime, 'ogg') || str_contains($mime, 'opus')) ? [...$payload, 'ptt' => true] : $payload;
    }

    /** A media message with an already-rendered caption. @return array<string, mixed> */
    public static function forMedia(Media $media, ?string $caption = null): array
    {
        if (! $caption && Sticker::isSticker($media)) {
            return self::sticker($media);
        }

        return $media->kind === 'audio'
            ? ['type' => 'audio', 'media' => self::media($media)]
            : ['type' => $media->kind, 'media' => self::media($media), 'caption' => $caption ?: null];
    }

    /** Short preview text stored on the message row. */
    public static function summary(array $payload): string
    {
        return match ($payload['type']) {
            'text' => $payload['text'],
            'location' => '📍 '.($payload['location']['name'] ?? 'Location'),
            'contact' => '👤 '.$payload['contact']['name'],
            'poll' => '📊 '.$payload['poll']['name'],
            'interactive' => $payload['fallback'],
            default => trim(($payload['caption'] ?? '') ?: '['.$payload['type'].']'),
        };
    }

    /** A library sticker as a real WhatsApp sticker. @return array<string, mixed> */
    public static function sticker(Media $media): array
    {
        return ['type' => 'sticker', 'media' => self::media($media)];
    }

    /** @return array<string, string|null> */
    private static function media(?Media $media): array
    {
        if (! $media) {
            throw AttachmentError::missing();
        }

        // 'id' is for our own records (Message.media_id); the engine ignores it. 60 min: a long campaign tick still finds it valid.
        return ['url' => $media->engineUrl(60), 'mime' => $media->mime, 'file_name' => $media->original_name, 'id' => $media->id];
    }

    /**
     * The media a message refers to; an id whose file is gone throws (the message is not sent as text alone).
     *
     * @throws AttachmentError
     */
    public static function required(?int $id, ?Media $loaded = null): ?Media
    {
        if (! $id) {
            return null;
        }

        return $loaded ?? Media::find($id) ?? throw AttachmentError::missing();
    }

    /** The media library id of the file a payload sends (its attachment for buttons / lists), if any. */
    public static function mediaId(array $payload): ?int
    {
        $id = $payload['media']['id'] ?? $payload['attachment']['media']['id'] ?? null;

        return $id ? (int) $id : null;
    }
}
