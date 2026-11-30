<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class CustomerPaymentReceivedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Order $order,
        public string $customerName,
        public string $paymentType, // 'initial' or 'balance'
        public float $amount,
        public float $remainingBalance,
    ) {}

    public function envelope(): Envelope
    {
        $ref = str_pad((string) $this->order->order_id, 4, '0', STR_PAD_LEFT);
        $milestone = $this->paymentType === 'balance' ? 'Final Balance Payment' : 'Initial Down Payment';

        return new Envelope(
            subject: "BMANNY — Payment Confirmed for Order [#ORD-{$ref}]: {$milestone}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.customer.payment-received',
        );
    }
}
