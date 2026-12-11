<?php

namespace App\Jobs;

use App\Support\Branding\AppIcons;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/**
 * A white-label brand's home-screen icons (AppIcons), made from its uploaded icon or logo the first time the manifest
 * or a page needs them. On the queue: SVG uploads are rendered by node, and PHP-FPM cannot start processes.
 */
class GenerateBrandAppIcons implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 120;

    public function __construct(public string $source, public ?string $tint = null) {}

    /** Queue once per source file (an hour apart at most, so a broken upload is not retried on every page view). */
    public static function dispatchOnce(string $source, ?string $tint): void
    {
        if (Cache::add('app-icons:'.AppIcons::dirFor($source), 1, 3600)) {
            static::dispatch($source, $tint);
        }
    }

    public function handle(): void
    {
        AppIcons::generateFor($this->source, $this->tint);
    }
}
