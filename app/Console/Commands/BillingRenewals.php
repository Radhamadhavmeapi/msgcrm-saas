<?php

namespace App\Console\Commands;

use App\Models\Workspace;
use App\Services\WhatsAppEngine;
use App\Support\AdminAlerts\PlatformEvents;
use App\Support\Billing\Billing;
use App\Support\Inbox\Inbox;
use App\Support\Phone;
use App\Support\Platform\PlatformWhatsApp;
use App\Support\Time;
use Illuminate\Console\Command;
use Throwable;

/**
 * Daily: renewal reminders 7/3/1 days before expiry (email, plus WhatsApp from the Platform WhatsApp
 * number when set), and a "sending paused" notice once the grace period is over. Each stage is sent once.
 */
class BillingRenewals extends Command
{
    protected $signature = 'billing:renewals';

    protected $description = 'Send plan renewal reminders and pause notices';

    public function handle(WhatsAppEngine $engine): int
    {
        $sent = 0;

        Workspace::with('plan', 'owner')->whereNotNull('plan_expires_at')->where('plan_expires_at', '<', now()->addDays(8))->where('status', 'active')
            ->chunkById(200, function ($rows) use ($engine, &$sent) {
                foreach ($rows as $ws) {
                    $days = (int) ceil(now()->diffInHours($ws->plan_expires_at, false) / 24);
                    $stage = match (true) {
                        $ws->sendingPaused() => 'paused',
                        $days <= 0 => null,
                        $days <= 1 => 'd1',
                        $days <= 3 => 'd3',
                        $days <= 7 => 'd7',
                        default => null,
                    };
                    if (! $stage || $ws->renewal_stage === $stage || ($ws->renewal_stage === 'paused')) {
                        continue;
                    }

                    $plan = $ws->plan?->name ?? 'Free';
                    if ($stage === 'paused') {
                        Billing::notify($ws, 'plan_expired', ['plan' => $plan, 'workspace' => $ws->name]);
                        PlatformEvents::planExpired($ws, $plan);
                        $text = "{$ws->name}: your {$plan} plan has expired and sending is paused. Your data is safe — renew at ".url('/billing');
                    } else {
                        Billing::notify($ws, 'plan_expiry', ['plan' => $plan, 'expires_at' => Time::full($ws->plan_expires_at, Time::zone($ws)), 'days_left' => max(1, $days), 'workspace' => $ws->name]);
                        $text = "{$ws->name}: your {$plan} plan expires on ".Time::full($ws->plan_expires_at, Time::zone($ws)).'. Renew to keep sending: '.url('/billing');
                    }
                    $this->whatsapp($engine, $ws, $text);
                    $ws->forceFill(['renewal_stage' => $stage])->saveQuietly();
                    $sent++;
                }
            });

        $this->info("Reminders sent: {$sent}");

        return self::SUCCESS;
    }

    private function whatsapp(WhatsAppEngine $engine, Workspace $ws, string $text): void
    {
        if ($ws->owner && (! $ws->owner->wantsNotification('plan_expiry', 'whatsapp') || ! $ws->owner->whatsappAllowance())) {
            return; // WhatsApp off for plan reminders, or 3 notification WhatsApp already today (the e-mail still goes)
        }
        $to = Phone::normalize($ws->billing_profile['phone'] ?? null);
        $number = PlatformWhatsApp::active(); // the Platform WhatsApp number or its fallback; none = e-mail only
        if (! $to || ! $number || PlatformWhatsApp::isSenderPhone($to)) {
            return;
        }
        try {
            $payload = ['type' => 'text', 'text' => $text];
            $waId = $engine->send($number, $to, $payload);
            Inbox::record($number, $to, $payload, $waId, 'billing');
            $ws->owner?->countWhatsappNotice();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
