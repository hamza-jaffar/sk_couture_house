<?php

namespace Modules\Order\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Modules\Coupon\Models\Coupon;
use Modules\Coupon\Services\CouponListingCache;
use Modules\Order\Enum\OrderStatusEnum;
use Modules\Order\Enum\PaymentStatusEnum;
use Modules\Order\Jobs\SendOrderConfirmationEmail;
use Modules\Order\Jobs\SendOrderPaymentStatusUpdateEmail;
use Modules\Order\Jobs\SendOrderStatusUpdateEmail;
use Modules\Order\Models\Order;
use Modules\Product\Models\Product;
use Modules\Setting\Services\SiteSettingService;

class OrderService
{
    public function __construct(
        protected SiteSettingService $settings,
        protected OrderListingCache $listingCache,
        protected CouponListingCache $couponListingCache,
    ) {}

    /**
     * Create an order from checkout data and cart items.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, array<string, mixed>>  $cartItems
     * @param  array<string, mixed>|null  $appliedCoupon
     */
    public function createOrder(array $data, array $cartItems, ?int $userId = null, ?int $customerId = null, ?array $appliedCoupon = null): Order
    {
        if (empty($cartItems)) {
            throw new InvalidArgumentException('Cannot place an order with an empty cart.');
        }

        $platformSettings = $this->settings->all();
        $currency = $platformSettings['general']['currency'] ?? 'PKR';
        $currencyIcon = $platformSettings['general']['currency_icon'] ?? 'Rs.';
        $upfrontPercentage = (int) ($platformSettings['payments']['cod_upfront_percentage'] ?? 20);

        return DB::transaction(function () use ($data, $cartItems, $userId, $customerId, $appliedCoupon, $currency, $currencyIcon, $upfrontPercentage): Order {
            $subtotal = 0.0;
            foreach ($cartItems as $item) {
                $subtotal += ((float) $item['unit_price'] * (int) $item['quantity']);
            }
            $subtotal = round($subtotal, 2);

            // Calculate and strictly verify discount from coupon
            $discountAmount = 0.0;
            $couponCode = null;
            if ($appliedCoupon && ! empty($appliedCoupon['code'])) {
                $couponCode = strtoupper(trim((string) $appliedCoupon['code']));

                /** @var Coupon|null $coupon */
                $coupon = Coupon::query()->where('code', $couponCode)->first();

                if (! $coupon || ! $coupon->is_active) {
                    throw ValidationException::withMessages([
                        'coupon' => 'The applied promo code is invalid or no longer active.',
                    ]);
                }

                $now = now();
                if ($coupon->starts_at && $now->lt($coupon->starts_at)) {
                    throw ValidationException::withMessages([
                        'coupon' => 'The applied promo code has not started yet.',
                    ]);
                }

                if ($coupon->expires_at && $now->gt($coupon->expires_at)) {
                    throw ValidationException::withMessages([
                        'coupon' => 'The applied promo code has expired.',
                    ]);
                }

                if ($coupon->usage_limit !== null && $coupon->times_used >= $coupon->usage_limit) {
                    throw ValidationException::withMessages([
                        'coupon' => 'The applied promo code has reached its maximum total usage limit.',
                    ]);
                }

                if ($coupon->min_spend !== null && $subtotal < (float) $coupon->min_spend) {
                    throw ValidationException::withMessages([
                        'coupon' => 'The order does not meet the minimum spend requirement of Rs. '.number_format((float) $coupon->min_spend, 2).' for promo code '.$coupon->code.'.',
                    ]);
                }

                // Strictly enforce per-user usage limit
                if ($coupon->usage_limit_per_user !== null) {
                    $customerEmail = trim((string) ($data['customer_email'] ?? ''));
                    $userUsageCount = Order::query()
                        ->where('coupon_code', $coupon->code)
                        ->where('status', '!=', OrderStatusEnum::CANCELLED->value)
                        ->where(function (Builder $query) use ($customerId, $customerEmail, $userId): void {
                            $hasCondition = false;
                            if ($customerId) {
                                $query->orWhere('customer_id', $customerId);
                                $hasCondition = true;
                            }
                            if ($customerEmail) {
                                $query->orWhere('customer_email', $customerEmail);
                                $hasCondition = true;
                            }
                            if ($userId) {
                                $query->orWhere('user_id', $userId);
                                $hasCondition = true;
                            }
                            if (! $hasCondition) {
                                $query->whereRaw('1 = 0');
                            }
                        })
                        ->count();

                    if ($userUsageCount >= (int) $coupon->usage_limit_per_user) {
                        $limit = (int) $coupon->usage_limit_per_user;
                        $times = $limit === 1 ? 'once' : "{$limit} times";
                        throw ValidationException::withMessages([
                            'coupon' => "This promo code can only be used {$times} per customer, and you have already redeemed it.",
                        ]);
                    }
                }

                $discountAmount = (float) ($appliedCoupon['discount_amount'] ?? 0.0);
                $discountAmount = min($subtotal, max(0.0, $discountAmount));
            }

            $total = round($subtotal - $discountAmount, 2);
            $paymentMethod = $data['payment_method'] ?? 'cash_on_delivery';
            $metadata = $data['metadata'] ?? null;

            if ($paymentMethod === 'cash_on_delivery') {
                $metadata = array_merge(is_array($metadata) ? $metadata : [], [
                    'cod_upfront_percentage' => $upfrontPercentage,
                    'cod_upfront_required' => round($total * $upfrontPercentage / 100, 2),
                    'cod_upfront_received' => false,
                    'cod_paid' => false,
                ]);
            }

            $orderNumber = $this->generateOrderNumber();

            $order = Order::query()->create([
                'order_number' => $orderNumber,
                'type' => $data['type'] ?? 'direct',
                'status' => OrderStatusEnum::PENDING->value,
                'customer_name' => trim((string) $data['customer_name']),
                'customer_email' => trim((string) $data['customer_email']),
                'customer_phone' => trim((string) ($data['customer_phone'] ?? '')),
                'shipping_address' => [
                    'line1' => trim((string) ($data['shipping_address']['line1'] ?? '')),
                    'city' => trim((string) ($data['shipping_address']['city'] ?? '')),
                    'region' => trim((string) ($data['shipping_address']['region'] ?? '')),
                    'postal_code' => trim((string) ($data['shipping_address']['postal_code'] ?? '')),
                    'country' => trim((string) ($data['shipping_address']['country'] ?? 'Pakistan')),
                ],
                'notes' => trim((string) ($data['notes'] ?? '')),
                'subtotal' => $subtotal,
                'discount_amount' => $discountAmount,
                'coupon_code' => $couponCode,
                'total' => $total,
                'currency' => $currency,
                'currency_icon' => $currencyIcon,
                'payment_status' => 'pending',
                'payment_method' => $paymentMethod,
                'metadata' => $metadata,
                'user_id' => $userId,
                'customer_id' => $customerId,
            ]);

            foreach ($cartItems as $item) {
                $qty = max(1, (int) $item['quantity']);
                $unitPrice = (float) $item['unit_price'];
                $itemTotal = round($unitPrice * $qty, 2);

                $order->items()->create([
                    'product_id' => $item['product_id'] ?? null,
                    'product_variant_id' => $item['variant_id'] ?? null,
                    'product_title' => $item['product_title'],
                    'product_slug' => $item['product_slug'] ?? '',
                    'sku' => $item['sku'] ?? null,
                    'selected_options' => $item['selected_options'] ?? null,
                    'quantity' => $qty,
                    'unit_price' => $unitPrice,
                    'total_price' => $itemTotal,
                    'image_url' => $item['image_url'] ?? null,
                ]);
            }

            // Increment coupon usage count
            if ($couponCode) {
                Coupon::query()
                    ->where('code', $couponCode)
                    ->increment('times_used');

                $this->couponListingCache->invalidateAfterCommit();
            }

            $this->listingCache->invalidateAfterCommit();

            DB::afterCommit(function () use ($order): void {
                SendOrderConfirmationEmail::dispatch($order->load('items'));
            });

            return $order->load('items');
        });
    }

    /**
     * Create a manually entered WhatsApp order with its upfront payment.
     *
     * @param  array<string, mixed>  $data
     */
    public function createAdminWhatsAppOrder(array $data, int $adminId): Order
    {
        $productIds = [];
        foreach ($data['items'] as $item) {
            if (isset($item['product_id'])) {
                $productIds[] = (int) $item['product_id'];
            }
        }

        $products = Product::query()
            ->whereKey(array_unique($productIds))
            ->get()
            ->keyBy('id');

        $lineItems = [];
        $subtotal = 0.0;
        foreach ($data['items'] as $index => $item) {
            $productId = isset($item['product_id']) ? (int) $item['product_id'] : null;
            $product = $productId === null ? null : $products->get($productId);

            if ($productId !== null && ! $product instanceof Product) {
                throw ValidationException::withMessages([
                    "items.{$index}.product_id" => __('The selected product is unavailable.'),
                ]);
            }

            $quantity = (int) $item['quantity'];
            $unitPrice = $product instanceof Product
                ? ($this->catalogUnitPrice($product) ?? round((float) $item['unit_price'], 2))
                : round((float) $item['unit_price'], 2);

            $lineItems[] = [
                'product_id' => $product?->id,
                'product_title' => trim((string) ($item['product_title'] ?? $product?->title ?? '')),
                'product_slug' => $product?->slug ?? '',
                'sku' => $product?->sku,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
            ];
            $subtotal += round($unitPrice * $quantity, 2);
        }
        $subtotal = round($subtotal, 2);
        $amountPaid = round((float) $data['amount_upfront'], 2);

        if ($amountPaid > $subtotal) {
            throw ValidationException::withMessages([
                'amount_upfront' => __('The upfront payment cannot exceed the order total.'),
            ]);
        }

        $platformSettings = $this->settings->all();
        $currency = $platformSettings['general']['currency'] ?? 'PKR';
        $currencyIcon = $platformSettings['general']['currency_icon'] ?? 'Rs.';
        $upfrontPercentage = (int) ($platformSettings['payments']['cod_upfront_percentage'] ?? 20);

        return DB::transaction(function () use ($data, $lineItems, $adminId, $subtotal, $amountPaid, $currency, $currencyIcon, $upfrontPercentage): Order {
            $order = Order::query()->create([
                'order_number' => $this->generateOrderNumber(),
                'type' => 'whatsapp',
                'status' => OrderStatusEnum::PENDING->value,
                'customer_name' => trim((string) $data['customer_name']),
                'customer_email' => trim((string) $data['customer_email']),
                'customer_phone' => trim((string) $data['customer_phone']),
                'shipping_address' => [
                    'line1' => trim((string) $data['shipping_address']['line1']),
                    'city' => trim((string) $data['shipping_address']['city']),
                    'region' => trim((string) ($data['shipping_address']['region'] ?? '')),
                    'postal_code' => trim((string) ($data['shipping_address']['postal_code'] ?? '')),
                    'country' => trim((string) $data['shipping_address']['country']),
                ],
                'notes' => trim((string) ($data['notes'] ?? '')),
                'subtotal' => $subtotal,
                'discount_amount' => 0,
                'total' => $subtotal,
                'amount_paid' => $amountPaid,
                'currency' => $currency,
                'currency_icon' => $currencyIcon,
                'payment_status' => $amountPaid >= $subtotal
                    ? PaymentStatusEnum::PAID->value
                    : PaymentStatusEnum::PENDING->value,
                'payment_method' => 'cash_on_delivery',
                'metadata' => [
                    'source' => 'admin_whatsapp',
                    'cod_upfront_percentage' => $upfrontPercentage,
                ],
                'user_id' => $adminId,
            ]);

            foreach ($lineItems as $item) {
                $quantity = $item['quantity'];
                $unitPrice = $item['unit_price'];
                $order->items()->create([
                    'product_id' => $item['product_id'],
                    'product_variant_id' => null,
                    'product_title' => $item['product_title'],
                    'product_slug' => $item['product_slug'],
                    'sku' => $item['sku'],
                    'selected_options' => null,
                    'quantity' => $quantity,
                    'unit_price' => $unitPrice,
                    'total_price' => round($unitPrice * $quantity, 2),
                    'image_url' => null,
                ]);
            }

            $this->listingCache->invalidateAfterCommit();

            DB::afterCommit(function () use ($order): void {
                SendOrderConfirmationEmail::dispatch($order->load('items'));
            });

            return $order->load('items');
        });
    }

    /**
     * Search catalog products for the admin order form.
     *
     * @return list<array{id: int, title: string, sku: string|null, unit_price: float|null}>
     */
    public function searchProducts(string $search): array
    {
        return Product::query()
            ->where(function (Builder $products) use ($search): void {
                $products
                    ->where('title', 'like', '%'.$search.'%')
                    ->orWhere('sku', 'like', '%'.$search.'%');
            })
            ->orderBy('title')
            ->limit(10)
            ->get()
            ->map(fn (Product $product): array => [
                'id' => (int) $product->id,
                'title' => $product->title,
                'sku' => $product->sku,
                'unit_price' => $this->catalogUnitPrice($product),
            ])
            ->all();
    }

    private function catalogUnitPrice(Product $product): ?float
    {
        $price = (float) $product->price;
        if ($price <= 0) {
            return null;
        }

        $salePrice = (float) ($product->sale_price ?? 0);
        $now = now();
        $saleHasStarted = ! $product->sale_start_at || $product->sale_start_at->lte($now);
        $saleHasNotEnded = ! $product->sale_end_at || $product->sale_end_at->gte($now);

        return $salePrice > 0 && $salePrice < $price && $saleHasStarted && $saleHasNotEnded
            ? $salePrice
            : $price;
    }

    /**
     * Update an order's status.
     */
    public function updateStatus(Order $order, string $status): Order
    {
        $statusEnum = OrderStatusEnum::tryFrom($status);
        if (! $statusEnum) {
            throw new InvalidArgumentException("Invalid order status: {$status}");
        }

        return DB::transaction(function () use ($order, $statusEnum): Order {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()
                ->whereKey($order->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedOrder->status === $statusEnum) {
                return $lockedOrder->load('items');
            }

            $updates = [
                'status' => $statusEnum->value,
            ];
            if ($statusEnum === OrderStatusEnum::REFUNDED) {
                $updates['payment_status'] = PaymentStatusEnum::REFUNDED->value;
                $updates['amount_paid'] = 0;
            }
            $paymentStatusChanged = $statusEnum === OrderStatusEnum::REFUNDED
                && $lockedOrder->payment_status !== PaymentStatusEnum::REFUNDED->value;

            $lockedOrder->update($updates);
            $this->listingCache->invalidateAfterCommit();

            $updatedOrder = $lockedOrder->load('items');
            if ($paymentStatusChanged) {
                DB::afterCommit(
                    fn () => SendOrderPaymentStatusUpdateEmail::dispatch(
                        $updatedOrder,
                        PaymentStatusEnum::REFUNDED,
                    ),
                );
            }

            if (in_array($statusEnum, [
                OrderStatusEnum::CONFIRMED,
                OrderStatusEnum::SHIPPED,
                OrderStatusEnum::CANCELLED,
                OrderStatusEnum::REFUNDED,
            ], true)) {
                DB::afterCommit(
                    fn () => SendOrderStatusUpdateEmail::dispatch($updatedOrder, $statusEnum),
                );
            }

            return $updatedOrder;
        });
    }

    public function updatePaymentStatus(Order $order, string $paymentStatus): Order
    {
        $paymentStatusEnum = PaymentStatusEnum::tryFrom($paymentStatus);
        if (! $paymentStatusEnum) {
            throw new InvalidArgumentException("Invalid payment status: {$paymentStatus}");
        }

        return DB::transaction(function () use ($order, $paymentStatusEnum): Order {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()
                ->whereKey($order->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedOrder->payment_status === $paymentStatusEnum->value) {
                return $lockedOrder->load('items');
            }

            if (($lockedOrder->metadata['source'] ?? null) === 'admin_whatsapp') {
                throw ValidationException::withMessages([
                    'payment_status' => __('Use the pending payment received action for this WhatsApp order.'),
                ]);
            }

            if ($lockedOrder->payment_method === 'cash_on_delivery') {
                throw ValidationException::withMessages([
                    'payment_status' => __('Use the upfront and Cash on Delivery payment actions for this order.'),
                ]);
            }

            $lockedOrder->update([
                'payment_status' => $paymentStatusEnum->value,
                'amount_paid' => $paymentStatusEnum === PaymentStatusEnum::PAID
                    ? $lockedOrder->total
                    : 0,
            ]);
            $this->listingCache->invalidateAfterCommit();

            $updatedOrder = $lockedOrder->load('items');
            DB::afterCommit(
                fn () => SendOrderPaymentStatusUpdateEmail::dispatch($updatedOrder, $paymentStatusEnum),
            );

            return $updatedOrder;
        });
    }

    public function receivePendingPayment(Order $order): Order
    {
        return DB::transaction(function () use ($order): Order {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()
                ->whereKey($order->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (
                ! $lockedOrder->isWhatsApp()
                || ($lockedOrder->metadata['source'] ?? null) !== 'admin_whatsapp'
                || in_array($lockedOrder->status, [OrderStatusEnum::CANCELLED, OrderStatusEnum::REFUNDED], true)
            ) {
                throw ValidationException::withMessages([
                    'payment_status' => __('Pending payment can only be recorded for an active admin-created WhatsApp order.'),
                ]);
            }

            $remaining = round((float) $lockedOrder->total - (float) $lockedOrder->amount_paid, 2);
            if ($remaining <= 0) {
                throw ValidationException::withMessages([
                    'payment_status' => __('There is no pending balance to receive.'),
                ]);
            }

            $lockedOrder->update([
                'amount_paid' => $lockedOrder->total,
                'payment_status' => PaymentStatusEnum::PAID->value,
            ]);
            $this->listingCache->invalidateAfterCommit();

            $updatedOrder = $lockedOrder->load('items');

            return $updatedOrder;
        });
    }

    public function receiveCodUpfrontPayment(Order $order): Order
    {
        return DB::transaction(function () use ($order): Order {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()
                ->whereKey($order->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $metadata = $lockedOrder->metadata ?? [];
            if ($lockedOrder->payment_method !== 'cash_on_delivery') {
                throw ValidationException::withMessages([
                    'payment_status' => __('Upfront payment can only be recorded for an active Cash on Delivery order.'),
                ]);
            }

            if (($metadata['source'] ?? null) === 'admin_whatsapp') {
                throw ValidationException::withMessages([
                    'payment_status' => __('The upfront payment was already recorded when this WhatsApp order was created.'),
                ]);
            }

            if (in_array($lockedOrder->status, [OrderStatusEnum::CANCELLED, OrderStatusEnum::REFUNDED], true)) {
                throw ValidationException::withMessages([
                    'payment_status' => __('Upfront payment cannot be recorded for a cancelled or refunded order.'),
                ]);
            }

            if (($metadata['cod_upfront_received'] ?? false) || (float) $lockedOrder->amount_paid > 0) {
                throw ValidationException::withMessages([
                    'payment_status' => __('The upfront payment has already been recorded.'),
                ]);
            }

            $upfrontAmount = (float) ($metadata['cod_upfront_required']
                ?? round((float) $lockedOrder->total * (int) ($metadata['cod_upfront_percentage'] ?? 20) / 100, 2));
            $lockedOrder->update([
                'amount_paid' => $upfrontAmount,
                'metadata' => [
                    ...$metadata,
                    'cod_upfront_percentage' => (int) ($metadata['cod_upfront_percentage'] ?? 20),
                    'cod_upfront_required' => $upfrontAmount,
                    'cod_upfront_received' => true,
                    'cod_paid' => false,
                ],
            ]);
            $this->listingCache->invalidateAfterCommit();

            $updatedOrder = $lockedOrder->load('items');
            DB::afterCommit(
                fn () => SendOrderPaymentStatusUpdateEmail::dispatch($updatedOrder, PaymentStatusEnum::PENDING),
            );

            return $updatedOrder;
        });
    }

    public function receiveCodPayment(Order $order): Order
    {
        return DB::transaction(function () use ($order): Order {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()
                ->whereKey($order->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $metadata = $lockedOrder->metadata ?? [];
            if (
                $lockedOrder->payment_method !== 'cash_on_delivery'
                || ($metadata['source'] ?? null) === 'admin_whatsapp'
                || in_array($lockedOrder->status, [OrderStatusEnum::CANCELLED, OrderStatusEnum::REFUNDED], true)
            ) {
                throw ValidationException::withMessages([
                    'payment_status' => __('Cash on Delivery payment can only be recorded for an active Cash on Delivery order.'),
                ]);
            }

            if (! ($metadata['cod_upfront_received'] ?? false)) {
                throw ValidationException::withMessages([
                    'payment_status' => __('Record the upfront payment before confirming Cash on Delivery payment.'),
                ]);
            }

            if (($metadata['cod_paid'] ?? false) || $lockedOrder->payment_status === PaymentStatusEnum::PAID->value) {
                throw ValidationException::withMessages([
                    'payment_status' => __('Cash on Delivery payment has already been recorded.'),
                ]);
            }

            $lockedOrder->update([
                'amount_paid' => $lockedOrder->total,
                'payment_status' => PaymentStatusEnum::PAID->value,
                'metadata' => [
                    ...$metadata,
                    'cod_paid' => true,
                ],
            ]);
            $this->listingCache->invalidateAfterCommit();

            return $lockedOrder->load('items');
        });
    }

    /**
     * Paginate orders for dashboard table with caching.
     *
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function paginateOrders(array $filters): LengthAwarePaginator
    {
        return $this->listingCache->rememberList($filters, function () use ($filters): LengthAwarePaginator {
            $query = Order::query()
                ->with(['items'])
                ->withCount('items');

            if (filled($filters['status'] ?? null) && $filters['status'] !== 'all') {
                $query->where('status', $filters['status']);
            }

            if (filled($filters['payment_status'] ?? null) && $filters['payment_status'] !== 'all') {
                $query->where('payment_status', $filters['payment_status']);
            }

            if (filled($filters['type'] ?? null) && $filters['type'] !== 'all') {
                $query->where('type', $filters['type']);
            }

            if (filled($filters['search'] ?? null)) {
                $search = trim((string) $filters['search']);
                $query->where(function (Builder $b) use ($search): void {
                    $b->where('order_number', 'like', "%{$search}%")
                        ->orWhere('customer_name', 'like', "%{$search}%")
                        ->orWhere('customer_email', 'like', "%{$search}%")
                        ->orWhere('customer_phone', 'like', "%{$search}%");
                });
            }

            $sort = $filters['sort'] ?? 'created_at';
            $direction = $filters['direction'] ?? 'desc';

            $perPage = max(5, min(100, (int) ($filters['per_page'] ?? 15)));
            $page = max(1, (int) ($filters['page'] ?? request()->input('page', 1)));

            $paginator = $query->orderBy($sort, $direction)
                ->orderBy('id', $direction)
                ->paginate($perPage, ['*'], 'page', $page)
                ->withQueryString();

            return $paginator->through(fn (Order $order): array => $this->presentOrder($order));
        });
    }

    /**
     * Format single order for presentation.
     *
     * @return array<string, mixed>
     */
    public function presentOrder(Order $order): array
    {
        $status = $order->status instanceof OrderStatusEnum
            ? $order->status
            : (OrderStatusEnum::tryFrom((string) $order->status) ?? OrderStatusEnum::PENDING);

        return [
            'id' => (int) $order->id,
            'order_number' => $order->order_number,
            'type' => $order->type,
            'status' => $status->value,
            'status_label' => $status->label(),
            'status_color' => $status->color(),
            'customer_name' => $order->customer_name,
            'customer_email' => $order->customer_email,
            'customer_phone' => $order->customer_phone,
            'customer_id' => $order->customer_id,
            'shipping_address' => $order->shipping_address,
            'notes' => $order->notes,
            'subtotal' => (float) $order->subtotal,
            'discount_amount' => (float) ($order->discount_amount ?? 0),
            'coupon_code' => $order->coupon_code,
            'total' => (float) $order->total,
            'amount_paid' => (float) $order->amount_paid,
            'currency' => $order->currency,
            'currency_icon' => $order->currency_icon,
            'payment_status' => $order->payment_status,
            'payment_method' => $order->payment_method,
            'metadata' => $order->metadata,
            'items_count' => $order->items_count ?? $order->items->count(),
            'items' => $order->items->map(fn ($item): array => [
                'id' => (int) $item->id,
                'product_id' => $item->product_id,
                'product_title' => $item->product_title,
                'product_slug' => $item->product_slug,
                'sku' => $item->sku,
                'selected_options' => $item->selected_options,
                'quantity' => (int) $item->quantity,
                'unit_price' => (float) $item->unit_price,
                'total_price' => (float) $item->total_price,
                'image_url' => $item->image_url,
            ])->all(),
            'created_at' => $order->created_at?->toIso8601String(),
            'created_at_human' => $order->created_at?->diffForHumans(),
        ];
    }

    /**
     * Generate unique human-readable order number.
     */
    public function generateOrderNumber(): string
    {
        do {
            $number = 'ORD-'.date('Ymd').'-'.strtoupper(Str::random(5));
        } while (Order::query()->where('order_number', $number)->exists());

        return $number;
    }

    /**
     * Build WhatsApp URL with prefilled message.
     *
     * @param  array<string, string>  $options
     */
    public function generateWhatsAppUrl(Product $product, array $options, int $quantity = 1): string
    {
        $settings = $this->settings->all();
        $contact = $settings['contact'] ?? [];
        $phone = ! empty($contact['whatsapp_number'])
            ? $contact['whatsapp_number']
            : ($contact['phone'] ?? '');

        // Sanitize phone number (strip spaces, dashes, plus)
        $cleanPhone = preg_replace('/[^0-9]/', '', $phone);
        if (empty($cleanPhone)) {
            // Default placeholder if no phone configured
            $cleanPhone = '923000000000';
        }

        $currency = $settings['general']['currency_icon'] ?? 'Rs.';
        $price = $product->sale_price ?? $product->price;

        $optsString = ! empty($options)
            ? implode(', ', array_map(fn ($k, $v) => "{$k}: {$v}", array_keys($options), array_values($options)))
            : 'Standard';

        $productUrl = url("/products/{$product->slug}");

        $message = "Hello SK Couture House!\n\n"
            ."I would like to place an order for:\n"
            ."*Product:* {$product->title}\n"
            .($product->sku ? "*SKU:* {$product->sku}\n" : '')
            ."*Options:* {$optsString}\n"
            ."*Quantity:* {$quantity}\n"
            ."*Price:* {$currency}".number_format((float) $price, 2)."\n"
            ."*Link:* {$productUrl}\n\n"
            .'Please let me know how to proceed with payment and delivery.';

        return 'https://wa.me/'.$cleanPhone.'?text='.urlencode($message);
    }
}
