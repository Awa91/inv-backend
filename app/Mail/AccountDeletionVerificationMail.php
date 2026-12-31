<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AccountDeletionVerificationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $verifyUrl,
        public readonly int $requestId,
        public readonly int $expiresInMinutes = 60,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Confirm Your Account & Data Deletion Request',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.account-deletion-verification',
            with: [
                'verifyUrl' => $this->verifyUrl,
                'requestId' => $this->requestId,
                'expiresInMinutes' => $this->expiresInMinutes,
            ],
        );
    }
}
