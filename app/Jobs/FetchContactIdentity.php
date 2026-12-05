<?php

namespace App\Jobs;

use App\Models\Contact;
use App\Models\WaNumber;
use App\Services\EngineException;
use App\Services\WhatsAppEngine;
use App\Support\Contacts\ContactIdentity;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Look up one contact's WhatsApp photo / business profile / About (see ContactIdentity). No retries: next try in 7 days. */
class FetchContactIdentity implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $uniqueFor = 120;

    public function __construct(public int $contactId, public int $numberId, public bool $photo, public bool $profile) {}

    public function uniqueId(): string
    {
        return $this->contactId.':'.(int) $this->photo.(int) $this->profile;
    }

    public function handle(WhatsAppEngine $engine): void
    {
        $contact = Contact::withoutGlobalScopes()->find($this->contactId);
        $number = WaNumber::withoutGlobalScopes()->find($this->numberId);
        if (! $contact || ! $number || $number->workspace_id !== $contact->workspace_id || $number->status !== 'connected') {
            return;
        }
        try {
            ContactIdentity::fetch($contact, $number, $engine, $this->photo, $this->profile);
        } catch (EngineException) {
            // Number busy or disconnected: keep initials, try again in 7 days.
        }
    }
}
