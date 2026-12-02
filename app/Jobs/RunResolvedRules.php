<?php

namespace App\Jobs;

use App\Models\Conversation;
use App\Support\Automation\Automation;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** "When a chat is resolved" automation rules (e.g. ask for a review). */
class RunResolvedRules implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public function __construct(public int $conversationId) {}

    public function handle(Automation $automation, CurrentWorkspace $current): void
    {
        $c = Conversation::withoutGlobalScopes()->with('workspace')->find($this->conversationId);
        if (! $c || ! $c->workspace || $c->status !== 'resolved') {
            return; // reopened in the meantime
        }

        $current->runAs($c->workspace, fn () => $automation->onResolved($c));
    }
}
