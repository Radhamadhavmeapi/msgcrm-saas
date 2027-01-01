<?php

namespace App\Support\Security;

use App\Models\Workspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Connecting numbers and creating API keys need a trusted workspace owner (User::isTrusted: email verified, human check
 * passed, not suspended). Sending is held back in Workspace::sendingPaused and the API in AuthenticateApiKey.
 */
class TrustGate
{
    /** Null when allowed; otherwise where to send the user (the human check) or a validation error. */
    public static function check(Workspace $workspace): ?RedirectResponse
    {
        $owner = $workspace->owner;
        if (! $workspace->ownerUntrusted() || $owner === null) {
            return null;
        }
        if (! $owner->isSuspended() && $owner->email_verified_at !== null && $owner->needsHumanCheck() && auth()->id() === $owner->id) {
            Inertia::flash('toast', ['type' => 'info', 'message' => __('Please finish a quick security check first.')]);

            return redirect()->route('security-check.show');
        }

        throw ValidationException::withMessages(['account' => __('The workspace owner must verify their email and finish the security check before numbers can be connected or API keys created.')]);
    }
}
