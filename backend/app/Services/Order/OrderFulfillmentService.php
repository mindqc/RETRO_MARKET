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
use Illuminate\Support\Str;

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
            ->with(['items.product.primaryImage', 'items.product.images', 'buyer.profile', 'shipment', 'escrowTransactions', 'dispute']);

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
                'body' => "Đơn hàng #{$lockedOrder->order_code} đang được shop đóng gói để bàn giao cho đơn vị vận chuyển.",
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
            $existingShipment = Shipment::where('order_id', $lockedOrder->id)->first();

            $rawCarrier = isset($shipmentData['carrier_name']) ? trim((string) $shipmentData['carrier_name']) : '';
            $existingCarrier = trim((string) ($existingShipment?->carrier_name ?? ''));
            $carrierName = $rawCarrier !== ''
                ? $rawCarrier
                : ($existingCarrier !== '' ? $existingCarrier : $this->resolveDefaultCarrierName($lockedOrder));

            $rawTracking = isset($shipmentData['tracking_code']) ? trim((string) $shipmentData['tracking_code']) : '';
            $existingTracking = trim((string) ($existingShipment?->tracking_code ?? ''));
            $trackingCode = $rawTracking !== ''
                ? $rawTracking
                : ($existingTracking !== '' ? $existingTracking : $this->generateTrackingCode($lockedOrder));

            $shippingNote = isset($shipmentData['shipping_note']) && trim((string) $shipmentData['shipping_note']) !== ''
                ? trim((string) $shipmentData['shipping_note'])
                : ($existingShipment?->shipping_note);

            $shippedAt = $existingShipment?->shipped_at ?? $lockedOrder->shipped_at ?? $now;
            $step1Event = $this->buildStepEvent(
                1,
                $carrierName,
                $lockedOrder,
                $now
            );

            Shipment::updateOrCreate(
                ['order_id' => $lockedOrder->id],
                [
                    'carrier_name' => $carrierName,
                    'tracking_code' => $trackingCode,
                    'shipping_note' => $shippingNote,
                    'status' => 'SHIPPED',
                    'shipped_at' => $shippedAt,
                    'updated_by' => $seller->id,
                ]
            );

            $lockedOrder->update([
                'order_status' => OrderStatus::SHIPPING,
                'tracking_step' => 1,
                'tracking_events' => [$step1Event],
                'preparing_at' => $lockedOrder->preparing_at ?? $now,
                'shipped_at' => $shippedAt,
            ]);

            Notification::create([
                'user_id' => $lockedOrder->buyer_id,
                'type' => 'ORDER_SHIPPING',
                'title' => 'Đơn hàng đang được giao',
                'body' => "Đơn hàng #{$lockedOrder->order_code} đã được bàn giao cho {$carrierName} (Mã vận đơn: {$trackingCode}).",
                'target_type' => 'orders',
                'target_id' => $lockedOrder->id,
                'deep_link_route' => "/buyer/orders/{$lockedOrder->id}",
                'is_read' => false,
            ]);

            return $lockedOrder->fresh([
                'items.product.primaryImage',
                'items.product.images',
                'seller.profile',
                'seller.sellerProfile',
                'buyer.profile',
                'shipment',
            ]);
        });
    }

    /**
     * Seller advances shipping tracking step by 1 for an order currently in SHIPPING.
     * Step 1 -> Step 2 (Kho phân loại Tân Bình)
     * Step 2 -> Step 3 (Bưu cục phát Linh Trung – TP. Thủ Đức)
     * Step 3 -> Step 4 (Đang giao hàng – Shipper + notify buyer)
     * Step 4 -> Step 5 (Auto-transition to DELIVERED + delivered_at + notify buyer)
     *
     * @throws RolePermissionDeniedException
     * @throws InvalidStateTransitionException
     */
    public function advanceTracking(User $seller, Order $order): Order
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
                throw new InvalidStateTransitionException('Chỉ có thể cập nhật tiến độ vận chuyển khi đơn hàng đang ở trạng thái Đang giao (SHIPPING).');
            }

            $currentStep = max(1, (int) ($lockedOrder->tracking_step ?? 0));
            if ($currentStep >= 5) {
                throw new InvalidStateTransitionException('Đơn hàng đã hoàn tất tất cả các chặng vận chuyển.');
            }

            $nextStep = $currentStep + 1;
            $now = now('Asia/Ho_Chi_Minh');

            $shipment = Shipment::where('order_id', $lockedOrder->id)->first();
            $existingCarrier = trim((string) ($shipment?->carrier_name ?? ''));
            $existingTracking = trim((string) ($shipment?->tracking_code ?? ''));
            $carrierName = $existingCarrier !== '' ? $existingCarrier : $this->resolveDefaultCarrierName($lockedOrder);
            $trackingCode = $existingTracking !== '' ? $existingTracking : $this->generateTrackingCode($lockedOrder);

            $events = is_array($lockedOrder->tracking_events) ? array_values($lockedOrder->tracking_events) : [];

            // Ensure Step 1 exists for legacy SHIPPING orders before appending subsequent steps
            if (empty($events)) {
                $step1Time = $lockedOrder->shipped_at
                    ? $lockedOrder->shipped_at->copy()->setTimezone('Asia/Ho_Chi_Minh')
                    : $now->copy();
                $events[] = $this->buildStepEvent(1, $carrierName, $lockedOrder, $step1Time);
            }

            // Mark all previous recorded steps as completed before appending the next milestone
            $events = array_map(static function ($ev) {
                if (is_array($ev)) {
                    $ev['is_completed'] = true;
                }

                return $ev;
            }, $events);

            $events[] = $this->buildStepEvent($nextStep, $carrierName, $lockedOrder, $now);

            if ($nextStep === 4) {
                $lockedOrder->update([
                    'tracking_step' => 4,
                    'tracking_events' => $events,
                ]);

                Notification::create([
                    'user_id' => $lockedOrder->buyer_id,
                    'type' => 'ORDER_OUT_FOR_DELIVERY',
                    'title' => 'Đơn hàng đang được giao đến bạn',
                    'body' => "Đơn hàng #{$lockedOrder->order_code} đang được Shipper Nguyễn Văn Hùng – 0908.xxx.412 giao đến địa chỉ của bạn.",
                    'target_type' => 'orders',
                    'target_id' => $lockedOrder->id,
                    'deep_link_route' => "/buyer/orders/{$lockedOrder->id}",
                    'is_read' => false,
                ]);
            } elseif ($nextStep >= 5) {
                if ($shipment) {
                    $shipment->update([
                        'carrier_name' => $carrierName,
                        'tracking_code' => $trackingCode,
                        'status' => 'DELIVERED',
                        'shipped_at' => $shipment->shipped_at ?? $lockedOrder->shipped_at ?? $now,
                        'delivered_at' => $now,
                        'updated_by' => $seller->id,
                    ]);
                } else {
                    Shipment::create([
                        'order_id' => $lockedOrder->id,
                        'carrier_name' => $carrierName,
                        'tracking_code' => $trackingCode,
                        'status' => 'DELIVERED',
                        'shipped_at' => $lockedOrder->shipped_at ?? $now,
                        'delivered_at' => $now,
                        'updated_by' => $seller->id,
                    ]);
                }

                $lockedOrder->update([
                    'order_status' => OrderStatus::DELIVERED,
                    'tracking_step' => 5,
                    'tracking_events' => $events,
                    'delivered_at' => $now,
                    'auto_complete_at' => $now->copy()->addDays(3),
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
            } else {
                $lockedOrder->update([
                    'tracking_step' => $nextStep,
                    'tracking_events' => $events,
                ]);
            }

            return $lockedOrder->fresh([
                'items.product.primaryImage',
                'items.product.images',
                'seller.profile',
                'seller.sellerProfile',
                'buyer.profile',
                'shipment',
            ]);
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
            $existingCarrier = trim((string) ($shipment?->carrier_name ?? ''));
            $existingTracking = trim((string) ($shipment?->tracking_code ?? ''));
            $carrierName = $existingCarrier !== '' ? $existingCarrier : $this->resolveDefaultCarrierName($lockedOrder);
            $trackingCode = $existingTracking !== '' ? $existingTracking : $this->generateTrackingCode($lockedOrder);

            if ($shipment) {
                $shipment->update([
                    'carrier_name' => $carrierName,
                    'tracking_code' => $trackingCode,
                    'status' => 'DELIVERED',
                    'shipped_at' => $shipment->shipped_at ?? $lockedOrder->shipped_at ?? $now,
                    'delivered_at' => $now,
                    'updated_by' => $seller->id,
                ]);
            } else {
                Shipment::create([
                    'order_id' => $lockedOrder->id,
                    'carrier_name' => $carrierName,
                    'tracking_code' => $trackingCode,
                    'status' => 'DELIVERED',
                    'shipped_at' => $lockedOrder->shipped_at ?? $now,
                    'delivered_at' => $now,
                    'updated_by' => $seller->id,
                ]);
            }

            $events = is_array($lockedOrder->tracking_events) ? array_values($lockedOrder->tracking_events) : [];
            if (empty($events)) {
                $step1Time = $lockedOrder->shipped_at
                    ? $lockedOrder->shipped_at->copy()->setTimezone('Asia/Ho_Chi_Minh')
                    : $now->copy();
                $events[] = $this->buildStepEvent(1, $carrierName, $lockedOrder, $step1Time);
            }

            $hasStep5 = false;
            $events = array_map(static function ($ev) use (&$hasStep5) {
                if (is_array($ev)) {
                    $ev['is_completed'] = true;
                    if ((int) ($ev['step'] ?? 0) === 5) {
                        $hasStep5 = true;
                    }
                }

                return $ev;
            }, $events);

            if (! $hasStep5) {
                $events[] = $this->buildStepEvent(5, $carrierName, $lockedOrder, $now);
            }

            $autoCompleteAt = $now->copy()->addDays(3);

            $lockedOrder->update([
                'order_status' => OrderStatus::DELIVERED,
                'tracking_step' => 5,
                'tracking_events' => $events,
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

            return $lockedOrder->fresh([
                'items.product.primaryImage',
                'items.product.images',
                'seller.profile',
                'seller.sellerProfile',
                'buyer.profile',
                'shipment',
            ]);
        });
    }

    /**
     * Build a single shipping milestone payload recorded in Asia/Ho_Chi_Minh timezone.
     *
     * @return array{step: int, title: string, description: string, location: string, time: string, timestamp: string, is_completed: bool}
     */
    protected function buildStepEvent(int $step, string $carrierName, Order $order, \Carbon\CarbonInterface $at): array
    {
        $localized = $at->copy()->setTimezone('Asia/Ho_Chi_Minh');

        [$title, $description, $location, $isCompleted] = match ($step) {
            1 => [
                'Đơn vị vận chuyển đã lấy hàng thành công',
                "{$carrierName} đã lấy hàng thành công.",
                'Bưu cục lấy hàng – TP.HCM',
                true,
            ],
            2 => [
                'Đơn hàng đã đến kho phân loại',
                'Kiện hàng đã nhập kho phân loại trung tâm và đang xử lý điều phối.',
                'Kho trung chuyển Tân Bình, TP.HCM',
                true,
            ],
            3 => [
                'Đơn hàng đã đến bưu cục phát',
                'Kiện hàng đã đến bưu cục phát khu vực và chuẩn bị giao đến người nhận.',
                'Bưu cục Linh Trung – TP. Thủ Đức',
                true,
            ],
            4 => [
                'Đang giao hàng',
                'Shipper Nguyễn Văn Hùng – 0908.xxx.412 đang giao hàng đến bạn.',
                'Bưu cục Linh Trung – TP. Thủ Đức',
                false,
            ],
            default => [
                'Giao hàng thành công',
                'Đã giao đến địa chỉ người nhận.',
                $this->resolveRecipientLocation($order),
                true,
            ],
        };

        return [
            'step' => $step,
            'title' => $title,
            'description' => $description,
            'location' => $location,
            'time' => $localized->format('d/m/Y H:i'),
            'timestamp' => $localized->toIso8601String(),
            'is_completed' => $isCompleted,
        ];
    }

    /**
     * Format destination district/province from order shipping_address_snapshot.
     */
    protected function resolveRecipientLocation(Order $order): string
    {
        $snapshot = is_array($order->shipping_address_snapshot) ? $order->shipping_address_snapshot : [];
        $parts = array_values(array_filter([
            trim((string) ($snapshot['district_ward'] ?? '')),
            trim((string) ($snapshot['province_city'] ?? '')),
        ], static fn (string $v): bool => $v !== ''));

        if (! empty($parts)) {
            return implode(', ', $parts);
        }

        return 'Địa chỉ người nhận';
    }

    /**
     * Resolve default carrier name based on order shipping_method (FAST -> GHN, EXPRESS -> Ahamove).
     */
    protected function resolveDefaultCarrierName(Order $order): string
    {
        $shippingMethod = strtoupper(trim((string) ($order->shipping_method ?? 'FAST')));

        return $shippingMethod === 'EXPRESS'
            ? 'Ahamove Hỏa Tốc'
            : 'Giao Hàng Nhanh (GHN)';
    }

    /**
     * Generate random tracking code (GHN-2026-XXXXXX for FAST, AHA-2026-XXXXXX for EXPRESS).
     */
    protected function generateTrackingCode(Order $order): string
    {
        $shippingMethod = strtoupper(trim((string) ($order->shipping_method ?? 'FAST')));
        $prefix = $shippingMethod === 'EXPRESS' ? 'AHA' : 'GHN';

        return sprintf('%s-2026-%s', $prefix, strtoupper(Str::random(6)));
    }
}
