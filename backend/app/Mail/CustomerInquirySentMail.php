<?php

namespace App\Mail;

use App\Models\Inquiry;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class CustomerInquirySentMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Inquiry $inquiry,
        public string $customerName,
        public ?string $packageType = null,
        public ?string $packagingFormat = null,
        public ?int $requestedQuantity = null,
        public ?string $inquirySummary = null,
    ) {}

    public function envelope(): Envelope
    {
        $ref = str_pad((string) $this->inquiry->inquiry_id, 4, '0', STR_PAD_LEFT);

        return new Envelope(
            subject: "BMANNY — Inquiry Confirmation [#INQ-{$ref}]",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.customer.inquiry-sent',
        );
    }
}
