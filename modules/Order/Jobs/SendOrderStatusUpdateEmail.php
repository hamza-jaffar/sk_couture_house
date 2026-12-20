<?php

namespace Modules\Order\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;
use Modules\Order\Enum\OrderStatusEnum;
use Modules\Order\Mail\OrderStatusUpdateMail;
use Modules\Order\Models\Order;
use Modules\Setting\Services\SiteSettingService;

class SendOrderStatusUpdateEmail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public readonly Order $order,
        public readonly OrderStatusEnum $status,
    ) {}

    public function handle(SiteSettingService $settings): void
    {
        $settings->applyMailConfiguration();

        foreach ($this->recipientEmails($settings) as $email) {
            Mail::to($email)->send(new OrderStatusUpdateMail($this->order, $this->status));
        }
    }

    /**
     * @return list<string>
     */
    private function recipientEmails(SiteSettingService $settings): array
    {
        $contact = $settings->all()['contact'];
        $adminEmail = $contact['order_notification_email'] ?: $contact['email'];
        $emails = [];

        foreach ([$this->order->customer_email, $adminEmail] as $email) {
            if (is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $emails[strtolower($email)] = $email;
            }
        }

        return array_values($emails);
    }
}
