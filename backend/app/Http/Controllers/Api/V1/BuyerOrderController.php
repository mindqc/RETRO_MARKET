<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\DisputeStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\RolePermissionDeniedException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Order\CancelOrderRequest;
use App\Http\Requests\Api\V1\Order\RespondCancelOrderRequest;
use App\Http\Resources\Api\V1\OrderResource;
use App\Models\Order;
use App\Services\Escrow\EscrowReleaseService;
use App\Services\Order\OrderCancellationService;
use App\Services\Order\OrderExpirationService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BuyerOrderController extends Controller
{
    public function __construct(
        protected OrderCancellationService $cancellationService,
        protected EscrowReleaseService $escrowReleaseService,
        protected ?OrderExpirationService $orderExpirationService = null
    ) {
        $this->orderExpirationService = $this->orderExpirationService ?? app(OrderExpirationService::class);
    }

    /**
     * List current buyer purchases (M-OR-03).
     */
    public function index(Request $request): JsonResponse
    {
        $buyerId = $request->user()->id;

        // Lazily expire any overdue unpaid orders belonging to this buyer
        $overdueOrderIds = Order::where('buyer_id', $buyerId)
            ->where('order_status', OrderStatus::PENDING_PAYMENT)
            ->where('payment_status', PaymentStatus::UNPAID)
            ->where('payment_expires_at', '<=', now('Asia/Ho_Chi_Minh'))
            ->pluck('id');

        foreach ($overdueOrderIds as $overdueOrderId) {
            $this->orderExpirationService->expireOrderIfOverdue((int) $overdueOrderId);
        }

        $perPage = max(1, min(100, (int) $request->query('per_page', 10)));
        $status = $request->query('status');
        $normalizedStatus = ! empty($status) ? strtoupper(trim((string) $status)) : null;

        $query = Order::query()
            ->where('buyer_id', $buyerId)
            ->with([
                'items.product.primaryImage',
                'items.product.images',
                'seller.profile',
                'seller.sellerProfile',
                'buyer.profile',
                'payments',
                'shipment',
                'escrowTransactions',
                'dispute.evidences',
                'review',
            ])
            ->latest('id');

        if ($normalizedStatus !== null) {
            if ($normalizedStatus === 'DISPUTED') {
                $query->where('dispute_status', '!=', DisputeStatus::NONE);
            } elseif (in_array($normalizedStatus, ['SHIPPING', 'SHIPPED'], true)) {
                $query->whereIn('order_status', [OrderStatus::SHIPPING->value, OrderStatus::SHIPPED->value]);
            } elseif ($normalizedStatus !== 'ALL') {
                $query->where('order_status', $normalizedStatus);
            }
        }

        // Deduplicate CANCELLED orders by product_id (keep only the newest by created_at / id per product).
        // Active statuses (PREPARING, SHIPPING, DELIVERED, COMPLETED, PENDING_PAYMENT, etc.) are never deduplicated.
        if (
            $normalizedStatus === null
            || in_array($normalizedStatus, ['ALL', OrderStatus::CANCELLED->value, 'DISPUTED'], true)
        ) {
            $duplicateCancelledOrderIds = $this->findDuplicateCancelledOrderIdsForBuyer((int) $buyerId);
            if (! empty($duplicateCancelledOrderIds)) {
                $query->whereNotIn('id', $duplicateCancelledOrderIds);
            }
        }

        $orders = $query->paginate($perPage);

        return ApiResponse::paginated(
            $orders,
            OrderResource::collection($orders->items()),
            'Lấy danh sách đơn mua thành công.'
        );
    }

    /**
     * Find older duplicate CANCELLED order IDs for a buyer that share the same product_id(s),
     * keeping only the latest CANCELLED order (ordered by created_at DESC, id DESC) per product.
     *
     * @return int[]
     */
    protected function findDuplicateCancelledOrderIdsForBuyer(int $buyerId): array
    {
        $rows = DB::table('orders')
            ->join('order_items', 'order_items.order_id', '=', 'orders.id')
            ->where('orders.buyer_id', $buyerId)
            ->where('orders.order_status', OrderStatus::CANCELLED->value)
            ->orderByDesc('orders.created_at')
            ->orderByDesc('orders.id')
            ->select(['orders.id as order_id', 'order_items.product_id'])
            ->get();

        if ($rows->isEmpty()) {
            return [];
        }

        $productsByOrderId = [];
        foreach ($rows as $row) {
            $orderId = (int) $row->order_id;
            $productId = (int) $row->product_id;
            if ($productId <= 0) {
                continue;
            }
            $productsByOrderId[$orderId][$productId] = $productId;
        }

        $seenProductIds = [];
        $duplicateOrderIds = [];

        foreach ($productsByOrderId as $orderId => $productIdMap) {
            $hasUnseenProduct = false;
            foreach ($productIdMap as $productId) {
                if (! isset($seenProductIds[$productId])) {
                    $hasUnseenProduct = true;
                    break;
                }
            }

            if (! $hasUnseenProduct) {
                $duplicateOrderIds[] = $orderId;
            } else {
                foreach ($productIdMap as $productId) {
                    $seenProductIds[$productId] = true;
                }
            }
        }

        return $duplicateOrderIds;
    }

    /**
     * Get detailed order information (M-OR-04).
     *
     * @throws RolePermissionDeniedException
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $rawOrder = Order::select(['id', 'buyer_id', 'seller_id', 'order_status', 'payment_status', 'payment_expires_at'])
            ->findOrFail($id);
        $user = $request->user();

        if ($user->id !== $rawOrder->buyer_id && $user->id !== $rawOrder->seller_id && ! $user->isInternalStaff()) {
            throw new RolePermissionDeniedException('Bạn không có quyền xem thông tin đơn hàng này.');
        }

        $rawOrderStatus = $rawOrder->order_status instanceof OrderStatus
            ? $rawOrder->order_status->value
            : (string) $rawOrder->order_status;
        $rawPaymentStatus = $rawOrder->payment_status instanceof PaymentStatus
            ? $rawOrder->payment_status->value
            : (string) $rawOrder->payment_status;

        if (
            $rawOrderStatus === 'PENDING_PAYMENT'
            && $rawPaymentStatus === 'UNPAID'
            && $rawOrder->payment_expires_at
            && now('Asia/Ho_Chi_Minh')->gte($rawOrder->payment_expires_at)
        ) {
            $this->orderExpirationService->expireOrderIfOverdue($rawOrder->id);
        }

        $order = Order::with([
            'items.product.primaryImage',
            'items.product.images',
            'seller.profile',
            'seller.sellerProfile',
            'buyer.profile',
            'payments',
            'shipment',
            'escrowTransactions',
            'dispute.evidences',
            'review',
        ])->findOrFail($id);

        return ApiResponse::success(
            new OrderResource($order),
            'Lấy thông tin chi tiết đơn hàng thành công.'
        );
    }

    /**
     * Cancel order or request cancellation (M-OR-04 / DEC-06).
     */
    public function cancel(CancelOrderRequest $request, int $id): JsonResponse
    {
        $order = Order::findOrFail($id);
        $cancelledOrder = $this->cancellationService->buyerCancelOrRequest(
            $request->user(),
            $order,
            $request->input('reason')
        );

        $refundInitiated = (bool) ($cancelledOrder->getAttribute('refund_initiated') ?? false);
        $refundMessage = $cancelledOrder->getAttribute('refund_message');
        $reopenedInCart = (bool) ($cancelledOrder->getAttribute('reopened_in_cart') ?? false);
        $originalDeadline = $cancelledOrder->getAttribute('original_payment_deadline');

        $cancelledOrder->loadMissing(['items.product.primaryImage', 'items.product.images']);
        $payload = (new OrderResource($cancelledOrder))->resolve($request);
        $payload['refund_initiated'] = $refundInitiated;
        $payload['refund_message'] = $refundMessage;

        if ($reopenedInCart) {
            $payload['reopened_in_cart'] = true;
            if ($originalDeadline !== null) {
                $payload['payment_deadline'] = $originalDeadline;
            }
        }

        if ($cancelledOrder->cancellation_requested) {
            $msg = 'Đã gửi yêu cầu hủy đơn hàng đến người bán.';
        } elseif ($refundInitiated && is_string($refundMessage)) {
            $msg = "Hủy đơn hàng thành công. {$refundMessage}";
        } elseif ($reopenedInCart) {
            $msg = 'Hủy đơn hàng thành công. Sản phẩm đấu giá đã được mở lại trong giỏ hàng với hạn thanh toán ban đầu.';
        } else {
            $msg = 'Hủy đơn hàng thành công.';
        }

        return ApiResponse::success($payload, $msg);
    }

    /**
     * Buyer withdraws pending cancellation request in PREPARING status (UX-CHECK-02).
     */
    public function withdrawCancelRequest(Request $request, int $id): JsonResponse
    {
        $order = Order::findOrFail($id);
        $updatedOrder = $this->cancellationService->buyerWithdrawCancelRequest(
            $request->user(),
            $order
        );

        $updatedOrder->loadMissing(['items.product.primaryImage', 'items.product.images']);

        return ApiResponse::success(
            new OrderResource($updatedOrder),
            'Đã rút lại yêu cầu hủy đơn hàng thành công.'
        );
    }

    /**
     * Seller responds to buyer cancellation request (M-SL-06 / DEC-06 / DEC-07).
     */
    public function sellerRespondCancel(RespondCancelOrderRequest $request, int $id): JsonResponse
    {
        $order = Order::findOrFail($id);
        $updatedOrder = $this->cancellationService->sellerRespondCancelRequest(
            $request->user(),
            $order,
            $request->input('decision'),
            $request->input('note')
        );

        $isApproved = strtoupper($request->input('decision')) === 'APPROVE';
        $msg = $isApproved
            ? 'Đã chấp thuận yêu cầu hủy đơn hàng. Tiền đã được hoàn lại 100% cho người mua.'
            : 'Đã từ chối yêu cầu hủy đơn hàng. Tiếp tục chuẩn bị đóng gói sản phẩm.';

        $updatedOrder->loadMissing(['items.product.primaryImage', 'items.product.images']);

        return ApiResponse::success(
            new OrderResource($updatedOrder),
            $msg
        );
    }

    /**
     * Buyer confirms receipt of a DELIVERED order (POST /api/v1/orders/{id}/confirm-received).
     * Releases Escrow funds (if paid online) and credits seller sales revenue (Escrow & COD).
     */
    public function confirmReceived(Request $request, int $id): JsonResponse
    {
        $order = Order::findOrFail($id);
        $completedOrder = $this->escrowReleaseService->confirmDeliveryByBuyer(
            $request->user(),
            $order
        );

        $isCod = strtoupper((string) ($completedOrder->payment_method ?? 'VIETQR')) === 'COD';
        $message = $isCod
            ? 'Xác nhận nhận hàng thành công. Đơn hàng COD đã hoàn tất và doanh số đã được ghi nhận cho người bán.'
            : 'Xác nhận nhận hàng thành công. Đơn hàng đã chuyển sang trạng thái Hoàn thành.';

        $completedOrder->loadMissing(['items.product.primaryImage', 'items.product.images', 'escrowTransactions', 'dispute']);

        return ApiResponse::success(
            new OrderResource($completedOrder),
            $message
        );
    }

    /**
     * Backward-compatible alias for POST /api/v1/orders/{id}/confirm-delivery.
     */
    public function confirmDelivery(Request $request, int $id): JsonResponse
    {
        return $this->confirmReceived($request, $id);
    }
}
