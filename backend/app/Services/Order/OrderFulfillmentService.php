<?php

namespace App\Services\Order;

use App\Enums\DisputeStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\InvalidStateTransitionException;
use App\Exceptions\RolePermissionDeniedException;
use App\Models\Notification;
use App\Models\Order;
use App\Models\Shipment;
use App\Models\User;
use App\Services\Governance\PlatformConfigService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class OrderFulfillmentService
{
    public function __construct(
        protected PlatformConfigService $platformConfigService
    ) {}

    /**
     * List orders where user is the seller with optional status filter.
     */
    public function listSellerOrders(User $seller, array $filters = [], int $perPage = 12): LengthAwarePaginator
    {
        $query = Order::where('seller_id', $seller->id)
            ->with(['items.product.primaryImage', 'items.product.images', 'buyer.profile', 'shipment', 'dispute']);

        if (! empty($filters['status']) && is_string($filters['status'])) {
            $rawStatus = strtoupper(trim($filters['status']));
            if ($rawStatus === 'ALL') {
                // No status filter
            } elseif ($rawStatus === 'DISPUTED') {
                $query->where('dispute_status', '!=', DisputeStatus::NONE);
            } elseif (in_array($rawStatus, ['COMPLETED_OR_CANCELLED', 'HISTORY', 'DONE'], true)) {
                $query->whereIn('order_status', [
                    OrderStatus::COMPLETED->value,
                    OrderStatus::CANCELLED->value,
                    OrderStatus::REFUNDED->value,
                ]);
            } else {
                $allowedStatuses = array_map(
                    static fn (OrderStatus $case): string => $case->value,
                    OrderStatus::cases()
                );

                $tokens = array_filter(array_map(
                    static fn (string $part): string => strtoupper(trim($part)),
                    explode(',', $rawStatus)
                ));

                $resolvedStatuses = [];
                foreach ($tokens as $token) {
                    if (in_array($token, ['SHIPPING', 'SHIPPED'], true)) {
                        $resolvedStatuses[] = OrderStatus::SHIPPING->value;
                        $resolvedStatuses[] = OrderStatus::SHIPPED->value;
                        continue;
                    }

                    if (in_array($token, ['PENDING', 'PENDING_PROCESSING', 'CONFIRMED'], true)) {
                        $resolvedStatuses[] = OrderStatus::PREPARING->value;
                        $resolvedStatuses[] = OrderStatus::PAID->value;
                        $resolvedStatuses[] = OrderStatus::CONFIRMED->value;
                        continue;
                    }

                    $mapped = match ($token) {
                        'CANCELED' => OrderStatus::CANCELLED->value,
                        default => $token,
                    };

                    if (in_array($mapped, $allowedStatuses, true)) {
                        $resolvedStatuses[] = $mapped;
                    }
                }

                $resolvedStatuses = array_values(array_unique($resolvedStatuses));

                if (! empty($resolvedStatuses)) {
                    $query->whereIn('order_status', $resolvedStatuses);
                } else {
                    $query->whereRaw('1 = 0');
                }
            }
        }

        if (! empty($filters['q']) && is_string($filters['q'])) {
            $q = trim($filters['q']);
            if ($q !== '') {
                $query->where(function ($sub) use ($q) {
                    $sub->where('order_code', 'ilike', "%{$q}%")
                        ->orWhereHas('items', function ($itemSub) use ($q) {
                            $itemSub->where('product_title_snapshot', 'ilike', "%{$q}%");
                        });
                });
            }
        }

        return $query->orderByDesc('created_at')->paginate($perPage);
    }

    /**
     * Seller marks order as preparing (PAID / CONFIRMED -> PREPARING).
     *
     * @throws RolePermissionDeniedException
     * @throws InvalidStateTransitionException
     */
    public function markPreparing(User $seller, Order $order): Order
    {
        return DB::transaction(function () use ($seller, $order) {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::where('id', $order->id)->lockForUpdate()->firstOrFail();

            if ($lockedOrder->seller_id !== $seller->id) {
                throw new RolePermissionDeniedException('Bạn không có quyền xử lý đơn hàng này.');
            }

            $orderStatus = $lockedOrder->order_status instanceof OrderStatus
                ? $lockedOrder->order_status->value
                : (string) $lockedOrder->order_status;

            if ($orderStatus === OrderStatus::PREPARING->value) {
                return $lockedOrder->fresh(['items', 'buyer.profile', 'shipment']);
            }

            $paymentStatus = $lockedOrder->payment_status instanceof PaymentStatus
                ? $lockedOrder->payment_status->value
                : (string) $lockedOrder->payment_status;
            $isCod = strtoupper((string) ($lockedOrder->payment_method ?? 'VIETQR')) === 'COD';

            if (! in_array($orderStatus, ['PAID', 'CONFIRMED'], true) || (! $isCod && $paymentStatus !== 'PAID')) {
                throw new InvalidStateTransitionException('Chỉ có thể chuyển sang chuẩn bị hàng cho đơn đã thanh toán hoặc đơn COD đã xác nhận.');
            }

            $now = now('Asia/Ho_Chi_Minh');

            $lockedOrder->update([
                'order_status' => OrderStatus::PREPARING,
                'preparing_at' => $now,
            ]);

            Notification::create([
                'user_id' => $lockedOrder->buyer_id,
                'type' => 'ORDER_PREPARING',
                'title' => 'Người bán đang chuẩn bị đơn hàng',
                'body' => "Đơn hàng #{$lockedOrder->order_code} đang được người bán đóng gói cẩn thận.",
                'target_type' => 'orders',
                'target_id' => $lockedOrder->id,
                'deep_link_route' => "/buyer/orders/{$lockedOrder->id}",
                'is_read' => false,
            ]);

            return $lockedOrder->fresh(['items', 'buyer.profile', 'shipment']);
        });
    }

    /**
     * Seller ships order and transitions PREPARING (or legacy PAID/CONFIRMED) -> SHIPPING.
     * Supports both online-paid and COD orders, for both fixed-price and auction orders.
     *
     * @throws RolePermissionDeniedException
     * @throws InvalidStateTransitionException
     */
    public function shipOrder(User $seller, Order $order, array $shipmentData): Order
    {
        return DB::transaction(function () use ($seller, $order, $shipmentData) {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::where('id', $order->id)->lockForUpdate()->firstOrFail();

            if ($lockedOrder->seller_id !== $seller->id) {
                throw new RolePermissionDeniedException('Bạn không có quyền xử lý đơn hàng này.');
            }

            $orderStatus = $lockedOrder->order_status instanceof OrderStatus
                ? $lockedOrder->order_status->value
                : (string) $lockedOrder->order_status;

            $paymentStatus = $lockedOrder->payment_status instanceof PaymentStatus
                ? $lockedOrder->payment_status->value
                : (string) $lockedOrder->payment_status;
            $isCod = strtoupper((string) ($lockedOrder->payment_method ?? 'VIETQR')) === 'COD';

            if (! in_array($orderStatus, ['PREPARING', 'PAID', 'CONFIRMED'], true) || (! $isCod && $paymentStatus !== 'PAID')) {
                throw new InvalidStateTransitionException('Chỉ có thể chuyển sang đang giao hàng khi đơn đang chuẩn bị hàng (PREPARING).');
            }

            if ($lockedOrder->cancellation_requested) {
                throw new InvalidStateTransitionException('Đơn hàng đang có yêu cầu hủy từ người mua. Vui lòng phản hồi yêu cầu hủy trước khi giao vận.');
            }

            $now = now('Asia/Ho_Chi_Minh');
            $rawCarrier = isset($shipmentData['carrier_name']) ? trim((string) $shipmentData['carrier_name']) : '';
            $rawTracking = isset($shipmentData['tracking_code']) ? trim((string) $shipmentData['tracking_code']) : '';
            $carrierName = $rawCarrier !== '' ? $rawCarrier : 'Giao Hàng Nhanh';
            $trackingCode = $rawTracking !== '' ? $rawTracking : '';
            $shippingNote = isset($shipmentData['shipping_note']) && trim((string) $shipmentData['shipping_note']) !== ''
                ? trim((string) $shipmentData['shipping_note'])
                : null;

            Shipment::updateOrCreate(
                ['order_id' => $lockedOrder->id],
                [
                    'carrier_name' => $carrierName,
                    'tracking_code' => $trackingCode,
                    'shipping_note' => $shippingNote,
                    'status' => 'SHIPPED',
                    'shipped_at' => $now,
                    'updated_by' => $seller->id,
                ]
            );

            $lockedOrder->update([
                'order_status' => OrderStatus::SHIPPING,
                'preparing_at' => $lockedOrder->preparing_at ?? $now,
                'shipped_at' => $now,
            ]);

            Notification::create([
                'user_id' => $lockedOrder->buyer_id,
                'type' => 'ORDER_SHIPPING',
                'title' => 'Đơn hàng đang được giao',
                'body' => 'Đơn hàng của bạn đang được giao cho đơn vị vận chuyển.',
                'target_type' => 'orders',
                'target_id' => $lockedOrder->id,
                'deep_link_route' => "/buyer/orders/{$lockedOrder->id}",
                'is_read' => false,
            ]);

            return $lockedOrder->fresh(['items', 'buyer.profile', 'shipment']);
        });
    }

    /**
     * Seller marks order as delivered (SHIPPING / SHIPPED -> DELIVERED), records delivered_at
     * in Asia/Ho_Chi_Minh, sets auto_complete_at = delivered_at + 3 days, and notifies buyer.
     *
     * @throws RolePermissionDeniedException
     * @throws InvalidStateTransitionException
     */
    public function markDelivered(User $seller, Order $order): Order
    {
        return DB::transaction(function () use ($seller, $order) {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::where('id', $order->id)->lockForUpdate()->firstOrFail();

            if ($lockedOrder->seller_id !== $seller->id) {
                throw new RolePermissionDeniedException('Bạn không có quyền xử lý đơn hàng này.');
            }

            $orderStatus = $lockedOrder->order_status instanceof OrderStatus
                ? $lockedOrder->order_status->value
                : (string) $lockedOrder->order_status;

            if (! in_array($orderStatus, ['SHIPPING', 'SHIPPED'], true)) {
                throw new InvalidStateTransitionException('Chỉ có thể đánh dấu đã giao cho đơn hàng đang ở trạng thái Đang giao (SHIPPING).');
            }

            $now = now('Asia/Ho_Chi_Minh');

            $shipment = Shipment::where('order_id', $lockedOrder->id)->first();
            if ($shipment) {
                $shipment->update([
                    'status' => 'DELIVERED',
                    'delivered_at' => $now,
                    'updated_by' => $seller->id,
                ]);
            } else {
                Shipment::create([
                    'order_id' => $lockedOrder->id,
                    'carrier_name' => 'Giao hàng trực tiếp',
                    'tracking_code' => 'LOCAL-DIRECT',
                    'status' => 'DELIVERED',
                    'delivered_at' => $now,
                    'updated_by' => $seller->id,
                ]);
            }

            $autoCompleteAt = $now->copy()->addDays(3);

            $lockedOrder->update([
                'order_status' => OrderStatus::DELIVERED,
                'delivered_at' => $now,
                'auto_complete_at' => $autoCompleteAt,
            ]);

            Notification::create([
                'user_id' => $lockedOrder->buyer_id,
                'type' => 'ORDER_DELIVERED',
                'title' => 'Đơn hàng đã giao thành công',
                'body' => "Đơn hàng #{$lockedOrder->order_code} đã được giao thành công. Vui lòng kiểm tra sản phẩm và xác nhận đã nhận hàng trong vòng 3 ngày.",
                'target_type' => 'orders',
                'target_id' => $lockedOrder->id,
                'deep_link_route' => "/buyer/orders/{$lockedOrder->id}",
                'is_read' => false,
            ]);

            return $lockedOrder->fresh(['items', 'buyer.profile', 'shipment']);
        });
    }
}
