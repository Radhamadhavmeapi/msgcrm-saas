<?php

namespace App\Console\Commands;

use App\Support\Numbers\NumberDownAlert;
use Illuminate\Console\Command;

class AlertDownNumbers extends Command
{
    protected $signature = 'numbers:down-alert';

    protected $description = 'Tell the owner once (WhatsApp + e-mail + in-app) when a customer number is logged out or down 30+ minutes';

    public function handle(): int
    {
        $count = 0;
        foreach (NumberDownAlert::due() as [$n, $e]) {
            $count += NumberDownAlert::send($n, $e) ? 1 : 0;
        }
        $this->info("Alerted {$count} owner(s).");

        return self::SUCCESS;
    }
}
