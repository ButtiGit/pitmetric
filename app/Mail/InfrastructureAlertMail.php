<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

final class InfrastructureAlertMail extends Mailable
{
    /** @param list<string> $lines */
    public function __construct(public array $lines) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'PitMetric — Avvisi infrastruttura');
    }

    public function content(): Content
    {
        return new Content(text: 'emails.infrastructure-alert-text');
    }
}
