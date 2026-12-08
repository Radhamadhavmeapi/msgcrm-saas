<?php

namespace App\Support\Contacts;

use App\Jobs\FetchContactIdentity;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\WaNumber;
use App\Services\WhatsAppEngine;
use App\Support\Safety\Safety;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * A contact's WhatsApp identity in Live Chat: profile photo (cached on our disk), business profile and
 * About. Looked up only for chats Live Chat shows, through the chat's own number, at most every 7 days
 * (a hidden photo or a failed lookup also waits 7 days). Privacy settings are respected: what WhatsApp
 * does not show us is simply not stored.
 */
class ContactIdentity
{
    public const REFRESH_DAYS = 7;

    public const MAX_PHOTO_BYTES = 2 * 1024 * 1024;

    public static function photoDue(Contact $c): bool
    {
        return ! $c->wa_photo_checked_at || $c->wa_photo_checked_at->lt(now()->subDays(self::REFRESH_DAYS));
    }

    public static function profileDue(Contact $c): bool
    {
        return ! $c->wa_profile_checked_at || $c->wa_profile_checked_at->lt(now()->subDays(self::REFRESH_DAYS));
    }

    /** Queue a lookup for a shown chat when due (photo always; business + About when the chat is opened). */
    public static function queue(Conversation $conv, bool $profile = false): bool
    {
        $c = $conv->contact;
        $n = $conv->number;
        if (! $c || ! $n || $n->status !== 'connected') {
            return false;
        }
        $photo = self::photoDue($c);
        $profile = $profile && self::profileDue($c);
        if (! $photo && ! $profile) {
            return false;
        }
        // Claim the slot now, so a list re-render never queues the same contact twice.
        $c->forceFill(array_filter(['wa_photo_checked_at' => $photo ? now() : null, 'wa_profile_checked_at' => $profile ? now() : null]))->saveQuietly();
        FetchContactIdentity::dispatch($c->id, $n->id, $photo, $profile);

        return true;
    }

    public static function fetch(Contact $c, WaNumber $n, WhatsAppEngine $engine, bool $photo, bool $profile): void
    {
        $info = $engine->contactInfo($n, $c->phone, $profile);
        $now = now();

        if ($photo) {
            $path = null;
            $hash = null;
            if (! empty($info['photo_url']) && ($bytes = self::download((string) $info['photo_url']))) {
                $path = 'contact-photos/'.$c->workspace_id.'/'.$c->id.'.jpg';
                Storage::disk('local')->put($path, $bytes);
                $hash = Safety::photoHash($bytes);
            } elseif ($c->wa_photo_path) {
                Storage::disk('local')->delete($c->wa_photo_path); // removed or hidden now: back to initials
            }
            // Profile photo changed (perceptual hash differs clearly, or removed): Settings → Safety → change history.
            if ($c->wa_photo_hash && ($hash === null ? $path === null : Safety::hamming($c->wa_photo_hash, $hash) > 6)) {
                Safety::recordChange($c, 'photo', $c->wa_photo_hash, $hash);
            }
            $c->forceFill(['wa_photo_path' => $path, 'wa_photo_hash' => $hash, 'wa_photo_checked_at' => $now]);
        }
        if ($profile) {
            $c->forceFill([
                'wa_business' => $info['is_business'] ?? null,
                'wa_business_info' => ! empty($info['business']) ? array_filter((array) $info['business'], fn ($v) => $v !== null && $v !== '') : null,
                'wa_about' => isset($info['about']) ? mb_substr((string) $info['about'], 0, 500) : null,
                'wa_profile_checked_at' => $now,
            ]);
        }
        $c->saveQuietly();
    }

    /** Only WhatsApp's own picture host, only images, at most 2 MB. */
    private static function download(string $url): ?string
    {
        $host = (string) parse_url($url, PHP_URL_HOST);
        if (parse_url($url, PHP_URL_SCHEME) !== 'https' || ! preg_match('/(^|\.)(whatsapp\.net|whatsapp\.com|fbcdn\.net)$/', $host)) {
            return null;
        }
        try {
            $r = Http::timeout(10)->withOptions(['allow_redirects' => false])->get($url);
        } catch (Throwable) {
            return null;
        }
        $body = $r->body();
        if (! $r->ok() || ! str_starts_with((string) $r->header('Content-Type'), 'image/') || $body === '' || strlen($body) > self::MAX_PHOTO_BYTES) {
            return null;
        }

        return $body;
    }

    /** @return array{wa_name: ?string, photo: ?string, business: bool} */
    public static function card(?Contact $c, ?string $fallbackWaName = null): array
    {
        return [
            'wa_name' => $c?->wa_name ?: $fallbackWaName,
            'photo' => $c?->wa_photo_path ? route('inbox.contact-photo', ['contact' => $c->id, 'v' => $c->wa_photo_checked_at?->getTimestamp()]) : null,
            'business' => (bool) $c?->wa_business,
        ];
    }
}
