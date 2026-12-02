<?php

namespace App\Jobs;

use App\Models\Export;
use App\Models\Workspace;
use App\Support\Exports\Exports;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Builds a large export in the background, then notifies the user (bell + their channels). */
class RunExport implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(public int $exportId) {}

    public function handle(CurrentWorkspace $current): void
    {
        $export = Export::find($this->exportId);
        if (! $export || $export->status !== 'queued') {
            return;
        }
        $ws = $export->workspace_id ? Workspace::find($export->workspace_id) : null;
        $ws ? $current->runAs($ws, fn () => Exports::run($export)) : Exports::run($export);
    }
}
