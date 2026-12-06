<?php

namespace App\Jobs;

use App\Support\Followups\Journey;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Customer journey trigger (Journey): sign-up → J1, website lead → J2 / J3, approved payment → J9. Runs after the commit. */
class StartJourney implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 2;

    public int $timeout = 60;

    public function __construct(public string $event, public int $id) {}

    public function handle(): void
    {
        match ($this->event) {
            'signup' => Journey::onSignup($this->id),
            'lead' => Journey::onLead($this->id),
            'paid' => Journey::onPaid($this->id),
            default => null,
        };
    }
}
