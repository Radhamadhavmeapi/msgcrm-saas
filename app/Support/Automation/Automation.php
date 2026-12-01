<?php

namespace App\Support\Automation;

use App\Models\Contact;
use App\Models\Message;
use App\Models\WaNumber;

/** Automation entry points (rules arrive with work order §8). */
class Automation
{
    public function onIncoming(WaNumber $number, Message $message, ?Contact $contact): void {}

    public function onCall(WaNumber $number, string $from, string $callId, string $fromJid): void {}
}
