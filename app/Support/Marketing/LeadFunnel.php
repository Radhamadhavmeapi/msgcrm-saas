<?php

namespace App\Support\Marketing;

use App\Models\MarketingLead;
use App\Models\Payment;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Phone;

/**
 * Later funnel stages for marketing-site leads: the lead signs up (matched by e-mail or phone,
 * within 180 days) → CompleteRegistration; the workspace's first approved payment → Purchase (INR).
 */
class LeadFunnel
{
    public const MATCH_DAYS = 180;

    public static function onSignup(User $user): void
    {
        $phone = $user->phone ? Phone::normalize($user->phone) : null;
        $lead = MarketingLead::whereNull('user_id')->where('created_at', '>=', now()->subDays(self::MATCH_DAYS))
            ->where(fn ($q) => $q->where('email', mb_strtolower(trim($user->email)))->when($phone, fn ($q) => $q->orWhere('phone', $phone)))
            ->latest('id')->first();
        if (! $lead) {
            return;
        }
        $lead->update(['user_id' => $user->id, 'signed_up_at' => now()]);
        MetaCapi::queue($lead, 'CompleteRegistration', LeadIntake::eventId($lead).'-reg', ['content_category' => $lead->form, 'status' => 'registered'], self::appUrl('/register'), now());
    }

    public static function onPayment(Payment $payment): void
    {
        if ($payment->status !== 'approved' || $payment->purpose === 'wallet' || (float) $payment->total <= 0) {
            return;
        }
        $owner = Workspace::find($payment->workspace_id)?->owner_id;
        $lead = $owner ? MarketingLead::where('user_id', $owner)->whereNull('paid_at')->latest('id')->first() : null;
        if (! $lead) {
            return;
        }
        $lead->update(['paid_at' => now(), 'paid_amount' => $payment->total, 'payment_id' => $payment->id]);
        MetaCapi::queue($lead, 'Purchase', LeadIntake::eventId($lead).'-purchase', ['currency' => 'INR', 'value' => round((float) $payment->total, 2), 'content_category' => $lead->form], self::appUrl('/billing'), now());
    }

    private static function appUrl(string $path): string
    {
        $host = config('msgsaas.platform_host');

        return ($host ? 'https://'.$host : rtrim((string) config('app.url'), '/')).$path;
    }
}
