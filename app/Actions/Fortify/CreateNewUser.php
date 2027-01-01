<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use App\Support\Branding\Brand;
use App\Support\Partners\Referrals;
use App\Support\Phone;
use App\Support\Security\AuthShield;
use App\Support\Security\SecurityStats;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    /**
     * Validate and create a newly registered user, with their own workspace
     * (unless they were invited: then they join through the invitation link).
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        Validator::make($input, [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
            'phone' => ['required', 'string', 'max:30', function (string $attr, mixed $value, \Closure $fail) {
                if (! Phone::normalize((string) $value)) { // 10 digits = +91 (India) by default
                    $fail(__('Enter a valid WhatsApp number, e.g. +91 98765 43210.'));
                }
            }],
            'whatsapp_optin' => ['nullable'],
        ])->validate();
        // "Send me setup help and updates on WhatsApp" (pre-ticked; unticked = e-mail only).
        $phone = Phone::normalize((string) ($input['phone'] ?? ''));
        $optin = filter_var($input['whatsapp_optin'] ?? false, FILTER_VALIDATE_BOOLEAN);

        // Signing up on a reseller domain makes you that reseller's customer.
        $reseller = app(Brand::class)->reseller;

        $user = DB::transaction(function () use ($input, $reseller, $phone, $optin) {
            $user = User::create([
                'name' => $input['name'],
                'email' => $input['email'],
                'password' => $input['password'],
                'locale' => app()->getLocale(),
            ]);
            $user->forceFill([
                'phone' => $phone,
                'whatsapp_optin' => $optin,
                'reseller_id' => $reseller?->id,
                // Passed the sign-up Turnstile (ProtectAuthForms); otherwise they pass it later at /security-check.
                'turnstile_passed_at' => request()->attributes->get('turnstile_passed') ? now() : null,
                // Verification can be switched off in Admin -> Settings -> Registration.
                'email_verified_at' => Settings::get('registration.require_verification') ? null : now(),
            ])->save();

            $invited = WorkspaceInvitation::withoutGlobalScope(WorkspaceScope::class)
                ->where('email', $user->email)
                ->whereNull('accepted_at')
                ->where('expires_at', '>', now())
                ->exists();

            if (! $invited && $reseller && ! $reseller->canAddWorkspace()) {
                throw ValidationException::withMessages([
                    'email' => __('Sign-ups are closed at the moment. Please contact support.'),
                ]);
            }

            if (! $invited) {
                $workspace = Workspace::createFor($user, __(":name's workspace", ['name' => $user->name]));
                $trial = (int) Settings::get('registration.trial_days');
                $workspace->forceFill([
                    'plan_id' => $reseller ? null : Settings::get('registration.default_plan_id'),
                    'plan_expires_at' => $trial > 0 ? now()->addDays($trial) : null,
                ])->save();
                $user->switchWorkspace($workspace);
            }

            // Partner referral (/register?ref=CODE or the 60-day cookie): attributed once, locked.
            Referrals::attribute($user, (string) ($input['ref'] ?? request()?->cookie('ref') ?? ''));

            return $user;
        });
        AuthShield::signupCounted(request()->ip()); // daily sign-up limit per IP
        SecurityStats::hit('signup_ok');

        return $user;
    }
}
