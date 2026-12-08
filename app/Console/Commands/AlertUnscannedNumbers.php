<?php

namespace App\Console\Commands;

use App\Models\WaNumber;
use App\Support\AdminAlerts\AdminAlerts;
use App\Support\Alerts\Watchdog;
use App\Support\Time;
use Illuminate\Console\Command;

/**
 * One admin alert per number that was added but never linked within 30 minutes, so the team can help the
 * customer on WhatsApp. Never-linked numbers get no "disconnected" alerts (see Watchdog::numbers).
 */
class AlertUnscannedNumbers extends Command
{
    protected $signature = 'numbers:unscanned-alert {--minutes=30}';

    protected $description = 'Tell the admin once about numbers added but not scanned';

    public function handle(): int
    {
        $count = 0;
        WaNumber::withoutGlobalScopes()->with('workspace.owner')
            ->whereNull('deleted_at')->whereNull('first_linked_at')->whereNull('unscanned_alerted_at')
            // Only recent ones: never a backlog of old abandoned numbers.
            ->whereBetween('created_at', [now()->subDay(), now()->subMinutes((int) $this->option('minutes'))])
            ->each(function (WaNumber $n) use (&$count) {
                $n->forceFill(['unscanned_alerted_at' => now()])->save(); // once, even if sending fails
                $owner = $n->workspace?->owner;
                if ($owner?->is_super_admin) {
                    return; // our own test numbers
                }
                $digits = preg_replace('/\D/', '', (string) $owner?->phone);
                $phone = AdminAlerts::prettyPhone($owner?->phone);
                $added = Time::admin($n->created_at, true);
                AdminAlerts::fire('qr_not_scanned', [
                    'name' => $owner?->name ?? '—', 'phone' => $phone ?: 'not given', 'wa_link' => $digits ? 'wa.me/'.$digits : null,
                    'email' => $owner?->email ?? '—', 'workspace' => $n->workspace?->name ?? '#'.$n->workspace_id,
                    'number' => Watchdog::numberLabel($n), 'added' => $added,
                ], [
                    ['Name', $owner?->name], ['Phone', $phone ?: 'not given', $digits ? 'https://wa.me/'.$digits : null],
                    ['Email', $owner?->email, $owner?->email ? 'mailto:'.$owner->email : null], ['Workspace', $n->workspace?->name],
                    ['Number', Watchdog::numberLabel($n)], ['Added', $added],
                ], '/admin/workspaces/'.$n->workspace_id, ['tag' => 'qr-not-scanned-'.$n->id]);
                $count++;
            });
        $this->info("Alerted {$count} unscanned number(s).");

        return self::SUCCESS;
    }
}
