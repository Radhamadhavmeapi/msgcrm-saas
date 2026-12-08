<?php

namespace App\Console\Commands;

use App\Models\WaNumber;
use App\Services\WhatsAppEngine;
use App\Support\Audit;
use Illuminate\Console\Command;
use Throwable;

/** Removes numbers that were added but never scanned within 24 hours (they never counted towards the plan). */
class PruneUnlinkedNumbers extends Command
{
    protected $signature = 'numbers:prune-unlinked {--hours=24}';

    protected $description = 'Remove numbers never linked within 24 hours';

    public function handle(WhatsAppEngine $engine): int
    {
        $count = 0;
        WaNumber::withoutGlobalScopes()->whereNull('deleted_at')->whereNull('first_linked_at')
            ->where('status', '!=', 'connected')
            ->where('created_at', '<', now()->subHours((int) $this->option('hours')))
            ->each(function (WaNumber $n) use ($engine, &$count) {
                try {
                    $engine->logout($n); // stops the waiting QR session; nothing was ever linked
                } catch (Throwable) {
                    // engine down: the session is archived on next boot via deleted_at
                }
                $n->delete();
                Audit::log('number.unlinked_removed', $n, ['name' => $n->name, 'created_at' => $n->created_at?->toIso8601String()], workspaceId: $n->workspace_id);
                $count++;
            });
        $this->info("Removed {$count} unscanned number(s).");

        return self::SUCCESS;
    }
}
