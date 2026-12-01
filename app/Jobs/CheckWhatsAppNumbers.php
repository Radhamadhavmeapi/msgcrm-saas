<?php

namespace App\Jobs;

use App\Models\Contact;
use App\Models\WaNumber;
use App\Models\Workspace;
use App\Services\WhatsAppEngine;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

/**
 * Checks which contacts are on WhatsApp through one connected number. Rate-limited: batches of 25
 * with a pause between them, and at most one running check per workspace (unique job).
 */
class CheckWhatsAppNumbers implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public const BATCH = 25;

    public const PAUSE_SECONDS = 3;

    public int $timeout = 3600;

    public int $tries = 1;

    public int $uniqueFor = 3600;

    /** @param list<int> $contactIds */
    public function __construct(public int $workspaceId, public int $numberId, public array $contactIds) {}

    public function uniqueId(): string
    {
        return 'wa-check-'.$this->workspaceId;
    }

    public function handle(CurrentWorkspace $current, WhatsAppEngine $engine): void
    {
        $workspace = Workspace::findOrFail($this->workspaceId);

        $current->runAs($workspace, function () use ($engine) {
            $number = WaNumber::find($this->numberId);

            foreach (array_chunk($this->contactIds, self::BATCH) as $i => $chunk) {
                if (! $number || $number->fresh()->status !== 'connected') {
                    return;
                }
                if ($i > 0 && ! app()->runningUnitTests()) {
                    sleep(self::PAUSE_SECONDS);
                }

                $contacts = Contact::whereIn('id', $chunk)->get(['id', 'phone']);

                try {
                    $results = $engine->checkNumbers($number->id, $contacts->pluck('phone')->all());
                } catch (Throwable $e) {
                    report($e);

                    return;
                }

                foreach ($contacts as $c) {
                    if (array_key_exists($c->phone, $results)) {
                        $c->forceFill(['on_whatsapp' => (bool) $results[$c->phone], 'wa_checked_at' => now()])->save();
                    }
                }
            }
        });
    }
}
