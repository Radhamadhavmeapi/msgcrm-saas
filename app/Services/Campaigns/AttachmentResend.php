<?php

namespace App\Services\Campaigns;

use App\Jobs\ResendCampaignAttachment;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\Media;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Services\WhatsAppEngine;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/**
 * Recipients of a campaign whose message went out as text only although the campaign's message has a file (buttons /
 * list templates used to drop their attachment). Nothing is resent by itself: the campaign page offers "Resend attachment
 * to recipients who got text only", and the owner decides. Each recipient gets the file at most once (source attach_resend).
 */
class AttachmentResend
{
    public const SOURCE = 'attach_resend';

    /** Recipient statuses after their message went out (receipts and replies move them on from "sent"). */
    public const GOT_MESSAGE = ['sent', 'waiting', 'delivered', 'read', 'replied'];

    /** The file the campaign's message carries now (its template's attachment, or the free-text message's file). */
    public static function attachment(Campaign $c): ?Media
    {
        if ($c->kind === 'drip' || $c->variants) {
            return null;
        }
        $id = $c->template_id ? MessageTemplate::withTrashed()->whereKey($c->template_id)->value('media_id') : ($c->content['media_id'] ?? null);
        $media = $id ? Media::find($id) : null;

        return $media && in_array($media->kind, ['image', 'video', 'document'], true) ? $media : null;
    }

    /** Recipients that got the message without its file and were not sent it since. */
    public static function candidates(Campaign $c): Builder
    {
        return CampaignRecipient::where('campaign_id', $c->id)->whereIn('status', self::GOT_MESSAGE)->whereNotNull('message_id')
            ->whereIn('message_id', Message::where('campaign_id', $c->id)->where('direction', 'out')->whereNull('media_id')
                ->whereNotIn('type', WhatsAppEngine::MEDIA_TYPES)->select('id'))
            ->whereNotIn('phone', Message::where('campaign_id', $c->id)->where('source', self::SOURCE)->select('remote_phone'));
    }

    /** For the campaign page: null when there is nothing to offer. @return array{count: int, file: string, kind: string, running: bool}|null */
    public static function offer(Campaign $c): ?array
    {
        if ($c->isActive() || ! ($media = self::attachment($c))) {
            return null;
        }
        $count = self::candidates($c)->count();

        return $count > 0 ? ['count' => $count, 'file' => (string) $media->original_name, 'kind' => (string) $media->kind, 'running' => self::running($c)] : null;
    }

    public static function running(Campaign $c): bool
    {
        return Cache::has(self::lockKey($c->id));
    }

    /** Start sending (one recipient at a time, with the campaign's delay). False when already running or nothing to send. */
    public static function start(Campaign $c): bool
    {
        if (! self::attachment($c) || ! self::candidates($c)->exists() || ! Cache::add(self::lockKey($c->id), true, now()->addHours(6))) {
            return false;
        }
        ResendCampaignAttachment::dispatch($c->id, 0);

        return true;
    }

    public static function finish(int $campaignId): void
    {
        Cache::forget(self::lockKey($campaignId));
    }

    public static function lockKey(int $campaignId): string
    {
        return 'campaign-attach-resend:'.$campaignId;
    }
}
