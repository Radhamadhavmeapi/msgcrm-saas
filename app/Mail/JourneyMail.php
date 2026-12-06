<?php

namespace App\Mail;

use App\Models\FollowupMessage;
use App\Support\AdminAlerts\AdminAlerts;
use App\Support\Followups\Journey;
use App\Support\Settings\Settings;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

/**
 * A customer-journey e-mail: branded HTML (logo, the text, one button, footer with the company address and an
 * unsubscribe link). From "MsgCRM Team" on the configured SMTP account, Reply-To support@msgcrm.in.
 */
class JourneyMail extends Mailable
{
    public function __construct(
        public string $mailSubject,
        public string $text,
        public string $buttonLabel,
        public string $buttonUrl,
        public string $unsubscribeUrl,
    ) {}

    public static function for(FollowupMessage $m): self
    {
        $p = $m->person;
        $r = Journey::render((string) $m->journey_step, $p, $m->journey_key);

        return new self((string) ($m->subject ?: $r['subject']), $m->body, $r['button'], $r['button_url'], Journey::unsubscribeUrl($p));
    }

    /** @return array{address: string, name: string, reply_to: string} */
    public static function sender(): array
    {
        $reply = trim((string) Settings::get('followups.journey_reply_to'));

        return ['address' => AdminAlerts::from()['address'], 'name' => trim((string) Settings::get('followups.journey_from_name')) ?: 'MsgCRM Team',
            'reply_to' => filter_var($reply, FILTER_VALIDATE_EMAIL) ? $reply : 'support@msgcrm.in'];
    }

    public function envelope(): Envelope
    {
        $s = self::sender();

        return new Envelope(from: new Address($s['address'], $s['name']), replyTo: [new Address($s['reply_to'])], subject: $this->mailSubject);
    }

    public function headers(): Headers
    {
        return new Headers(text: ['List-Unsubscribe' => '<'.$this->unsubscribeUrl.'>']);
    }

    public function content(): Content
    {
        $company = trim((string) (Settings::get('billing.company_name') ?: 'MsgCRM'));
        $address = trim(preg_replace('/\s*\n\s*/', ', ', (string) Settings::get('billing.address')) ?? '');

        return new Content(view: 'mail.journey', text: 'mail.journey-text', with: [
            'text' => $this->text, 'button' => $this->buttonLabel, 'url' => $this->buttonUrl, 'unsubscribe' => $this->unsubscribeUrl,
            'logo' => AdminAlerts::absolute('/brand/png/msgcrm-logo-1600w.png'), 'footer' => trim($company.($address !== '' ? ' · '.$address : '')),
        ]);
    }
}
