<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class StreamMeOtpMail extends Mailable
{
    public function __construct(public string $otp, public string $purpose) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: match ($this->purpose) {
            'signup' => 'Verify your StreamMe email',
            'login' => 'Your StreamMe sign-in code',
            'reset' => 'Reset your StreamMe password',
        });
    }

    public function content(): Content
    {
        return new Content(view: 'emails.otp', text: 'emails.otp-text');
    }
}
