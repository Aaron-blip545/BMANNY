<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class CustomerOrderReadyMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Order $order,
        public string $customerName,
        public string $productName,
        public int $quantity,
        public ?string $instructions = null,
        public ?string $courierName = null,
        public ?string $trackingNumber = null,
    ) {}

    public function envelope(): Envelope
    {
        $ref = str_pad((string) $this->order->order_id, 4, '0', STR_PAD_LEFT);

        return new Envelope(
            subject: "BMANNY — Your Order is Ready for Pickup / Delivery [#ORD-{$ref}]",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.customer.order-ready',
        );
    }
}
