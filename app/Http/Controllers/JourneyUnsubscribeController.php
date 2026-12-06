<?php

namespace App\Http\Controllers;

use App\Models\FollowupPerson;
use App\Support\Followups\Journey;
use Illuminate\Http\Response;

/**
 * The unsubscribe link in every customer-journey e-mail (signed URL). GET asks, POST unsubscribes, so link
 * scanners in mail clients never unsubscribe anyone. Only journey e-mail stops; WhatsApp has its own STOP.
 */
class JourneyUnsubscribeController extends Controller
{
    public function show(FollowupPerson $person): Response
    {
        return response()->view('journey-unsubscribe', ['done' => (bool) $person->email_unsub_at, 'email' => $person->email]);
    }

    public function store(FollowupPerson $person): Response
    {
        Journey::unsubscribeEmail($person);

        return response()->view('journey-unsubscribe', ['done' => true, 'email' => $person->email]);
    }
}
