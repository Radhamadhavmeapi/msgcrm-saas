<?php

namespace App\Jobs;

use App\Models\Deal;
use App\Support\Crm\StageAutomations;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** One step of a stage's sequence; skipped when the deal left the stage (or re-entered later) or closed. */
class DealSequenceStep implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public function __construct(public int $dealId, public int $stageId, public int $templateId, public int $enteredAt) {}

    public function handle(CurrentWorkspace $current): void
    {
        $deal = Deal::withoutGlobalScopes()->with(['contact', 'workspace'])->find($this->dealId);
        if (! $deal || $deal->stage_id !== $this->stageId || $deal->status !== 'open' || $deal->stage_entered_at?->timestamp !== $this->enteredAt) {
            return;
        }
        $current->runAs($deal->workspace, function () use ($deal) {
            $deal->log('automation', ['action' => 'sequence', 'result' => StageAutomations::sendTemplate($deal, $this->templateId)], null);
        });
    }
}
