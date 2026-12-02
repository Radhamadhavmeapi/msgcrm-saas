<?php

namespace App\Console\Commands;

use App\Support\Gallery\GallerySync;
use Illuminate\Console\Command;

class GallerySyncCommand extends Command
{
    protected $signature = 'msgsaas:gallery-sync';

    protected $description = 'Add new built-in templates and flows to the gallery (keeps admin edits)';

    public function handle(): int
    {
        $this->info(GallerySync::run().' gallery items added.');

        return self::SUCCESS;
    }
}
