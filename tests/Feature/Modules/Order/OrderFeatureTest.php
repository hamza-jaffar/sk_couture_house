<?php

use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Modules\Category\Enum\OrderTypeEnum;
use Modules\Category\Models\Category;
use Modules\Order\Enum\OrderStatusEnum;
use Modules\Order\Enum\PaymentStatusEnum;
use Modules\Order\Jobs\SendOrderConfirmationEmail;
use Modules\Order\Jobs\SendOrderPaymentStatusUpdateEmail;
use Modules\Order\Jobs\SendOrderStatusUpdateEmail;
use Modules\Order\Mail\OrderConfirmationMail;
use Modules\Order\Mail\OrderPaymentStatusUpdateMail;
use Modules\Order\Mail\OrderStatusUpdateMail;
use Modules\Order\Models\Order;
use Modules\Order\Services\CartService;
use Modules\Product\Models\Product;
use Modules\Setting\Models\SiteSetting;
use Modules\Setting\Services\SiteSettingService;
use Modules\User\Models\Role;
use Modules\User\Models\User;
use Spatie\Permission\Models\Permission;

beforeEach(function (): void {
    // Setup admin user with permissions
    Permission::findOrCreate('orders.view', 'web');
    Permission::findOrCreate('orders.update', 'web');

    $role = Role::findOrCreate('admin', 'web');
    $role->givePermissionTo(['orders.view', 'orders.update']);

    $this->admin = User::factory()->create();
    $this->admin->assignRole($role);
});

test('can add a direct product to cart', function (): void {
    $category = Category::factory()->create([
        'order_type' => OrderTypeEnum::DIRECT,
    ]);

    $product = Product::factory()->create([
        'category_id' => $category->id,
        'status' => 'published',
        'price' => 5000,
        'sale_price' => 4500,
    ]);

    $response = $this->post(route('cart.add'), [
        'product_id' => $product->id,
        'quantity' => 2,
        'selected_options' => ['Size' => 'M'],
    ]);

    $response->assertRedirect();
    $response->assertSessionHas('success');

    $cartService = app(CartService::class);
    expect($cartService->cartCount())->toBe(2);
    expect($cartService->cartTotal())->toBe(9000.0);
});

test('adding a whatsapp product redirects to whatsapp url', function (): void {
    $category = Category::factory()->create([
        'order_type' => OrderTypeEnum::WHATSAPP,
    ]);

    $product = Product::factory()->create([
        'category_id' => $category->id,
        'status' => 'published',
        'price' => 8000,
    ]);

    $response = $this->post(route('cart.add'), [
        'product_id' => $product->id,
        'quantity' => 1,
        'selected_options' => ['Size' => 'L'],
    ]);

    // Inertia::location or redirect to wa.me
    expect($response->getStatusCode())->toBeIn([302, 409]);
});

test('whatsapp redirect includes all configured product options', function (): void {
    $product = Product::factory()
        ->variable([
            ['name' => 'Color', 'values' => ['Ivory', 'Black']],
            ['name' => 'Size', 'values' => ['M', 'L']],
        ])
        ->create([
            'status' => 'published',
            'price' => 8000,
        ]);

    $query = http_build_query([
        'options' => [
            'Color' => 'Ivory',
            'Size' => 'M',
        ],
        'qty' => 2,
    ]);
    $response = $this->get(route('whatsapp.redirect', $product->slug).'?'.$query);

    $response->assertRedirect();

    $location = (string) $response->headers->get('Location');
    parse_str((string) parse_url($location, PHP_URL_QUERY), $whatsappQuery);

    expect($whatsappQuery['text'] ?? '')->toContain('Color: Ivory, Size: M');
});

test('can update and remove item in cart', function (): void {
    $product = Product::factory()->create([
        'status' => 'published',
        'price' => 3000,
    ]);

    $cartService = app(CartService::class);
    $cart = $cartService->addItem([
        'product_id' => $product->id,
        'product_title' => $product->title,
        'product_slug' => $product->slug,
        'unit_price' => 3000,
        'quantity' => 1,
        'selected_options' => ['Size' => 'S'],
    ]);

    $key = array_key_first($cart);

    // Update quantity
    $response = $this->patch(route('cart.update', $key), [
        'quantity' => 3,
    ]);
    $response->assertRedirect();
    expect($cartService->cartCount())->toBe(3);

    // Remove item
    $response = $this->delete(route('cart.remove', $key));
    $response->assertRedirect();
    expect($cartService->cartCount())->toBe(0);
});

test('admin can update payment status', function (): void {
    Queue::fake([SendOrderPaymentStatusUpdateEmail::class]);
    $order = Order::factory()->create([
        'payment_status' => PaymentStatusEnum::PENDING->value,
    ]);

    $response = $this->actingAs($this->admin)->patch(
        route('dashboard.orders.update-payment-status', $order->order_number),
        ['payment_status' => PaymentStatusEnum::PAID->value],
    );

    $response->assertRedirect();
    expect($order->fresh()->payment_status)->toBe(PaymentStatusEnum::PAID->value);
    Queue::assertPushed(
        SendOrderPaymentStatusUpdateEmail::class,
        fn (SendOrderPaymentStatusUpdateEmail $job): bool => $job->paymentStatus === PaymentStatusEnum::PAID,
    );
});

test('payment status updates reject unsupported values', function (): void {
    $order = Order::factory()->create([
        'payment_status' => PaymentStatusEnum::PENDING->value,
    ]);

    $this->actingAs($this->admin)
        ->from(route('dashboard.orders.show', $order->order_number))
        ->patch(route('dashboard.orders.update-payment-status', $order->order_number), [
            'payment_status' => 'unknown',
        ])
        ->assertRedirect(route('dashboard.orders.show', $order->order_number))
        ->assertSessionHasErrors('payment_status');

    expect($order->fresh()->payment_status)->toBe(PaymentStatusEnum::PENDING->value);
});

test('checkout stores order, clears cart, and queues email confirmation', function (): void {
    Queue::fake([SendOrderConfirmationEmail::class]);

    $product = Product::factory()->create([
        'status' => 'published',
        'price' => 7500,
    ]);

    $cartService = app(CartService::class);
    $cartService->addItem([
        'product_id' => $product->id,
        'product_title' => $product->title,
        'product_slug' => $product->slug,
        'unit_price' => 7500,
        'quantity' => 2,
        'selected_options' => ['Size' => 'M'],
    ]);

    $response = $this->post(route('checkout.store'), [
        'customer_name' => 'Fatima Noor',
        'customer_email' => 'fatima@example.com',
        'customer_phone' => '03001234567',
        'shipping_address' => [
            'line1' => 'Plot 45, Street 10',
            'city' => 'Lahore',
            'region' => 'Punjab',
            'postal_code' => '54000',
            'country' => 'Pakistan',
        ],
        'payment_method' => 'cash_on_delivery',
        'notes' => 'Please call before delivery',
    ]);

    $order = Order::query()->where('customer_email', 'fatima@example.com')->first();
    expect($order)->not->toBeNull();
    expect((float) $order->total)->toBe(15000.0);
    expect($order->items)->toHaveCount(1);
    expect($cartService->cartCount())->toBe(0);

    $response->assertRedirect(route('checkout.success', $order->order_number));

    Queue::assertPushed(SendOrderConfirmationEmail::class);
});

test('admin can view and update order status', function (): void {
    Queue::fake([SendOrderStatusUpdateEmail::class, SendOrderPaymentStatusUpdateEmail::class]);
    $order = Order::factory()->create([
        'status' => OrderStatusEnum::PENDING->value,
    ]);

    $response = $this->actingAs($this->admin)->get(route('dashboard.orders.index'));
    $response->assertOk();

    $response = $this->actingAs($this->admin)->get(route('dashboard.orders.show', $order->order_number));
    $response->assertOk();

    $response = $this->actingAs($this->admin)->patch(
        route('dashboard.orders.update-status', $order->order_number),
        ['status' => OrderStatusEnum::CONFIRMED->value]
    );

    $response->assertRedirect();
    expect($order->fresh()->status)->toBe(OrderStatusEnum::CONFIRMED);
    Queue::assertPushed(SendOrderStatusUpdateEmail::class, fn (SendOrderStatusUpdateEmail $job): bool => $job->status === OrderStatusEnum::CONFIRMED);
});

test('sends status update emails for confirmed shipped cancelled and refunded changes', function (): void {
    Queue::fake([SendOrderStatusUpdateEmail::class, SendOrderPaymentStatusUpdateEmail::class]);
    $order = Order::factory()->create([
        'status' => OrderStatusEnum::PENDING->value,
        'payment_status' => PaymentStatusEnum::PENDING->value,
    ]);
    $statuses = [
        OrderStatusEnum::CONFIRMED,
        OrderStatusEnum::SHIPPED,
        OrderStatusEnum::CANCELLED,
        OrderStatusEnum::REFUNDED,
    ];

    foreach ($statuses as $status) {
        $this->actingAs($this->admin)->patch(
            route('dashboard.orders.update-status', $order->order_number),
            ['status' => $status->value],
        )->assertRedirect();

        Queue::assertPushed(
            SendOrderStatusUpdateEmail::class,
            fn (SendOrderStatusUpdateEmail $job): bool => $job->status === $status,
        );
        if ($status === OrderStatusEnum::REFUNDED) {
            Queue::assertPushed(
                SendOrderPaymentStatusUpdateEmail::class,
                fn (SendOrderPaymentStatusUpdateEmail $job): bool => $job->paymentStatus === PaymentStatusEnum::REFUNDED,
            );
        }
    }

    expect($order->fresh()->status)->toBe(OrderStatusEnum::REFUNDED)
        ->and($order->fresh()->payment_status)->toBe(PaymentStatusEnum::REFUNDED->value);
});

test('order confirmation emails are sent separately to customer and configured admin', function (): void {
    Mail::fake();
    SiteSetting::query()->create([
        'group' => 'contact',
        'payload' => [
            'email' => 'store@example.test',
            'order_notification_email' => 'orders@example.test',
        ],
    ]);
    $order = Order::factory()->create([
        'customer_email' => 'customer@example.test',
    ]);

    (new SendOrderConfirmationEmail($order))->handle(app(SiteSettingService::class));

    Mail::assertSent(
        OrderConfirmationMail::class,
        fn (OrderConfirmationMail $mail): bool => $mail->hasTo('customer@example.test'),
    );
    Mail::assertSent(
        OrderConfirmationMail::class,
        fn (OrderConfirmationMail $mail): bool => $mail->hasTo('orders@example.test'),
    );
});

test('order status email is sent separately to customer and configured admin', function (): void {
    Mail::fake();
    SiteSetting::query()->create([
        'group' => 'contact',
        'payload' => [
            'email' => 'store@example.test',
            'order_notification_email' => 'orders@example.test',
        ],
    ]);
    $order = Order::factory()->create([
        'customer_email' => 'customer@example.test',
    ]);

    (new SendOrderStatusUpdateEmail($order, OrderStatusEnum::SHIPPED))
        ->handle(app(SiteSettingService::class));

    Mail::assertSent(
        OrderStatusUpdateMail::class,
        fn (OrderStatusUpdateMail $mail): bool => $mail->hasTo('customer@example.test')
            && $mail->status === OrderStatusEnum::SHIPPED,
    );
    Mail::assertSent(
        OrderStatusUpdateMail::class,
        fn (OrderStatusUpdateMail $mail): bool => $mail->hasTo('orders@example.test')
            && $mail->status === OrderStatusEnum::SHIPPED,
    );
});

test('order status email shares the order confirmation layout', function (): void {
    $order = Order::factory()->create();

    $html = (new OrderStatusUpdateMail($order, OrderStatusEnum::SHIPPED))->render();

    expect($html)
        ->toContain('SK COUTURE HOUSE')
        ->toContain('Order Update')
        ->toContain('Delivery Details')
        ->toContain('Grand Total')
        ->toContain('Payment Method')
        ->toContain('New status')
        ->toContain('Shipped');
});

test('payment status update email is sent separately to customer and configured admin', function (): void {
    Mail::fake();
    SiteSetting::query()->create([
        'group' => 'contact',
        'payload' => [
            'email' => 'store@example.test',
            'order_notification_email' => 'orders@example.test',
        ],
    ]);
    $order = Order::factory()->create([
        'customer_email' => 'customer@example.test',
    ]);

    (new SendOrderPaymentStatusUpdateEmail($order, PaymentStatusEnum::PAID))
        ->handle(app(SiteSettingService::class));

    Mail::assertSent(
        OrderPaymentStatusUpdateMail::class,
        fn (OrderPaymentStatusUpdateMail $mail): bool => $mail->hasTo('customer@example.test')
            && $mail->paymentStatus === PaymentStatusEnum::PAID,
    );
    Mail::assertSent(
        OrderPaymentStatusUpdateMail::class,
        fn (OrderPaymentStatusUpdateMail $mail): bool => $mail->hasTo('orders@example.test')
            && $mail->paymentStatus === PaymentStatusEnum::PAID,
    );

    $html = (new OrderPaymentStatusUpdateMail($order, PaymentStatusEnum::PAID))->render();
    expect($html)
        ->toContain('SK COUTURE HOUSE')
        ->toContain('Payment Update')
        ->toContain('Delivery Details')
        ->toContain('Grand Total')
        ->toContain('Payment status')
        ->toContain('Paid');
});

test('guest cannot access dashboard orders', function (): void {
    $response = $this->get(route('dashboard.orders.index'));
    $response->assertRedirect(route('login'));
});
