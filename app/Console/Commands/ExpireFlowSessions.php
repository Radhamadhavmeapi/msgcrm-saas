<?php

namespace App\Console\Commands;

use App\Models\FlowSession;
use App\Support\Automation\FlowEngine;
use Illuminate\Console\Command;

/** Marks flow sessions that waited too long for an answer as timed out (drop-off analytics). */
class ExpireFlowSessions extends Command
{
    protected $signature = 'flows:expire';

    protected $description = 'Time out stale chatbot sessions';

    public function handle(FlowEngine $engine): int
    {
        FlowSession::withoutGlobalScopes()->where('status', 'active')->where('expires_at', '<', now())->limit(1000)->get()
            ->each(fn (FlowSession $s) => $engine->stop($s, 'timeout'));

        return self::SUCCESS;
    }
}
