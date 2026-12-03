<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** A follow-up e-mail to a lead or customer: plain, personal text (links become clickable). */
class FollowupMail extends Mailable
{
    /** @param  array{address: string, name: string, reply_to: ?string}  $sender */
    public function __construct(public string $mailSubject, public string $text, public array $sender) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address($this->sender['address'], $this->sender['name']),
            replyTo: $this->sender['reply_to'] ? [new Address($this->sender['reply_to'])] : [],
            subject: $this->mailSubject,
        );
    }

    public function content(): Content
    {
        return new Content(view: 'mail.followup', text: 'mail.followup-text', with: ['text' => $this->text]);
    }
}
