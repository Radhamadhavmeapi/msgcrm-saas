<?php

namespace App\Support\Messaging;

use RuntimeException;

/**
 * A message's attachment (image / document / video / audio) could not be sent. The message is then NOT sent at all
 * (never the text alone): the recipient is marked failed with this reason.
 */
class AttachmentError extends RuntimeException
{
    public const PREFIX = 'Attachment could not be sent: ';

    public static function missing(): self
    {
        return new self(self::PREFIX.'the file was deleted from the media library.');
    }

    /** The engine's error code for a media send, as a reason people understand. */
    public static function fromEngine(string $code, int $status = 0): self
    {
        $reason = match (true) {
            $code === 'media_too_large' => 'the file is larger than WhatsApp allows.',
            $code === 'media_fetch_failed_404' => 'the file was not found on the server (404).',
            in_array($code, ['media_fetch_failed_403', 'media_fetch_failed_401'], true) => 'the download link expired.',
            str_starts_with($code, 'media_fetch_failed') => 'the file could not be downloaded ('.substr($code, 19).').',
            in_array($code, ['invalid_media_url', 'media_origin_not_allowed'], true) => 'the file link is not valid.',
            $code === 'engine_timeout' => 'uploading it to WhatsApp took too long.',
            default => 'WhatsApp rejected it ('.mb_substr($code, 0, 60).').',
        };

        return new self(self::PREFIX.$reason, $status);
    }

    public static function is(string $error): bool
    {
        return str_starts_with($error, self::PREFIX);
    }
}
