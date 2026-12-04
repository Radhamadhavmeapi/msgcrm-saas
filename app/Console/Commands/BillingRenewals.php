<?php

namespace App\Console\Commands;

use App\Models\WaNumber;
use App\Models\Workspace;
use App\Services\WhatsAppEngine;
use App\Support\AdminAlerts\PlatformEvents;
use App\Support\Billing\Billing;
use App\Support\Inbox\Inbox;
use App\Support\Phone;
use App\Support\Settings\Settings;
use Illuminate\Console\Command;
use Throwable;

/**
 * Daily: renewal reminders 7/3/1 days before expiry (email, plus WhatsApp from the platform reminder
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
                        Billing::notify($ws, 'plan_expiry', ['plan' => $plan, 'expires_at' => $ws->plan_expires_at->toFormattedDateString(), 'days_left' => max(1, $days), 'workspace' => $ws->name]);
                        $text = "{$ws->name}: your {$plan} plan expires on {$ws->plan_expires_at->toFormattedDateString()}. Renew to keep sending: ".url('/billing');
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
        $numberId = Settings::get('billing.reminder_number_id');
        $to = Phone::normalize($ws->billing_profile['phone'] ?? null);
        if (! $numberId || ! $to) {
            return;
        }
        $number = WaNumber::withoutGlobalScopes()->find($numberId);
        if ($number?->status !== 'connected') {
            return;
        }
        try {
            $payload = ['type' => 'text', 'text' => $text];
            $waId = $engine->send($number, $to, $payload);
            Inbox::record($number, $to, $payload, $waId, 'billing');
        } catch (Throwable $e) {
            report($e);
        }
    }
}
