<?php

namespace App\Jobs;

use App\Models\WaNumber;
use App\Services\WhatsAppEngine;
use App\Support\Numbers\NumberProfile;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RefreshNumberProfile implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $uniqueFor = 300;

    public function __construct(public int $numberId) {}

    public function uniqueId(): string
    {
        return (string) $this->numberId;
    }

    public function handle(WhatsAppEngine $engine): void
    {
        $number = WaNumber::withoutGlobalScopes()->find($this->numberId);

        if ($number) {
            NumberProfile::refresh($number, $engine);
        }
    }
}
