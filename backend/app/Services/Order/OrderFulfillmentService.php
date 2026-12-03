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
            ->with(['items.product.primaryImage', 'buyer.profile', 'shipment', 'dispute']);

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
                    $mapped = match ($token) {
                        'PENDING', 'PENDING_PROCESSING', 'CONFIRMED' => OrderStatus::PAID->value,
                        'SHIPPING' => OrderStatus::SHIPPED->value,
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
     * Seller marks order as preparing (PAID -> PREPARING).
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

            $paymentStatus = $lockedOrder->payment_status instanceof PaymentStatus
                ? $lockedOrder->payment_status->value
                : (string) $lockedOrder->payment_status;

            if ($orderStatus !== 'PAID' || $paymentStatus !== 'PAID') {
                throw new InvalidStateTransitionException('Chỉ có thể chuẩn bị hàng cho đơn đã thanh toán (PAID).');
            }

            $lockedOrder->update([
                'order_status' => OrderStatus::PREPARING,
                'preparing_at' => now(),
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
     * Seller ships order and provides optional shipment tracking info (PAID / PREPARING -> SHIPPED).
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

            if (! in_array($orderStatus, ['PAID', 'PREPARING'], true) || $paymentStatus !== 'PAID') {
                throw new InvalidStateTransitionException('Chỉ có thể giao hàng cho đơn đã thanh toán (PAID) hoặc đang chuẩn bị hàng (PREPARING).');
            }

            if ($lockedOrder->cancellation_requested) {
                throw new InvalidStateTransitionException('Đơn hàng đang có yêu cầu hủy từ người mua. Vui lòng phản hồi yêu cầu hủy trước khi giao vận.');
            }

            $now = now();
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
                'order_status' => OrderStatus::SHIPPED,
                'preparing_at' => $lockedOrder->preparing_at ?? $now,
                'shipped_at' => $now,
            ]);

            $notificationBody = $trackingCode !== ''
                ? "Đơn hàng #{$lockedOrder->order_code} đã được gửi qua {$carrierName} (Mã vận đơn: {$trackingCode})."
                : "Đơn hàng #{$lockedOrder->order_code} đã được bàn giao cho đơn vị vận chuyển {$carrierName}.";

            Notification::create([
                'user_id' => $lockedOrder->buyer_id,
                'type' => 'ORDER_SHIPPED',
                'title' => 'Đơn hàng đã được giao cho đơn vị vận chuyển',
                'body' => $notificationBody,
                'target_type' => 'orders',
                'target_id' => $lockedOrder->id,
                'deep_link_route' => "/buyer/orders/{$lockedOrder->id}",
                'is_read' => false,
            ]);

            return $lockedOrder->fresh(['items', 'buyer.profile', 'shipment']);
        });
    }

    /**
     * Seller marks order as delivered and freezes auto_complete_at timestamp (BR-OR-05 / ADR-05).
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

            if ($orderStatus !== 'SHIPPED') {
                throw new InvalidStateTransitionException('Chỉ có thể đánh dấu đã giao cho đơn hàng đang ở trạng thái SHIPPED.');
            }

            $shipment = Shipment::where('order_id', $lockedOrder->id)->first();
            if ($shipment) {
                $shipment->update([
                    'status' => 'DELIVERED',
                    'delivered_at' => now(),
                    'updated_by' => $seller->id,
                ]);
            } else {
                Shipment::create([
                    'order_id' => $lockedOrder->id,
                    'carrier_name' => 'Giao hàng trực tiếp',
                    'tracking_code' => 'LOCAL-DIRECT',
                    'status' => 'DELIVERED',
                    'delivered_at' => now(),
                    'updated_by' => $seller->id,
                ]);
            }

            $durationSeconds = $this->platformConfigService->orderAutoCompleteDurationSeconds();
            $autoCompleteAt = now()->addSeconds($durationSeconds);

            $lockedOrder->update([
                'order_status' => OrderStatus::DELIVERED,
                'delivered_at' => now(),
                'auto_complete_at' => $autoCompleteAt,
            ]);

            Notification::create([
                'user_id' => $lockedOrder->buyer_id,
                'type' => 'ORDER_DELIVERED',
                'title' => 'Đơn hàng đã giao thành công',
                'body' => "Đơn hàng {$lockedOrder->order_code} đã giao thành công! Hãy đánh giá shop để nhận điểm uy tín nhé.",
                'target_type' => 'order',
                'target_id' => $lockedOrder->id,
                'deep_link_route' => "/buyer/orders/{$lockedOrder->id}",
                'is_read' => false,
            ]);

            return $lockedOrder->fresh(['items', 'buyer.profile', 'shipment']);
        });
    }
}
