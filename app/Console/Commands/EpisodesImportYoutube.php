<?php

namespace App\Console\Commands;

use App\Support\Episodes\YoutubeImport;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

/** The admin's "Import from YouTube playlist", from the shell: new videos become Draft episodes (duplicates skipped). */
class EpisodesImportYoutube extends Command
{
    protected $signature = 'episodes:import-youtube {playlist : playlist link or id}';

    protected $description = 'Import a YouTube playlist as Draft episodes (skips videos already imported)';

    public function handle(): int
    {
        try {
            $r = YoutubeImport::run((string) $this->argument('playlist'), null);
        } catch (ValidationException $e) {
            $this->error(collect($e->errors())->flatten()->first());

            return self::FAILURE;
        }
        $this->info("Found {$r['found']}, imported ".count($r['imported']).", skipped {$r['skipped']} (already there).");
        foreach ($r['imported'] as $i) {
            $this->line(sprintf('EP %02d  %s', $i['episode_no'], $i['title']));
        }

        return self::SUCCESS;
    }
}
