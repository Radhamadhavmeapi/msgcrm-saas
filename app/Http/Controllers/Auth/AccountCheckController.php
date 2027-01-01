<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\Security\AuthShield;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Email verification needs a real click: the emailed link (GET, also hit by mail scanners and link prefetchers) only
 * shows a "Confirm my email" page; the email is verified by the POST that page sends to the same signed URL, with the
 * Turnstile check where it applies. /security-check is the same human check for accounts that have not passed it
 * (Cloudflare was unreachable at sign-up, or the account predates the check).
 */
class AccountCheckController extends Controller
{
    public function showConfirm(Request $request, string $id, string $hash): Response|RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->linkMatches($user, $id, $hash), 403);
        if ($user->hasVerifiedEmail() && ! $user->needsHumanCheck()) {
            return redirect()->intended(route('dashboard', absolute: false).'?verified=1');
        }

        return Inertia::render('auth/confirm-email', [
            'email' => $user->email,
            'action' => $request->fullUrl(),
            'turnstileSiteKey' => $user->needsHumanCheck() ? AuthShield::siteKey($request) : null,
        ]);
    }

    public function confirm(Request $request, string $id, string $hash): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->linkMatches($user, $id, $hash), 403);
        $this->passHumanCheck($request);

        if (! $user->hasVerifiedEmail() && $user->markEmailAsVerified()) {
            event(new Verified($user));
        }

        return redirect()->intended(route('dashboard', absolute: false).'?verified=1');
    }

    public function showCheck(Request $request): Response|RedirectResponse
    {
        if (! $request->user()->needsHumanCheck()) {
            return redirect()->route('dashboard');
        }

        return Inertia::render('auth/security-check', ['turnstileSiteKey' => AuthShield::siteKey($request)]);
    }

    public function check(Request $request): RedirectResponse
    {
        $this->passHumanCheck($request);
        $this->toast(__('Thanks, the check is done.'));

        return redirect()->route('dashboard');
    }

    private function linkMatches($user, string $id, string $hash): bool
    {
        return hash_equals((string) $user->getKey(), $id) && hash_equals(sha1($user->getEmailForVerification()), $hash);
    }

    /** Records a passed Turnstile on the account; a missing or failed token is refused, Cloudflare down = try again later. */
    private function passHumanCheck(Request $request): void
    {
        $user = $request->user();
        if (! $user->needsHumanCheck()) {
            return;
        }
        if (AuthShield::siteKey($request) === null) {
            return; // partner domain (no widget): the partner vouches, nothing to record
        }
        if (AuthShield::verifyChallenge($request) !== 'passed') {
            throw ValidationException::withMessages(['captcha' => __('The security check could not be completed right now. Please try again in a minute.')]);
        }
        $user->forceFill(['turnstile_passed_at' => now()])->save();
        Audit::log('auth.human_check_passed', $user);
    }
}
