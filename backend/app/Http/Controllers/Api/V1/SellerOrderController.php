<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Order\SellerCancelOrderRequest;
use App\Http\Requests\Api\V1\Order\ShipOrderRequest;
use App\Http\Resources\Api\V1\OrderResource;
use App\Models\Order;
use App\Services\Order\OrderCancellationService;
use App\Services\Order\OrderFulfillmentService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SellerOrderController extends Controller
{
    public function __construct(
        protected OrderFulfillmentService $fulfillmentService,
        protected OrderCancellationService $cancellationService
    ) {}

    /**
     * List orders for the authenticated seller (M-SL-05).
     */
    public function index(Request $request): JsonResponse
    {
        $perPage = min(max((int) $request->input('per_page', 12), 1), 100);
        $paginator = $this->fulfillmentService->listSellerOrders(
            $request->user(),
            $request->only(['status', 'q']),
            $perPage
        );

        return ApiResponse::paginated(
            $paginator,
            OrderResource::collection($paginator->items()),
            'Lấy danh sách đơn bán thành công.'
        );
    }

    /**
     * Seller marks order as preparing (M-SL-06 / PAID -> PREPARING).
     */
    public function prepare(Request $request, int $id): JsonResponse
    {
        $order = Order::findOrFail($id);
        $updatedOrder = $this->fulfillmentService->markPreparing($request->user(), $order);

        return ApiResponse::success(
            new OrderResource($updatedOrder),
            'Đã chuyển đơn hàng sang trạng thái chuẩn bị hàng.'
        );
    }

    /**
     * Seller directly cancels an order at PAID or PREPARING (P9-03).
     */
    public function cancel(SellerCancelOrderRequest $request, int $id): JsonResponse
    {
        $order = Order::findOrFail($id);
        $updatedOrder = $this->cancellationService->sellerDirectCancel(
            $request->user(),
            $order,
            $request->input('reason')
        );

        return ApiResponse::success(
            new OrderResource($updatedOrder),
            'Đã hủy đơn hàng thành công. Toàn bộ tiền hàng đã được hoàn lại cho người mua.'
        );
    }

    /**
     * Seller marks order as shipped with tracking details (M-SL-07 / PREPARING -> SHIPPED).
     */
    public function ship(ShipOrderRequest $request, int $id): JsonResponse
    {
        $order = Order::findOrFail($id);
        $updatedOrder = $this->fulfillmentService->shipOrder($request->user(), $order, $request->validated());

        return ApiResponse::success(
            new OrderResource($updatedOrder),
            'Đã cập nhật vận đơn và giao hàng cho đơn vị vận chuyển.'
        );
    }

    /**
     * Unified seller order status transition endpoint:
     * PATCH /api/v1/seller/orders/{id}/status
     * Supports:
     * - PAID -> PREPARING
     * - PREPARING (or PAID) -> SHIPPING / SHIPPED (with optional shipping_carrier / carrier_name & tracking_code)
     * - SHIPPED -> DELIVERED
     * - PENDING_PAYMENT / PAID / PREPARING -> CANCELLED (with cancel_reason)
     */
    public function updateStatus(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', 'in:PREPARING,SHIPPING,SHIPPED,DELIVERED,CANCELLED'],
            'shipping_carrier' => ['nullable', 'string', 'max:100'],
            'carrier_name' => ['nullable', 'string', 'max:100'],
            'tracking_code' => ['nullable', 'string', 'max:100'],
            'shipping_note' => ['nullable', 'string', 'max:500'],
            'cancel_reason' => ['nullable', 'string', 'max:500'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $order = Order::findOrFail($id);
        $targetStatus = strtoupper(trim($validated['status']));
        $seller = $request->user();

        if ($targetStatus === 'PREPARING') {
            $updatedOrder = $this->fulfillmentService->markPreparing($seller, $order);

            return ApiResponse::success(
                new OrderResource($updatedOrder),
                'Đã chuyển đơn hàng sang trạng thái Đang chuẩn bị.'
            );
        }

        if ($targetStatus === 'SHIPPING' || $targetStatus === 'SHIPPED') {
            $carrier = $validated['shipping_carrier'] ?? $validated['carrier_name'] ?? null;
            $updatedOrder = $this->fulfillmentService->shipOrder($seller, $order, [
                'carrier_name' => $carrier,
                'tracking_code' => $validated['tracking_code'] ?? null,
                'shipping_note' => $validated['shipping_note'] ?? null,
            ]);

            return ApiResponse::success(
                new OrderResource($updatedOrder),
                'Đã cập nhật vận đơn và chuyển đơn hàng sang trạng thái Đang giao.'
            );
        }

        if ($targetStatus === 'DELIVERED') {
            $updatedOrder = $this->fulfillmentService->markDelivered($seller, $order);

            return ApiResponse::success(
                new OrderResource($updatedOrder),
                'Đã đánh dấu đơn hàng là Đã giao thành công.'
            );
        }

        $cancelReason = trim((string) ($validated['cancel_reason'] ?? $validated['reason'] ?? ''));
        if ($cancelReason === '') {
            $cancelReason = 'Người bán hủy đơn hàng trước khi giao vận.';
        }

        $updatedOrder = $this->cancellationService->sellerDirectCancel($seller, $order, $cancelReason);

        return ApiResponse::success(
            new OrderResource($updatedOrder),
            'Đã hủy đơn hàng thành công.'
        );
    }

    /**
     * Seller advances shipping tracking step by 1 (SHIPPING steps 1 -> 2 -> 3 -> 4 -> 5/DELIVERED).
     */
    public function advanceTracking(Request $request, int $id): JsonResponse
    {
        $order = Order::findOrFail($id);
        $updatedOrder = $this->fulfillmentService->advanceTracking($request->user(), $order);

        $isDelivered = ($updatedOrder->order_status?->value ?? (string) $updatedOrder->order_status) === 'DELIVERED';

        return ApiResponse::success(
            new OrderResource($updatedOrder),
            $isDelivered
                ? 'Đã xác nhận giao hàng thành công và gửi thông báo cho người mua.'
                : 'Đã cập nhật chặng vận chuyển tiếp theo thành công.'
        );
    }

    /**
     * Seller marks order as delivered (SHIPPED -> DELIVERED) and freezes auto_complete_at.
     */
    public function deliver(Request $request, int $id): JsonResponse
    {
        $order = Order::findOrFail($id);
        $updatedOrder = $this->fulfillmentService->markDelivered($request->user(), $order);

        return ApiResponse::success(
            new OrderResource($updatedOrder),
            'Đã đánh dấu đơn hàng được giao thành công.'
        );
    }
}
