<?php

namespace App\Console\Commands;

use App\Models\Contact;
use App\Models\Workspace;
use App\Support\Crm\CrmSettings;
use App\Support\Crm\LeadScore;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Console\Command;

/** Nightly: lead scores change with time (recent-reply bonus ends, quiet-period penalty starts). */
class RecalculateScores extends Command
{
    protected $signature = 'crm:recalculate-scores {--workspace=}';

    protected $description = 'Recalculate contact lead scores';

    public function handle(CurrentWorkspace $current): int
    {
        $n = 0;
        Workspace::query()->when($this->option('workspace'), fn ($q, $id) => $q->whereKey($id))->each(function (Workspace $ws) use ($current, &$n) {
            $rules = CrmSettings::get($ws, 'score');
            $current->runAs($ws, function () use ($rules, &$n) {
                Contact::query()->chunkById(500, function ($rows) use ($rules, &$n) {
                    foreach ($rows as $c) {
                        $score = LeadScore::compute($c, $rules);
                        if ($score !== (int) $c->score) {
                            $c->forceFill(['score' => $score])->saveQuietly();
                            $n++;
                        }
                    }
                });
            });
        });
        $this->info("$n scores changed.");

        return self::SUCCESS;
    }
}
