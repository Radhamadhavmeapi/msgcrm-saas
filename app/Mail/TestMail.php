<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use App\Support\Time;

/** "Send test email" from Admin -> Settings -> Email. */
class TestMail extends Mailable
{
    public function envelope(): Envelope
    {
        return new Envelope(subject: __(':app test email', ['app' => config('app.name')]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.template', with: [
            'body' => __('This is a test email from :app. If you can read it, your SMTP settings work.', ['app' => config('app.name')])."\n\n".__('Sent at :time.', ['time' => Time::full(now())]),
            'actionText' => null,
            'actionUrl' => null,
        ]);
    }
}
