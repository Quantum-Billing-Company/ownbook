<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class VerifyVisitorMail extends Mailable
{
    public function __construct(
        public string $url,
        public string $siteTitle,
        public string $name,
        public ?string $commentExcerpt = null,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Confirm your name on '.$this->siteTitle);
    }

    public function content(): Content
    {
        return new Content(html: 'mail.verify-visitor', text: 'mail.verify-visitor-text');
    }
}
