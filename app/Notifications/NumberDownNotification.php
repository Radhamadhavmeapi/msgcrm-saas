<?php

namespace App\Notifications;

use App\Models\WaNumber;
use App\Notifications\Channels\WhatsAppChannel;
use App\Support\AdminAlerts\AdminAlerts;
use App\Support\Branding\Brand;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A service alert (not marketing): in-app + e-mail + WhatsApp from the Platform sender, whatever the
 * owner's notification preferences, opt-outs or follow-up journeys. Sent by NumberDownAlert only.
 */
class NumberDownNotification extends Notification
{
    public function __construct(public WaNumber $number, public bool $loggedOut, public CarbonImmutable $at) {}

    /** @return list<string|class-string> */
    public function via(object $notifiable): array
    {
        return ['database', 'mail', WhatsAppChannel::class];
    }

    /** @return array{0: string, 1: string} English, Hinglish */
    public function lines(): array
    {
        $app = app(Brand::class)->appName;
        $name = trim((string) $this->number->name) ?: 'Number #'.$this->number->id;
        $phone = AdminAlerts::prettyPhone($this->number->phone) ?: '+'.$this->number->phone;
        $time = $this->at->setTimezone('Asia/Kolkata')->format('j M, g:i A').' IST';
        $guide = preg_replace('#^https?://#', '', url('/docs/connect-qr'));
        $en = $this->loggedOut
            ? "⚠️ Your WhatsApp number {$name} ({$phone}) has been logged out from {$app} at {$time}."
            : "⚠️ Your WhatsApp number {$name} ({$phone}) has been disconnected from {$app} since {$time}.";
        $en .= " Campaigns and automations on this number are paused. To keep using it, open {$app} → Numbers → Connect and scan again. Guide: {$guide}";
        $hi = $this->loggedOut
            ? "⚠️ Aapka WhatsApp number {$name} ({$phone}) {$time} par {$app} se logout ho gaya hai."
            : "⚠️ Aapka WhatsApp number {$name} ({$phone}) {$time} se {$app} se disconnect hai.";
        $hi .= " Is number ke campaigns aur automations ruk gaye hain. Ise phir se use karne ke liye {$app} → Numbers → Connect kholein aur QR dobara scan karein. Guide: {$guide}";

        return [$en, $hi];
    }

    public function title(): string
    {
        $name = trim((string) $this->number->name) ?: 'Number #'.$this->number->id;

        return $this->loggedOut ? "⚠️ WhatsApp number {$name} logged out" : "⚠️ WhatsApp number {$name} disconnected";
    }

    public function toMail(object $notifiable): MailMessage
    {
        [$en, $hi] = $this->lines();

        return (new MailMessage)->subject($this->title())->greeting($this->title())->line($en)->line($hi)
            ->action('Numbers → Connect', url('/numbers/'.$this->number->id));
    }

    public function toWhatsApp(object $notifiable): string
    {
        return implode("\n\n", $this->lines());
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return ['kind' => 'number_disconnected', 'title' => $this->title(), 'body' => $this->lines()[0], 'url' => '/numbers/'.$this->number->id];
    }
}
