<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Admin alert e-mail: intro, a table of every captured field and an "Open in admin" button. */
class AdminAlertMail extends Mailable
{
    /**
     * @param  list<array{0: string, 1: string, 2?: string}>  $fields
     * @param  array{address: string, name: string, reply_to: ?string}  $from
     */
    public function __construct(public string $alertSubject, public string $intro, public array $fields, public ?string $link, public array $sender) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address($this->sender['address'], $this->sender['name']),
            replyTo: $this->sender['reply_to'] ? [new Address($this->sender['reply_to'])] : [],
            subject: $this->alertSubject,
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.admin-alert', with: [
            'intro' => $this->intro, 'fields' => $this->fields, 'link' => $this->link,
        ]);
    }
}
