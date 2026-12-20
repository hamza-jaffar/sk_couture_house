<?php

namespace Modules\Order\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Modules\Order\Enum\OrderStatusEnum;
use Modules\Order\Models\Order;

class OrderStatusUpdateMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly Order $order,
        public readonly OrderStatusEnum $status,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Order #'.$this->order->order_number.' '.$this->status->label(),
        );
    }

    public function content(): Content
    {
        $statusLabel = htmlspecialchars($this->status->label(), ENT_QUOTES, 'UTF-8');
        $orderNumber = htmlspecialchars($this->order->order_number, ENT_QUOTES, 'UTF-8');

        return new Content(
            htmlString: OrderEmailTemplate::render(
                $this->order,
                'Order Update',
                '<p style="font-size:14px;color:#525252;line-height:1.6;margin:0;">'
                    .'The status of your order <strong>#'.$orderNumber.'</strong> has been updated.'
                    .'</p>'
                    .'<div style="margin-top:16px;padding:12px 16px;background:#fafafa;border:1px solid #e5e5e5;">'
                    .'<span style="font-size:11px;text-transform:uppercase;letter-spacing:1px;color:#737373;">New status</span><br>'
                    .'<strong style="font-size:14px;color:#171717;">'.$statusLabel.'</strong>'
                    .'</div>',
            ),
        );
    }
}
