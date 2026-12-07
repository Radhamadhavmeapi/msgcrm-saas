<?php

namespace App\Console\Commands;

use App\Events\NumberUpdated;
use App\Models\WaNumber;
use Illuminate\Console\Command;

/**
 * Numbers stuck while linking (QR not scanned, pairing code not entered, or the engine restarted
 * mid-link and unlinked sessions are not restored) are marked as expired so the UI offers
 * "Link again" instead of waiting forever.
 */
class ExpireStaleLinking extends Command
{
    protected $signature = 'numbers:expire-linking {--minutes=4}';

    protected $description = 'Mark numbers stuck in QR / pairing / pending as expired';

    public function handle(): int
    {
        $cutoff = now()->subMinutes((int) $this->option('minutes'));
        $count = 0;

        WaNumber::withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->whereIn('status', ['pending', 'qr', 'pairing'])
            ->where('updated_at', '<', $cutoff)
            ->each(function (WaNumber $number) use (&$count) {
                $number->forceFill([
                    // Never linked: it is still waiting for its first scan, not "disconnected".
                    'status' => $number->first_linked_at ? 'disconnected' : 'waiting_qr',
                    'last_error' => $number->status === 'pairing' ? 'pairing_timeout' : 'qr_timeout',
                ])->save();
                broadcast(new NumberUpdated($number));
                $count++;
            });

        $this->info("Expired {$count} stale linking attempt(s).");

        return self::SUCCESS;
    }
}
