<?php

namespace App\Mail;

use App\Models\Booking;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class BookingMail extends Mailable
{
    public function __construct(public Booking $booking, public string $event) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Appointment '.$this->event.' · '.$this->booking->workspace->name);
    }

    public function content(): Content
    {
        return new Content(text: 'mail.booking-text');
    }
}
