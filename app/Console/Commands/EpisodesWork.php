<?php

namespace App\Console\Commands;

use App\Support\Episodes\ChunkedUpload;
use App\Support\Episodes\EpisodeMedia;
use App\Support\Episodes\Episodes;
use App\Support\Episodes\SiteRebuild;
use Illuminate\Console\Command;

/**
 * Every minute (scheduler, in the background): scheduled episodes go live, waiting videos are compressed one at a time
 * (for at most ~8 minutes per run; ffmpeg runs with nice 15), and a waiting landing-site rebuild is sent.
 */
class EpisodesWork extends Command
{
    protected $signature = 'episodes:work {--once : compress at most one video}';

    protected $description = 'Publish due episodes, compress uploaded videos and send the landing-site rebuild';

    public function handle(): int
    {
        if ($n = Episodes::publishDue()) {
            $this->line("published {$n}");
        }
        EpisodeMedia::recoverStale();
        $until = microtime(true) + 8 * 60;
        while (microtime(true) < $until && ($note = EpisodeMedia::compressNext()) !== null) {
            $this->line('compress: '.$note);
            if ($this->option('once')) {
                break;
            }
        }
        if ($r = SiteRebuild::sendQueued()) {
            $this->line('rebuild: '.$r);
        }
        ChunkedUpload::prune();

        return self::SUCCESS;
    }
}
