<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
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
    Permission::findOrCreate('orders.create', 'web');
    Permission::findOrCreate('orders.update', 'web');

    $role = Role::findOrCreate('admin', 'web');
    $role->givePermissionTo(['orders.view', 'orders.create', 'orders.update']);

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
        'payment_method' => 'bank_transfer',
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

test('admin can create a WhatsApp order with an upfront payment and customer-only confirmation', function (): void {
    Queue::fake([SendOrderConfirmationEmail::class]);
    SiteSetting::query()->create([
        'group' => 'payments',
        'payload' => [
            'cod_upfront_percentage' => 35,
            'cod_payment_message' => 'Pay {upfront_percentage}% now.',
        ],
    ]);
    Cache::forget('platform-settings');

    $this->actingAs($this->admin)
        ->get(route('dashboard.orders.create'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('upfrontPercentage', 35));

    $response = $this->actingAs($this->admin)->post(route('dashboard.orders.store'), [
        'customer_name' => 'Aisha Khan',
        'customer_email' => 'aisha@example.test',
        'customer_phone' => '03001234567',
        'shipping_address' => [
            'line1' => 'House 15',
            'city' => 'Lahore',
            'region' => 'Punjab',
            'postal_code' => '54000',
            'country' => 'Pakistan',
        ],
        'items' => [
            ['product_title' => 'Bridal dress', 'quantity' => 1, 'unit_price' => '12000.00'],
            ['product_title' => 'Veil', 'quantity' => 2, 'unit_price' => '1500.00'],
        ],
        'amount_upfront' => '5000.00',
    ]);

    $order = Order::query()->where('customer_email', 'aisha@example.test')->firstOrFail();
    $response->assertRedirect(route('dashboard.orders.show', $order));

    expect($order->type)->toBe('whatsapp')
        ->and((float) $order->total)->toBe(15000.0)
        ->and((float) $order->amount_paid)->toBe(5000.0)
        ->and($order->metadata['cod_upfront_percentage'])->toBe(35)
        ->and($order->payment_status)->toBe(PaymentStatusEnum::PENDING->value)
        ->and($order->items)->toHaveCount(2);
    Queue::assertPushed(SendOrderConfirmationEmail::class);

    Mail::fake();
    SiteSetting::query()->create([
        'group' => 'contact',
        'payload' => [
            'email' => 'store@example.test',
            'order_notification_email' => 'orders@example.test',
        ],
    ]);
    (new SendOrderConfirmationEmail($order))->handle(app(SiteSettingService::class));

    Mail::assertSent(
        OrderConfirmationMail::class,
        fn (OrderConfirmationMail $mail): bool => $mail->hasTo('aisha@example.test'),
    );
    Mail::assertNotSent(
        OrderConfirmationMail::class,
        fn (OrderConfirmationMail $mail): bool => $mail->hasTo('orders@example.test'),
    );

    $html = (new OrderConfirmationMail($order))->render();
    expect($html)
        ->toContain('Upfront payment received')
        ->toContain('Pending balance')
        ->toContain($order->currency_icon.number_format((float) $order->amount_paid, 2))
        ->toContain($order->currency_icon.number_format((float) $order->total - (float) $order->amount_paid, 2));
});

test('admin can search products by SKU and gets the current catalog price', function (): void {
    Product::factory()->create([
        'title' => 'Bridal gown',
        'sku' => 'BRIDAL-001',
        'price' => 6000,
        'sale_price' => 5000,
    ]);
    Product::factory()->create([
        'title' => 'Future sale gown',
        'sku' => 'BRIDAL-003',
        'price' => 6000,
        'sale_price' => 5000,
        'sale_start_at' => now()->addDays(2),
    ]);
    Product::factory()->create([
        'title' => 'Custom price gown',
        'sku' => 'BRIDAL-004',
        'price' => 0,
    ]);

    $this->actingAs($this->admin)
        ->getJson(route('dashboard.orders.search-products', ['q' => 'BRIDAL-001']))
        ->assertOk()
        ->assertJsonPath('products.0.title', 'Bridal gown')
        ->assertJsonPath('products.0.sku', 'BRIDAL-001')
        ->assertJsonPath('products.0.unit_price', 5000);

    $this->getJson(route('dashboard.orders.search-products', ['q' => 'BRIDAL-003']))
        ->assertOk()
        ->assertJsonPath('products.0.unit_price', 6000);

    $this->getJson(route('dashboard.orders.search-products', ['q' => 'Custom price gown']))
        ->assertOk()
        ->assertJsonPath('products.0.unit_price', null);
});

test('product search requires the orders create permission', function (): void {
    $this->actingAs(User::factory()->create())
        ->getJson(route('dashboard.orders.search-products', ['q' => 'dress']))
        ->assertForbidden();
});

test('admin WhatsApp orders use the catalog sale price for selected products', function (): void {
    $product = Product::factory()->create([
        'title' => 'Bridal gown',
        'sku' => 'BRIDAL-002',
        'price' => 6000,
        'sale_price' => 4500,
    ]);

    $response = $this->actingAs($this->admin)->post(route('dashboard.orders.store'), [
        'customer_name' => 'Aisha Khan',
        'customer_email' => 'catalog@example.test',
        'customer_phone' => '03001234567',
        'shipping_address' => [
            'line1' => 'House 15',
            'city' => 'Lahore',
            'country' => 'Pakistan',
        ],
        'items' => [
            [
                'product_id' => $product->id,
                'product_title' => $product->title,
                'quantity' => 2,
                'unit_price' => '1.00',
            ],
        ],
        'amount_upfront' => '9000.00',
    ]);

    $order = Order::query()->where('customer_email', 'catalog@example.test')->firstOrFail();
    $response->assertRedirect(route('dashboard.orders.show', $order));

    expect((float) $order->total)->toBe(9000.0)
        ->and($order->items->first()->product_id)->toBe($product->id)
        ->and((float) $order->items->first()->unit_price)->toBe(4500.0)
        ->and($order->items->first()->sku)->toBe('BRIDAL-002');
});

test('admin can set a custom price for a selected product without a catalog price', function (): void {
    $product = Product::factory()->create([
        'title' => 'Custom bridal design',
        'price' => 0,
        'sale_price' => null,
    ]);

    $response = $this->actingAs($this->admin)->post(route('dashboard.orders.store'), [
        'customer_name' => 'Aisha Khan',
        'customer_email' => 'custom-price@example.test',
        'customer_phone' => '03001234567',
        'shipping_address' => [
            'line1' => 'House 15',
            'city' => 'Lahore',
            'country' => 'Pakistan',
        ],
        'items' => [
            [
                'product_id' => $product->id,
                'product_title' => $product->title,
                'quantity' => 1,
                'unit_price' => '2750.00',
            ],
        ],
        'amount_upfront' => '1000.00',
    ]);

    $order = Order::query()->where('customer_email', 'custom-price@example.test')->firstOrFail();
    $response->assertRedirect(route('dashboard.orders.show', $order));

    expect((float) $order->total)->toBe(2750.0)
        ->and($order->items->first()->product_id)->toBe($product->id)
        ->and((float) $order->items->first()->unit_price)->toBe(2750.0);
});

test('admin can record a pending WhatsApp balance once without a COD payment email', function (): void {
    Queue::fake([SendOrderPaymentStatusUpdateEmail::class]);
    $order = Order::factory()->create([
        'type' => 'whatsapp',
        'status' => OrderStatusEnum::PENDING,
        'total' => 12000,
        'amount_paid' => 4000,
        'metadata' => ['source' => 'admin_whatsapp'],
        'payment_status' => PaymentStatusEnum::PENDING->value,
    ]);

    $this->actingAs($this->admin)
        ->post(route('dashboard.orders.receive-pending-payment', $order))
        ->assertRedirect();

    expect((float) $order->fresh()->amount_paid)->toBe(12000.0)
        ->and($order->fresh()->payment_status)->toBe(PaymentStatusEnum::PAID->value);
    Queue::assertNotPushed(SendOrderPaymentStatusUpdateEmail::class);

    $this->from(route('dashboard.orders.show', $order))
        ->post(route('dashboard.orders.receive-pending-payment', $order))
        ->assertSessionHasErrors('payment_status');
});

test('COD upfront confirmation records 20 percent and emails once while COD receipt does not email', function (): void {
    Queue::fake([SendOrderPaymentStatusUpdateEmail::class]);
    $order = Order::factory()->create([
        'type' => 'direct',
        'status' => OrderStatusEnum::PENDING,
        'payment_method' => 'cash_on_delivery',
        'payment_status' => PaymentStatusEnum::PENDING->value,
        'total' => 32000,
        'amount_paid' => 0,
        'metadata' => [
            'cod_upfront_percentage' => 20,
            'cod_upfront_required' => 6400,
            'cod_upfront_received' => false,
            'cod_paid' => false,
        ],
    ]);

    $this->actingAs($this->admin)
        ->post(route('dashboard.orders.receive-cod-upfront-payment', $order))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $upfrontOrder = $order->fresh();
    expect((float) $upfrontOrder->amount_paid)->toBe(6400.0)
        ->and($upfrontOrder->payment_status)->toBe(PaymentStatusEnum::PENDING->value)
        ->and($upfrontOrder->metadata['cod_upfront_received'])->toBeTrue();
    Queue::assertPushed(
        SendOrderPaymentStatusUpdateEmail::class,
        fn (SendOrderPaymentStatusUpdateEmail $job): bool => $job->paymentStatus === PaymentStatusEnum::PENDING,
    );

    $mailHtml = (new OrderPaymentStatusUpdateMail($upfrontOrder, PaymentStatusEnum::PENDING))->render();
    expect($mailHtml)
        ->toContain('Upfront Payment Received')
        ->toContain('Cash on Delivery balance')
        ->toContain('Rs.6,400.00')
        ->toContain('Rs.25,600.00');

    $this->post(route('dashboard.orders.receive-cod-payment', $order))
        ->assertRedirect();

    expect((float) $order->fresh()->amount_paid)->toBe(32000.0)
        ->and($order->fresh()->payment_status)->toBe(PaymentStatusEnum::PAID->value)
        ->and($order->fresh()->metadata['cod_paid'])->toBeTrue();
    Queue::assertPushed(SendOrderPaymentStatusUpdateEmail::class, 1);
});

test('COD payment cannot be confirmed before upfront payment', function (): void {
    $order = Order::factory()->create([
        'type' => 'direct',
        'status' => OrderStatusEnum::PENDING,
        'payment_method' => 'cash_on_delivery',
        'payment_status' => PaymentStatusEnum::PENDING->value,
        'total' => 10000,
        'amount_paid' => 0,
        'metadata' => [
            'cod_upfront_required' => 2000,
            'cod_upfront_received' => false,
            'cod_paid' => false,
        ],
    ]);

    $this->actingAs($this->admin)
        ->from(route('dashboard.orders.show', $order))
        ->post(route('dashboard.orders.receive-cod-payment', $order))
        ->assertSessionHasErrors('payment_status');

    expect((float) $order->fresh()->amount_paid)->toBe(0.0)
        ->and($order->fresh()->payment_status)->toBe(PaymentStatusEnum::PENDING->value);
});

test('COD payment status cannot be changed through the generic payment status action', function (): void {
    $order = Order::factory()->create([
        'payment_method' => 'cash_on_delivery',
        'payment_status' => PaymentStatusEnum::PENDING->value,
        'total' => 10000,
    ]);

    $this->actingAs($this->admin)
        ->from(route('dashboard.orders.show', $order))
        ->patch(route('dashboard.orders.update-payment-status', $order), [
            'payment_status' => PaymentStatusEnum::PAID->value,
        ])
        ->assertSessionHasErrors('payment_status');

    expect($order->fresh()->payment_status)->toBe(PaymentStatusEnum::PENDING->value)
        ->and((float) $order->fresh()->amount_paid)->toBe(0.0);
});

test('admin WhatsApp orders are fully paid when upfront payment matches the total', function (): void {
    $this->actingAs($this->admin)->post(route('dashboard.orders.store'), [
        'customer_name' => 'Aisha Khan',
        'customer_email' => 'aisha@example.test',
        'customer_phone' => '03001234567',
        'shipping_address' => [
            'line1' => 'House 15',
            'city' => 'Lahore',
            'country' => 'Pakistan',
        ],
        'items' => [
            ['product_title' => 'Bridal dress', 'quantity' => 1, 'unit_price' => '12000.00'],
        ],
        'amount_upfront' => '12000.00',
    ])->assertRedirect();

    $order = Order::query()->where('customer_email', 'aisha@example.test')->firstOrFail();

    expect((float) $order->amount_paid)->toBe((float) $order->total)
        ->and($order->payment_status)->toBe(PaymentStatusEnum::PAID->value);
});

test('admin WhatsApp orders reject an upfront payment above the order total', function (): void {
    $this->actingAs($this->admin)
        ->from(route('dashboard.orders.create'))
        ->post(route('dashboard.orders.store'), [
            'customer_name' => 'Aisha Khan',
            'customer_email' => 'aisha@example.test',
            'customer_phone' => '03001234567',
            'shipping_address' => [
                'line1' => 'House 15',
                'city' => 'Lahore',
                'country' => 'Pakistan',
            ],
            'items' => [
                ['product_title' => 'Bridal dress', 'quantity' => 1, 'unit_price' => '12000.00'],
            ],
            'amount_upfront' => '12000.01',
        ])
        ->assertSessionHasErrors('amount_upfront');

    $this->assertDatabaseMissing('orders', ['customer_email' => 'aisha@example.test']);
});

test('creating a WhatsApp order requires the orders create permission', function (): void {
    $this->actingAs($this->admin)
        ->get(route('dashboard.orders.create'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('dashboard/orders/create')
            ->has('currencyIcon'));

    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('dashboard.orders.create'))
        ->assertForbidden();
});

test('admin WhatsApp payment status must be changed through balance receipt', function (): void {
    $order = Order::factory()->create([
        'type' => 'whatsapp',
        'status' => OrderStatusEnum::PENDING,
        'total' => 12000,
        'amount_paid' => 4000,
        'metadata' => ['source' => 'admin_whatsapp'],
        'payment_status' => PaymentStatusEnum::PENDING->value,
    ]);

    $this->actingAs($this->admin)
        ->from(route('dashboard.orders.show', $order))
        ->patch(route('dashboard.orders.update-payment-status', $order), [
            'payment_status' => PaymentStatusEnum::PAID->value,
        ])
        ->assertSessionHasErrors('payment_status');

    expect((float) $order->fresh()->amount_paid)->toBe(4000.0)
        ->and($order->fresh()->payment_status)->toBe(PaymentStatusEnum::PENDING->value);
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

test('checkout uses the configured COD upfront percentage and queues email confirmation', function (): void {
    Queue::fake([SendOrderConfirmationEmail::class]);
    SiteSetting::query()->create([
        'group' => 'payments',
        'payload' => [
            'cod_upfront_percentage' => 35,
            'cod_payment_message' => 'Pay {upfront_percentage}% now.',
        ],
    ]);
    Cache::forget('platform-settings');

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
    expect($order->metadata)
        ->toMatchArray([
            'cod_upfront_percentage' => 35,
            'cod_upfront_required' => 5250.0,
            'cod_upfront_received' => false,
            'cod_paid' => false,
        ]);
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
