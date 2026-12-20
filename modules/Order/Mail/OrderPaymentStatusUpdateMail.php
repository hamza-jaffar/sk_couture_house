<?php

namespace Modules\Order\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Modules\Order\Enum\PaymentStatusEnum;
use Modules\Order\Models\Order;

class OrderPaymentStatusUpdateMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly Order $order,
        public readonly PaymentStatusEnum $paymentStatus,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Payment for Order #'.$this->order->order_number.' '.$this->paymentStatus->label(),
        );
    }

    public function content(): Content
    {
        $paymentStatusLabel = htmlspecialchars($this->paymentStatus->label(), ENT_QUOTES, 'UTF-8');
        $orderNumber = htmlspecialchars($this->order->order_number, ENT_QUOTES, 'UTF-8');

        return new Content(
            htmlString: OrderEmailTemplate::render(
                $this->order,
                'Payment Update',
                '<p style="font-size:14px;color:#525252;line-height:1.6;margin:0;">'
                    .'The payment status for your order <strong>#'.$orderNumber.'</strong> has been updated.'
                    .'</p>'
                    .'<div style="margin-top:16px;padding:12px 16px;background:#fafafa;border:1px solid #e5e5e5;">'
                    .'<span style="font-size:11px;text-transform:uppercase;letter-spacing:1px;color:#737373;">Payment status</span><br>'
                    .'<strong style="font-size:14px;color:#171717;">'.$paymentStatusLabel.'</strong>'
                    .'</div>',
            ),
        );
    }
}
