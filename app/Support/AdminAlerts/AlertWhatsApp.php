<?php

namespace App\Support\AdminAlerts;

use App\Jobs\DeliverAdminAlert;
use App\Models\AdminAlertDelivery;
use App\Models\AdminAlertRecipient;
use App\Models\WaNumber;
use App\Services\WhatsAppEngine;
use App\Support\Platform\PlatformWhatsApp;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * The WhatsApp side of admin alerts, built to protect the sender number:
 *  - at most one message every 5 seconds and 30 an hour (a bundle counts as one);
 *  - more than 3 alerts for one recipient within 2 minutes go out as one combined message;
 *  - quiet hours: rows wait in the queue until send_after (critical events never wait);
 *  - only to numbers on the recipient list, never to the sender itself (enforced here, not only in the form);
 *  - sent from the Platform WhatsApp number (its fallback while it is down, see PlatformWhatsApp);
 *  - neither connected, or a message failing twice: that alert goes by e-mail instead and
 *    "Alert sender number disconnected" is raised (once an hour).
 */
class AlertWhatsApp
{
    public const SPACING_SECONDS = 5;

    public const PER_HOUR = 30;

    public const BUNDLE_OVER = 3;

    public const BUNDLE_MINUTES = 2;

    public const MAX_ATTEMPTS = 2;

    public function __construct(private readonly WhatsAppEngine $engine) {}

    /**
     * Send what is due. Returns the number of WhatsApp messages sent.
     */
    public function process(int $maxMessages = 10): int
    {
        $lock = Cache::lock('admin-alerts:whatsapp', 120);
        if (! $lock->get()) {
            return 0;
        }
        try {
            return $this->run($maxMessages);
        } finally {
            $lock->release();
        }
    }

    private function run(int $maxMessages): int
    {
        $sent = 0;
        while ($sent < $maxMessages) {
            $due = AdminAlertDelivery::where('channel', 'whatsapp')->where('status', 'queued')
                ->where(fn ($q) => $q->whereNull('send_after')->orWhere('send_after', '<=', now()))->orderBy('id')->get();
            if ($due->isEmpty()) {
                break;
            }

            // The Platform WhatsApp number, or its fallback while the main one is down; neither = e-mail.
            $sender = PlatformWhatsApp::active();
            if (! $sender) {
                $main = PlatformWhatsApp::main();
                $why = $main ? 'Platform WhatsApp number is '.$main->status.(PlatformWhatsApp::fallbackId() ? ' and the fallback number is not connected' : '') : 'No Platform WhatsApp number is set';
                foreach ($due as $row) {
                    $this->fallback($row, $why);
                }
                $this->senderDown($main, $why.'.');
                break;
            }

            if (self::sentLastHour() >= self::PER_HOUR) {
                break; // they wait; the next run bundles the backlog
            }

            $recipient = $due->first()->recipient;
            $rows = $due->where('recipient', $recipient)->values();
            $recent = AdminAlertDelivery::where('channel', 'whatsapp')->where('recipient', $recipient)->whereIn('status', ['sent', 'bundled'])
                ->where('created_at', '>=', now()->subMinutes(self::BUNDLE_MINUTES))->count();
            $bundle = $rows->count() > self::BUNDLE_OVER || ($rows->count() > 1 && $rows->count() + $recent > self::BUNDLE_OVER);

            $this->space();
            $lead = $rows->first();
            $text = $bundle ? self::combine($rows) : (string) $lead->body;
            try {
                $full = ($bundle ? $rows : collect([$lead]))->every(fn ($r) => ! empty(AlertEvents::all()[$r->event]['full_details'] ?? false));
                $waId = $this->sendTo($sender, $recipient, $text, $full);
            } catch (Throwable $e) {
                foreach ($bundle ? $rows : [$lead] as $row) {
                    $this->failed($row, $e);
                }
                if ($lead->attempts >= self::MAX_ATTEMPTS) {
                    $this->senderDown($sender, 'Sending failed twice: '.Str::limit($e->getMessage(), 200));
                }

                continue;
            }
            Cache::put('admin-alerts:whatsapp:last', microtime(true), 60);
            $lead->forceFill(['status' => 'sent', 'sent_at' => now(), 'attempts' => $lead->attempts + 1, 'error' => null, 'body' => $text,
                'sender_number_id' => $sender->id, 'wa_message_id' => $waId])->save();
            if ($bundle) {
                AdminAlertDelivery::whereIn('id', $rows->pluck('id')->except(0)->all())->update(['status' => 'bundled', 'bundle_id' => $lead->id, 'sent_at' => now()]);
            }
            $sent++;
        }

        return $sent;
    }

    /**
     * The only way admin alerts reach WhatsApp. Refuses anything not on the recipient list.
     */
    public function sendTo(WaNumber $sender, string $to, string $text, bool $full = false): ?string
    {
        $to = preg_replace('/\D/', '', $to) ?? '';
        if ($to === '' || $to === preg_replace('/\D/', '', (string) $sender->phone) || PlatformWhatsApp::isSenderPhone($to)) {
            throw new RuntimeException('Refused: the sender cannot alert itself.');
        }
        if (! AdminAlertRecipient::where('channel', 'whatsapp')->where('enabled', true)->where('address', $to)->exists()) {
            throw new RuntimeException('Refused: '.$to.' is not an admin alert recipient.');
        }

        return $this->engine->send($sender, $to, ['type' => 'text', 'text' => AdminAlerts::whatsappText($text, $full)], human: true);
    }

    /** @param Collection<int, AdminAlertDelivery> $rows */
    public static function combine($rows): string
    {
        $lines = $rows->map(fn (AdminAlertDelivery $r) => '• '.Str::limit(strtok((string) $r->body, "\n") ?: (string) $r->subject, 160, '…'))->all();
        $link = AdminAlerts::absolute('/admin/admin-alerts?tab=log');

        return Str::limit('*'.count($lines)." alerts*\n".implode("\n", $lines), 900, '…')."\n".$link;
    }

    public static function sentLastHour(): int
    {
        return AdminAlertDelivery::where('channel', 'whatsapp')->where('status', 'sent')->where('sent_at', '>=', now()->subHour())->count();
    }

    private function space(): void
    {
        $last = (float) Cache::get('admin-alerts:whatsapp:last', 0);
        $wait = self::SPACING_SECONDS - (microtime(true) - $last);
        if ($last > 0 && $wait > 0) {
            Sleep::for((int) ceil($wait * 1000))->milliseconds();
        }
    }

    private function failed(AdminAlertDelivery $row, Throwable $e): void
    {
        $attempts = $row->attempts + 1;
        $row->forceFill(['attempts' => $attempts, 'error' => Str::limit($e->getMessage(), 500)])->save();
        if ($attempts >= self::MAX_ATTEMPTS) {
            $this->fallback($row, 'Failed twice: '.Str::limit($e->getMessage(), 300));
        } else {
            $row->forceFill(['send_after' => now()->addSeconds(30)])->save();
        }
    }

    /** Send this WhatsApp alert by e-mail instead. */
    public function fallback(AdminAlertDelivery $row, string $why): void
    {
        $row->forceFill(['status' => 'fallback', 'error' => Str::limit($why, 500)])->save();
        $emails = AdminAlerts::recipients('email', $row->payload['group'] ?? null);
        if ($emails->isEmpty()) {
            $emails = AdminAlerts::recipients('email');
        }
        $uid = $row->payload['uid'] ?? null;
        $already = $uid ? AdminAlertDelivery::where('channel', 'email')->whereIn('status', ['queued', 'sent'])->where('payload->uid', $uid)->pluck('recipient')->all() : [];
        foreach ($emails->reject(fn ($r) => in_array($r->address, $already, true)) as $r) {
            $d = AdminAlertDelivery::create(['event' => $row->event, 'channel' => 'email', 'recipient' => $r->address, 'status' => 'queued', 'critical' => $row->critical,
                'subject' => Str::limit('[WhatsApp alert by e-mail] '.$row->subject, 250, '…'), 'body' => $row->body,
                'payload' => ['intro' => "This alert could not go out on WhatsApp ({$why}), so it comes by e-mail:\n\n".$row->body, 'fields' => [], 'link' => $row->payload['link'] ?? null, 'fallback_of' => $row->id]]);
            DeliverAdminAlert::dispatch($d->id)->afterCommit();
        }
    }

    private function senderDown(?WaNumber $sender, string $detail): void
    {
        if (! Cache::add('admin-alerts:sender-down', 1, 3600)) {
            return;
        }
        AdminAlerts::fire('sender_disconnected', ['number' => $sender ? AdminAlerts::prettyPhone($sender->phone) : 'none', 'detail' => $detail], [], '/admin/admin-alerts');
    }
}
