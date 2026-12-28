<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class AccountLinkMail extends Mailable
{
    public function __construct(
        public string $url,
        public string $siteTitle,
        public string $name,
        public bool $viaAssistant = false,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('Finish signing up on :site', ['site' => $this->siteTitle]));
    }

    public function content(): Content
    {
        return new Content(html: 'mail.account-link', text: 'mail.account-link-text');
    }
}
