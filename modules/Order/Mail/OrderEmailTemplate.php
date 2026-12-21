<?php

namespace Modules\Order\Mail;

use Modules\Order\Enum\OrderStatusEnum;
use Modules\Order\Models\Order;

final class OrderEmailTemplate
{
    public static function render(Order $order, string $subtitle, string $messageHtml): string
    {
        $itemsHtml = '';
        foreach ($order->items as $item) {
            $options = '';
            if (! empty($item->selected_options)) {
                $opts = [];
                foreach ($item->selected_options as $key => $value) {
                    $opts[] = htmlspecialchars($key).': '.htmlspecialchars((string) $value);
                }
                $options = '<div style="font-size:12px;color:#737373;">'.implode(' | ', $opts).'</div>';
            }

            $itemsHtml .= '
            <tr>
                <td style="padding:12px 0;border-bottom:1px solid #e5e5e5;font-size:14px;color:#171717;">
                    <div style="font-weight:600;">'.htmlspecialchars($item->product_title).'</div>
                    '.$options.'
                    <div style="font-size:12px;color:#737373;">Qty: '.$item->quantity.' &times; '.$order->currency_icon.number_format((float) $item->unit_price, 2).'</div>
                </td>
                <td style="padding:12px 0;border-bottom:1px solid #e5e5e5;font-size:14px;font-weight:600;text-align:right;color:#171717;">
                    '.$order->currency_icon.number_format((float) $item->total_price, 2).'
                </td>
            </tr>';
        }

        $address = $order->shipping_address ?? [];
        $shippingText = htmlspecialchars($address['line1'] ?? '').', '
            .htmlspecialchars($address['city'] ?? '').', '
            .htmlspecialchars($address['country'] ?? '');
        $paymentBreakdownHtml = '';
        $isAdminWhatsAppOrder = ($order->metadata['source'] ?? null) === 'admin_whatsapp';
        $isCodOrder = $order->payment_method === 'cash_on_delivery';
        if ($isAdminWhatsAppOrder || $isCodOrder) {
            $status = $order->status instanceof OrderStatusEnum
                ? $order->status->value
                : (string) $order->status;
            $isClosed = in_array($status, ['cancelled', 'refunded'], true);
            $metadata = $order->metadata ?? [];
            $expectedUpfront = $isAdminWhatsAppOrder
                ? (float) $order->amount_paid
                : ($isCodOrder
                    ? (float) ($metadata['cod_upfront_required'] ?? round((float) $order->total * 0.2, 2))
                    : (float) $order->amount_paid);
            $upfrontReceived = $isAdminWhatsAppOrder
                || ($metadata['cod_upfront_received'] ?? false) === true;
            $codPaid = ($metadata['cod_paid'] ?? false) === true
                || ($isAdminWhatsAppOrder && $order->payment_status === 'paid');
            $remaining = $isClosed ? 0 : max(0, (float) $order->total - $expectedUpfront);
            $upfrontLabel = $upfrontReceived ? 'Upfront payment received' : 'Upfront payment required';
            $balanceLabel = $isAdminWhatsAppOrder
                ? 'Pending balance'
                : ($isCodOrder
                    ? ($codPaid ? 'Cash on Delivery payment received' : 'Cash on Delivery balance')
                    : 'Pending balance');
            $upfrontAmount = $isAdminWhatsAppOrder || $upfrontReceived ? (float) $order->amount_paid : $expectedUpfront;

            $paymentBreakdownHtml = '
                        <tr>
                            <td style="padding:4px 0;font-size:13px;color:#525252;">'.$upfrontLabel.'</td>
                            <td style="padding:4px 0;font-size:13px;text-align:right;color:#171717;">'.$order->currency_icon.number_format($upfrontAmount, 2).'</td>
                        </tr>
                        <tr>
                            <td style="padding:4px 0 16px;font-size:13px;color:#525252;">'.$balanceLabel.'</td>
                            <td style="padding:4px 0 16px;font-size:13px;text-align:right;color:#171717;">'.$order->currency_icon.number_format($remaining, 2).'</td>
                        </tr>';
        }

        return '
        <!DOCTYPE html>
        <html>
        <head><meta charset="utf-8"></head>
        <body style="font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Helvetica,Arial,sans-serif;margin:0;padding:24px;background:#f5f5f5;">
            <div style="max-width:600px;margin:0 auto;background:#ffffff;border:1px solid #e5e5e5;padding:32px;">
                <div style="text-align:center;padding-bottom:24px;border-bottom:1px solid #171717;">
                    <h1 style="font-size:22px;letter-spacing:4px;text-transform:uppercase;margin:0;color:#171717;">SK COUTURE HOUSE</h1>
                    <p style="font-size:12px;color:#737373;margin-top:6px;text-transform:uppercase;letter-spacing:1px;">'.htmlspecialchars($subtitle, ENT_QUOTES, 'UTF-8').'</p>
                </div>

                <div style="padding:24px 0 16px;">
                    <p style="font-size:14px;color:#171717;margin:0 0 8px;">Dear '.htmlspecialchars($order->customer_name).',</p>
                    '.$messageHtml.'
                </div>

                <div style="margin:20px 0;padding:16px;background:#fafafa;border:1px solid #e5e5e5;">
                    <div style="font-size:11px;text-transform:uppercase;letter-spacing:1px;font-weight:600;color:#737373;margin-bottom:6px;">Delivery Details</div>
                    <div style="font-size:13px;color:#171717;line-height:1.5;">
                        <strong>'.htmlspecialchars($order->customer_name).'</strong><br>
                        '.$shippingText.'<br>
                        Phone: '.htmlspecialchars($order->customer_phone ?? 'N/A').'
                    </div>
                </div>

                <table style="width:100%;border-collapse:collapse;margin-top:16px;">
                    <thead>
                        <tr>
                            <th style="text-align:left;font-size:11px;text-transform:uppercase;letter-spacing:1px;color:#737373;padding-bottom:8px;border-bottom:1px solid #171717;">Item</th>
                            <th style="text-align:right;font-size:11px;text-transform:uppercase;letter-spacing:1px;color:#737373;padding-bottom:8px;border-bottom:1px solid #171717;">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        '.$itemsHtml.'
                    </tbody>
                    <tfoot>
                        <tr>
                            <td style="padding:16px 0 4px;font-size:13px;color:#525252;">Subtotal</td>
                            <td style="padding:16px 0 4px;font-size:13px;text-align:right;color:#171717;">'.$order->currency_icon.number_format((float) $order->subtotal, 2).'</td>
                        </tr>
                        <tr>
                            <td style="padding:4px 0 16px;font-size:13px;color:#525252;">Shipping</td>
                            <td style="padding:4px 0 16px;font-size:13px;text-align:right;color:#16a34a;">Free</td>
                        </tr>
                        '.$paymentBreakdownHtml.'
                        <tr>
                            <td style="padding:12px 0;font-size:16px;font-weight:700;color:#171717;border-top:2px solid #171717;">Grand Total</td>
                            <td style="padding:12px 0;font-size:16px;font-weight:700;text-align:right;color:#171717;border-top:2px solid #171717;">'.$order->currency_icon.number_format((float) $order->total, 2).'</td>
                        </tr>
                    </tfoot>
                </table>

                <div style="margin-top:32px;padding-top:20px;border-top:1px solid #e5e5e5;text-align:center;font-size:12px;color:#737373;">
                    <p style="margin:0 0 6px;">Payment Method: <strong>'.strtoupper(str_replace('_', ' ', $order->payment_method ?? 'Cash on Delivery')).'</strong></p>
                    <p style="margin:0;">If you have any questions, reply directly to this email or contact our atelier.</p>
                </div>
            </div>
        </body>
        </html>';
    }
}
