<?php

namespace App\Jobs;

use App\Models\Contact;
use App\Models\FlowSession;
use App\Models\WaNumber;
use App\Models\Workspace;
use App\Support\Automation\FlowEngine;
use App\Support\Flows\FlowRunner;
use App\Support\Flows\LiveIO;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Continues a flow after a Delay node (if the session is still waiting there). */
class ResumeFlow implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public function __construct(public int $sessionId, public int $stamp) {}

    public function handle(CurrentWorkspace $current, FlowEngine $engine): void
    {
        $s = FlowSession::withoutGlobalScopes()->find($this->sessionId);

        if (! $s || $s->status !== 'active' || ($s->state['wait'] ?? null) !== 'delay') {
            return;
        }

        $current->runAs(Workspace::findOrFail($s->workspace_id), function () use ($s, $engine) {
            $flow = $s->flow;
            $number = WaNumber::find($s->wa_number_id);

            if (! $flow || $flow->status !== 'active' || ! $number) {
                $engine->stop($s, 'exited');

                return;
            }

            $contact = Contact::where('phone', $s->phone)->first();
            $state = (new FlowRunner($flow->published_graph, $flow))->resume($s->state, new LiveIO($flow, $number, $s->phone, $contact, $s));
            $engine->persist($s, $state, $number, $contact);
        });
    }
}
