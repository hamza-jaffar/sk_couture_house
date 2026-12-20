<?php

namespace Modules\Order\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Modules\Order\Models\Order;

class OrderConfirmationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly Order $order,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Order Confirmed - '.$this->order->order_number,
        );
    }

    public function content(): Content
    {
        return new Content(
            htmlString: OrderEmailTemplate::render(
                $this->order,
                'Order Confirmation',
                '<p style="font-size:14px;color:#525252;line-height:1.6;margin:0;">'
                    .'Thank you for your order. We have received your order <strong>#'
                    .htmlspecialchars($this->order->order_number)
                    .'</strong> and our atelier has begun processing it.'
                    .'</p>',
            ),
        );
    }
}
