<?php

namespace Modules\Order\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Order\Enum\OrderStatusEnum;
use Modules\Order\Enum\PaymentStatusEnum;
use Modules\Order\Http\Requests\CreateWhatsAppOrderRequest;
use Modules\Order\Http\Requests\OrderIndexRequest;
use Modules\Order\Http\Requests\UpdateOrderPaymentStatusRequest;
use Modules\Order\Http\Requests\UpdateOrderStatusRequest;
use Modules\Order\Models\Order;
use Modules\Order\Services\OrderService;
use Modules\Setting\Services\SiteSettingService;

class OrderController
{
    public function __construct(
        protected OrderService $orderService,
    ) {}

    /**
     * Display a listing of orders for the dashboard.
     */
    public function index(OrderIndexRequest $request): Response
    {
        $filters = $request->validated();

        return Inertia::render('dashboard/orders/index', [
            'orders' => Inertia::defer(
                fn () => $this->orderService->paginateOrders($filters),
                'order-list',
            ),
            'statusOptions' => Inertia::defer(
                fn () => OrderStatusEnum::options(),
                'order-options',
            ),
            'filters' => [
                'search' => $filters['search'] ?? '',
                'status' => $filters['status'] ?? 'all',
                'type' => $filters['type'] ?? 'all',
                'payment_status' => $filters['payment_status'] ?? 'all',
                'sort' => $filters['sort'] ?? 'created_at',
                'direction' => $filters['direction'] ?? 'desc',
                'per_page' => (int) ($filters['per_page'] ?? 15),
                'page' => (int) ($filters['page'] ?? 1),
            ],
        ]);
    }

    public function create(SiteSettingService $settings): Response
    {
        $platformSettings = $settings->all();

        return Inertia::render('dashboard/orders/create', [
            'currencyIcon' => $platformSettings['general']['currency_icon'] ?? 'Rs.',
            'upfrontPercentage' => $platformSettings['payments']['cod_upfront_percentage'] ?? 20,
        ]);
    }

    public function store(CreateWhatsAppOrderRequest $request): RedirectResponse
    {
        $order = $this->orderService->createAdminWhatsAppOrder(
            $request->validated(),
            (int) $request->user()->getKey(),
        );

        return redirect()
            ->route('dashboard.orders.show', $order)
            ->with('success', "WhatsApp order #{$order->order_number} created.");
    }

    public function searchProducts(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:120'],
        ]);

        return response()->json([
            'products' => $this->orderService->searchProducts($validated['q']),
        ]);
    }

    /**
     * Display the specified order details.
     */
    public function show(Order $order): Response
    {
        $order->load(['items', 'user']);

        return Inertia::render('dashboard/orders/show', [
            'order' => $this->orderService->presentOrder($order),
            'statusOptions' => OrderStatusEnum::options(),
            'paymentStatusOptions' => PaymentStatusEnum::options(),
        ]);
    }

    /**
     * Update the status of an order.
     */
    public function updateStatus(UpdateOrderStatusRequest $request, Order $order): RedirectResponse
    {
        $this->orderService->updateStatus($order, $request->validated('status'));

        return redirect()->back()->with('success', "Order #{$order->order_number} status updated.");
    }

    public function updatePaymentStatus(
        UpdateOrderPaymentStatusRequest $request,
        Order $order,
    ): RedirectResponse {
        $this->orderService->updatePaymentStatus($order, $request->validated('payment_status'));

        return redirect()->back()->with('success', "Order #{$order->order_number} payment status updated.");
    }

    public function receivePendingPayment(Order $order): RedirectResponse
    {
        $this->orderService->receivePendingPayment($order);

        return redirect()->back()->with('success', "Pending payment for order #{$order->order_number} received.");
    }

    public function receiveCodUpfrontPayment(Order $order): RedirectResponse
    {
        $this->orderService->receiveCodUpfrontPayment($order);

        return redirect()->back()->with('success', "Upfront payment for order #{$order->order_number} received.");
    }

    public function receiveCodPayment(Order $order): RedirectResponse
    {
        $this->orderService->receiveCodPayment($order);

        return redirect()->back()->with('success', "Cash on Delivery payment for order #{$order->order_number} received.");
    }
}
