<?php

namespace App\Jobs;

use App\Models\Contact;
use App\Models\StatusPost;
use App\Models\WaNumber;
use App\Models\Workspace;
use App\Services\EngineException;
use App\Services\WhatsAppEngine;
use App\Support\Messaging\AttachmentError;
use App\Support\Messaging\OutboundPayload;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Posts a WhatsApp Status visible to the chosen subscribed contacts (opted-out never included). */
class SendStatusPost implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public function __construct(public int $postId) {}

    public function handle(CurrentWorkspace $current, WhatsAppEngine $engine): void
    {
        $post = StatusPost::withoutGlobalScopes()->find($this->postId);

        if (! $post || $post->status !== 'scheduled') {
            return;
        }

        $current->runAs(Workspace::findOrFail($post->workspace_id), function () use ($post, $engine) {
            $number = WaNumber::find($post->wa_number_id);
            $recipients = Contact::whereNull('opted_out_at')->where(fn ($q) => $q->whereNull('on_whatsapp')->orWhere('on_whatsapp', true))
                ->when($post->tag_id, fn ($q) => $q->whereIn('id', fn ($s) => $s->select('contact_id')->from('contact_tag')->where('tag_id', $post->tag_id)))
                ->limit(5000)->pluck('phone')->all();

            if (! $number || $number->status !== 'connected' || ! $recipients) {
                $post->forceFill(['status' => 'failed', 'error' => ! $recipients ? 'no_recipients' : 'number_not_connected'])->save();

                return;
            }

            try {
                $media = $post->type === 'text' ? null : OutboundPayload::required($post->media_id ? (int) $post->media_id : null);
                $payload = ! $media ? ['type' => 'text', 'text' => (string) $post->text] : OutboundPayload::forMedia($media, $post->text);
                $engine->postStatus($number, $payload, $recipients, $post->background);
                $post->forceFill(['status' => 'sent', 'sent_at' => now(), 'audience' => count($recipients)])->save();
            } catch (EngineException|AttachmentError $e) {
                $post->forceFill(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 120)])->save();
            }
        });
    }
}
