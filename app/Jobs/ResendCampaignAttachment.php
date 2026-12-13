<?php

namespace App\Jobs;

use App\Models\Campaign;
use App\Models\WaNumber;
use App\Services\Campaigns\AttachmentResend;
use App\Support\Messaging\DirectSender;
use App\Support\Messaging\OutboundPayload;
use App\Support\Messaging\SendRefused;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/**
 * "Resend attachment to recipients who got text only": one recipient per run, from the number that sent them the
 * text, then the next run after the campaign's delay. Only the file goes (no caption: they already have the text).
 */
class ResendCampaignAttachment implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 55;

    public int $tries = 1;

    public function __construct(public int $campaignId, public int $afterRecipientId) {}

    public function handle(CurrentWorkspace $current, DirectSender $sender): void
    {
        $c = Campaign::withoutGlobalScopes()->with('workspace')->find($this->campaignId);
        if (! $c) {
            AttachmentResend::finish($this->campaignId);

            return;
        }

        $next = $current->runAs($c->workspace, function () use ($c, $sender) {
            $media = AttachmentResend::attachment($c);
            $r = $media ? AttachmentResend::candidates($c)->where('id', '>', $this->afterRecipientId)->orderBy('id')->first() : null;
            if (! $r) {
                return null;
            }
            $number = WaNumber::find($r->wa_number_id) ?? WaNumber::whereIn('id', $c->number_ids ?? [])->where('status', 'connected')->first();
            try {
                if (! $number) {
                    throw new SendRefused('number_not_connected', 'No connected number.');
                }
                $sender->send($number, $r->phone, OutboundPayload::forMedia($media), AttachmentResend::SOURCE)->forceFill(['campaign_id' => $c->id])->save();
            } catch (SendRefused $e) {
                Log::warning('campaign attachment resend failed', ['campaign' => $c->id, 'recipient' => $r->id, 'error' => $e->getMessage()]);
            }

            return $r->id;
        });

        if ($next === null) {
            AttachmentResend::finish($c->id);

            return;
        }
        $min = max(5, (int) $c->setting('min_delay'));
        $delay = random_int($min, max($min, (int) $c->setting('max_delay')));
        self::dispatch($c->id, $next)->delay(now()->addSeconds($delay));
    }
}
