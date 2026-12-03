<?php

namespace App\Jobs;

use App\Models\MetaCapiEvent;
use App\Support\Marketing\MetaCapi;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;

/** Sends one Meta Conversions API event; retried with backoff on network errors, 429 and 5xx. */
class SendMetaEvent implements ShouldQueue
{
    use Queueable;

    public int $tries = 6;

    public function __construct(public int $eventId) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [30, 120, 600, 1800, 3600];
    }

    public function handle(): void
    {
        $event = MetaCapiEvent::find($this->eventId);
        if (! $event || in_array($event->status, ['sent', 'failed', 'skipped'], true)) {
            return;
        }
        if (! MetaCapi::send($event)) {
            throw new RuntimeException('Meta Conversions API: will retry ('.$event->fresh()->error.')');
        }
    }

    public function failed(): void
    {
        MetaCapiEvent::whereKey($this->eventId)->where('status', 'pending')->update(['status' => 'failed']);
    }
}
