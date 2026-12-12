<?php

namespace App\Http\Resources\Api\V1;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    private const TRACKING_TIMEZONE = 'Asia/Ho_Chi_Minh';

    public function toArray(Request $request): array
    {
        $appTz = self::TRACKING_TIMEZONE;
        $now = now($appTz);
        $orderStatus = $this->order_status?->value ?? (string) $this->order_status;
        $paymentStatus = $this->payment_status?->value ?? (string) $this->payment_status;
        $escrowStatus = $this->escrow_status?->value ?? (string) $this->escrow_status;
        $isEscrowReleased = $this->resolveIsEscrowReleased($escrowStatus);
        $paymentDeadline = $this->payment_expires_at?->copy()->setTimezone($appTz)->toIso8601String();
        $remainingPaymentSeconds = ($orderStatus === 'PENDING_PAYMENT' && $this->payment_expires_at !== null)
            ? max(0, $this->payment_expires_at->getTimestamp() - $now->getTimestamp())
            : 0;
        $isAuctionOrder = $this->order_source === 'AUCTION';

        $resolvedCarrierName = $this->resolveCarrierName();
        $resolvedTrackingCode = $this->resolveTrackingCode();
        $effectiveTrackingStep = $this->resolveEffectiveTrackingStep($orderStatus);
        $nextTrackingLabel = $this->resolveNextTrackingLabel($orderStatus, $effectiveTrackingStep);
        $trackingEvents = $this->buildTrackingEvents(
            $orderStatus,
            $paymentStatus,
            $resolvedCarrierName,
            $effectiveTrackingStep,
            $isEscrowReleased,
            $now
        );

        return [
            'id' => $this->id,
            'order_code' => $this->order_code,
            'buyer_id' => $this->buyer_id,
            'seller_id' => $this->seller_id,
            'order_source' => $this->order_source,
            'payment_method' => $this->payment_method ?? 'VIETQR',
            'shipping_method' => $this->shipping_method ?? 'FAST',
            'auction_id' => $this->auction_id,
            'winner_order_id' => $isAuctionOrder ? $this->id : null,
            'winner_order_status' => $isAuctionOrder ? $orderStatus : null,
            'subtotal' => (float) $this->item_subtotal,
            'item_subtotal' => (float) $this->item_subtotal,
            'shipping_fee' => (float) $this->shipping_fee,
            'voucher_code' => $this->voucher_code,
            'discount_amount' => (float) ($this->discount_amount ?? 0.0),
            'protection_fee_rate_applied' => (float) $this->protection_fee_rate_applied,
            'protection_fixed_fee_applied' => (float) $this->protection_fixed_fee_applied,
            'buyer_protection_fee' => (float) $this->buyer_protection_fee,
            'total_amount' => (float) $this->total_amount,
            'seller_net_amount' => (float) $this->seller_net_amount,
            'shipping_address_snapshot' => $this->shipping_address_snapshot,
            'note' => $this->note,
            'order_status' => $orderStatus,
            'tracking_step' => $effectiveTrackingStep,
            'next_tracking_label' => $nextTrackingLabel,
            'payment_status' => $paymentStatus,
            'escrow_status' => $escrowStatus,
            'is_escrow_released' => $isEscrowReleased,
            'dispute_status' => $this->dispute_status?->value ?? (string) $this->dispute_status,
            'dispute_status_label' => \App\Enums\DisputeStatus::labelFor($this->dispute_status?->value ?? (string) $this->dispute_status),
            'cancellation_requested' => (bool) $this->cancellation_requested,
            'cancellation_request_reason' => $this->cancellation_request_reason,
            'cancelled_by_role' => $this->cancelled_by_role,
            'cancel_reason' => $this->cancel_reason,
            'payment_expires_at' => $paymentDeadline,
            'payment_deadline' => $paymentDeadline,
            'remaining_payment_seconds' => $remainingPaymentSeconds,
            'paid_at' => $this->paid_at?->copy()->setTimezone($appTz)->toIso8601String(),
            'preparing_at' => $this->preparing_at?->copy()->setTimezone($appTz)->toIso8601String(),
            'shipped_at' => $this->shipped_at?->copy()->setTimezone($appTz)->toIso8601String(),
            'delivered_at' => $this->delivered_at?->copy()->setTimezone($appTz)->toIso8601String(),
            'auto_complete_at' => $this->auto_complete_at?->copy()->setTimezone($appTz)->toIso8601String(),
            'completed_at' => $this->completed_at?->copy()->setTimezone($appTz)->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->copy()->setTimezone($appTz)->toIso8601String(),
            'created_at' => $this->created_at?->copy()->setTimezone($appTz)->toIso8601String(),
            'dispute_deadline_at' => $this->created_at?->copy()->setTimezone($appTz)->addDays(15)->toIso8601String(),
            'can_dispute' => $this->resource instanceof \App\Models\Order
                ? $this->resource->canOpenDispute()
                : false,
            'items' => OrderItemResource::collection($this->whenLoaded('items')),
            'seller' => $this->whenLoaded('seller', function () {
                return [
                    'id' => $this->seller->id,
                    'display_name' => $this->seller->display_name,
                    'avatar_url' => $this->seller->profile?->avatar_url,
                    'shop_slug' => $this->seller->sellerProfile?->shop_slug,
                    'trust_score' => (float) ($this->seller->sellerProfile?->trust_score ?? 100.0),
                ];
            }),
            'buyer' => $this->whenLoaded('buyer', function () {
                return [
                    'id' => $this->buyer->id,
                    'display_name' => $this->buyer->display_name,
                    'avatar_url' => $this->buyer->profile?->avatar_url,
                ];
            }),
            'latest_payment' => $this->whenLoaded('payments', function () {
                $p = $this->payments->sortBy('id')->last();

                return $p ? new PaymentResource($p) : null;
            }),
            'shipment' => $this->whenLoaded('shipment', function () use ($appTz, $resolvedCarrierName, $resolvedTrackingCode, $effectiveTrackingStep, $nextTrackingLabel, $trackingEvents) {
                if (! $this->shipment) {
                    return null;
                }

                return [
                    'id' => $this->shipment->id,
                    'order_id' => $this->shipment->order_id,
                    'carrier_name' => $resolvedCarrierName,
                    'tracking_code' => $resolvedTrackingCode,
                    'shipping_note' => $this->shipment->shipping_note,
                    'status' => $this->shipment->status,
                    'tracking_step' => $effectiveTrackingStep,
                    'next_tracking_label' => $nextTrackingLabel,
                    'shipped_at' => $this->shipment->shipped_at?->copy()->setTimezone($appTz)->toIso8601String(),
                    'delivered_at' => $this->shipment->delivered_at?->copy()->setTimezone($appTz)->toIso8601String(),
                    'tracking_events' => $trackingEvents,
                ];
            }),
            'tracking_events' => $trackingEvents,
            'active_dispute_id' => $this->whenLoaded('dispute', function () {
                return $this->dispute?->id;
            }),
            'dispute' => $this->whenLoaded('dispute', function () use ($appTz, $request) {
                if (! $this->dispute) {
                    return null;
                }

                $d = $this->dispute;
                $videoUrl = trim((string) ($d->video_url ?? ''));
                if ($videoUrl === '' && $d->relationLoaded('evidences')) {
                    foreach ($d->evidences as $ev) {
                        $u = trim((string) ($ev->file_url ?? ''));
                        if ($u !== '' && preg_match('/\.(mp4|mov|webm|m4v)(\?|$)/i', $u)) {
                            $videoUrl = $u;
                            break;
                        }
                    }
                }
                $normalizedVideoUrl = DisputeEvidenceResource::normalizeMediaUrl($videoUrl, $request);
                $normalizedCounterVideoUrl = DisputeEvidenceResource::normalizeMediaUrl($d->seller_counter_video_url, $request);

                $disputeStatusValue = $d->status instanceof \App\Enums\DisputeStatus
                    ? $d->status->value
                    : strtoupper((string) $d->status);

                return [
                    'id' => $d->id,
                    'dispute_code' => $d->dispute_code,
                    'order_id' => $d->order_id,
                    'buyer_id' => $d->buyer_id,
                    'seller_id' => $d->seller_id,
                    'status' => $disputeStatusValue,
                    'status_label' => \App\Enums\DisputeStatus::labelFor($disputeStatusValue),
                    'reason' => $d->reason_category,
                    'reason_category' => $d->reason_category,
                    'description' => $d->buyer_description,
                    'buyer_description' => $d->buyer_description,
                    'video_url' => $normalizedVideoUrl,
                    'evidence_video_url' => $normalizedVideoUrl,
                    'evidence_requested_from' => $d->evidence_requested_from,
                    'evidence_request_note' => $d->evidence_request_note,
                    'seller_offer_amount' => $d->seller_offer_amount !== null ? (float) $d->seller_offer_amount : null,
                    'seller_offer_note' => $d->seller_offer_note,
                    'return_tracking_code' => $d->return_tracking_code,
                    'return_shipped_at' => $d->return_shipped_at?->copy()->setTimezone($appTz)->toIso8601String(),
                    'return_deadline_at' => $d->return_deadline_at?->copy()->setTimezone($appTz)->toIso8601String(),
                    'return_delivered_at' => $d->return_delivered_at?->copy()->setTimezone($appTz)->toIso8601String(),
                    'seller_dispute_deadline_at' => $d->seller_dispute_deadline_at?->copy()->setTimezone($appTz)->toIso8601String(),
                    'seller_counter_reason' => $d->seller_counter_reason,
                    'seller_counter_video_url' => $normalizedCounterVideoUrl,
                    'partial_refund_to_buyer' => $d->partial_refund_to_buyer !== null ? (float) $d->partial_refund_to_buyer : null,
                    'admin_verdict' => $d->admin_verdict,
                    'admin_note' => $d->resolution_note,
                    'resolution_note' => $d->resolution_note,
                    'created_at' => $d->created_at?->copy()->setTimezone($appTz)->toIso8601String(),
                    'resolved_at' => $d->resolved_at?->copy()->setTimezone($appTz)->toIso8601String(),
                    'evidences' => $d->relationLoaded('evidences')
                        ? DisputeEvidenceResource::collection($d->evidences)
                        : [],
                ];
            }),
            'has_review' => $this->whenLoaded('review', function () {
                return $this->review !== null;
            }),
            'review' => $this->whenLoaded('review', function () {
                return $this->review ? new ReviewResource($this->review) : null;
            }),
        ];
    }

    /**
     * Resolve effective tracking_step (0 before shipping, 1..4 during SHIPPING, 5 when DELIVERED/COMPLETED).
     */
    protected function resolveEffectiveTrackingStep(string $orderStatus): int
    {
        if (in_array($orderStatus, ['DELIVERED', 'COMPLETED'], true)) {
            return 5;
        }

        if (in_array($orderStatus, ['SHIPPING', 'SHIPPED'], true)) {
            $rawStep = (int) ($this->tracking_step ?? 0);

            return max(1, min(4, $rawStep));
        }

        return 0;
    }

    /**
     * Resolve button label for the next seller tracking advancement action.
     */
    protected function resolveNextTrackingLabel(string $orderStatus, int $trackingStep): ?string
    {
        if (! in_array($orderStatus, ['SHIPPING', 'SHIPPED'], true)) {
            return null;
        }

        return match (true) {
            $trackingStep <= 1 => 'Tới kho Tân Bình',
            $trackingStep === 2 => 'Tới bưu cục Thủ Đức',
            $trackingStep === 3 => 'Shipper đang giao',
            $trackingStep === 4 => 'Xác nhận đã giao',
            default => null,
        };
    }

    /**
     * Resolve carrier name from shipment record or shipping_method fallback.
     */
    protected function resolveCarrierName(): string
    {
        if ($this->relationLoaded('shipment') && $this->shipment) {
            $raw = trim((string) ($this->shipment->carrier_name ?? ''));
            if ($raw !== '') {
                return $raw;
            }
        }

        $shippingMethod = strtoupper(trim((string) ($this->shipping_method ?? 'FAST')));

        return $shippingMethod === 'EXPRESS'
            ? 'Ahamove Hỏa Tốc'
            : 'Giao Hàng Nhanh (GHN)';
    }

    /**
     * Resolve tracking code from shipment record, falling back deterministically if legacy row is blank.
     */
    protected function resolveTrackingCode(): string
    {
        if ($this->relationLoaded('shipment') && $this->shipment) {
            $raw = trim((string) ($this->shipment->tracking_code ?? ''));
            if ($raw !== '') {
                return $raw;
            }
        }

        $shippingMethod = strtoupper(trim((string) ($this->shipping_method ?? 'FAST')));
        $prefix = $shippingMethod === 'EXPRESS' ? 'AHA' : 'GHN';
        $seed = strtoupper(substr(hash('sha256', (string) ($this->order_code ?? $this->id)), 0, 6));

        return "{$prefix}-2026-{$seed}";
    }

    /**
     * Determine whether Escrow has actually been released (has a RELEASE transaction in escrow_transactions).
     */
    protected function resolveIsEscrowReleased(string $escrowStatus): bool
    {
        if ($this->relationLoaded('escrowTransactions')) {
            if ($this->escrowTransactions->contains(
                static fn ($tx): bool => strtoupper((string) ($tx->transaction_type ?? '')) === 'RELEASE'
            )) {
                return true;
            }

            return strtoupper($escrowStatus) === 'RELEASED';
        }

        if (strtoupper($escrowStatus) === 'RELEASED') {
            return true;
        }

        if ($this->resource instanceof \App\Models\Order) {
            return $this->resource->escrowTransactions()
                ->whereRaw("UPPER(CAST(transaction_type AS TEXT)) = 'RELEASE'")
                ->exists();
        }

        return false;
    }

    /**
     * Resolve timestamp of the RELEASE escrow transaction if present.
     */
    protected function resolveEscrowReleasedAt(): ?Carbon
    {
        if ($this->relationLoaded('escrowTransactions')) {
            $releaseTx = $this->escrowTransactions
                ->first(static fn ($tx): bool => strtoupper((string) ($tx->transaction_type ?? '')) === 'RELEASE');

            return $releaseTx?->created_at
                ? Carbon::instance($releaseTx->created_at)->copy()->setTimezone(self::TRACKING_TIMEZONE)
                : null;
        }

        if ($this->resource instanceof \App\Models\Order) {
            $releaseTx = $this->resource->escrowTransactions()
                ->whereRaw("UPPER(CAST(transaction_type AS TEXT)) = 'RELEASE'")
                ->orderByDesc('id')
                ->first();

            return $releaseTx?->created_at
                ? Carbon::instance($releaseTx->created_at)->copy()->setTimezone(self::TRACKING_TIMEZONE)
                : null;
        }

        return null;
    }

    /**
     * Build detailed shipment tracking timeline (newest event first) in Asia/Ho_Chi_Minh timezone,
     * showing ONLY milestones from step 1 up to the current tracking_step.
     *
     * @return array<int, array{title: string, description: string, location: string, time: string, timestamp: string, is_completed: bool}>
     */
    protected function buildTrackingEvents(
        string $orderStatus,
        string $paymentStatus,
        string $carrierName,
        int $effectiveTrackingStep,
        bool $isEscrowReleased,
        Carbon $now
    ): array {
        $tz = self::TRACKING_TIMEZONE;
        $events = [];

        $makeEvent = static function (
            string $title,
            string $description,
            string $location,
            Carbon $at,
            bool $isCompleted
        ) use ($tz): array {
            $localized = $at->copy()->setTimezone($tz);

            return [
                'title' => $title,
                'description' => $description,
                'location' => $location,
                'time' => $localized->format('d/m/Y H:i'),
                'timestamp' => $localized->toIso8601String(),
                'is_completed' => $isCompleted,
            ];
        };

        $createdAt = $this->created_at
            ? Carbon::instance($this->created_at)->copy()->setTimezone($tz)
            : $now->copy();

        // 1. Order placed
        $events[] = $makeEvent(
            'Đặt hàng thành công',
            "Đơn hàng #{$this->order_code} đã được khởi tạo trên hệ thống.",
            'Hệ thống izithrift',
            $createdAt,
            true
        );

        $lastAt = $createdAt->copy();

        // 2. Payment & Escrow hold (when paid)
        $isPaid = ($paymentStatus === 'PAID' || $this->paid_at !== null);
        if ($isPaid) {
            $paidAt = $this->paid_at
                ? Carbon::instance($this->paid_at)->copy()->setTimezone($tz)
                : $lastAt->copy()->addMinutes(2);
            if ($paidAt->lt($lastAt)) {
                $paidAt = $lastAt->copy();
            }

            $events[] = $makeEvent(
                'Thanh toán & Tạm giữ tiền an toàn',
                'Thanh toán đã được xác nhận và tạm giữ an toàn qua izithrift Đảm Bảo.',
                'Ví Escrow izithrift',
                $paidAt,
                true
            );
            $lastAt = $paidAt->copy();
        }

        $isPreparingOrBeyond = in_array(
            $orderStatus,
            ['PREPARING', 'SHIPPING', 'SHIPPED', 'DELIVERED', 'COMPLETED'],
            true
        );
        $isShippingOrBeyond = in_array(
            $orderStatus,
            ['SHIPPING', 'SHIPPED', 'DELIVERED', 'COMPLETED'],
            true
        );
        $isDeliveredOrBeyond = in_array(
            $orderStatus,
            ['DELIVERED', 'COMPLETED'],
            true
        );
        $isCompleted = ($orderStatus === 'COMPLETED');

        // 3. Preparing stage
        if ($isPreparingOrBeyond || $this->preparing_at !== null) {
            $preparingAt = $this->preparing_at
                ? Carbon::instance($this->preparing_at)->copy()->setTimezone($tz)
                : $lastAt->copy()->addMinutes(5);
            if ($preparingAt->lt($lastAt)) {
                $preparingAt = $lastAt->copy();
            }

            $shopLocation = ($this->relationLoaded('seller') && $this->seller && trim((string) $this->seller->display_name) !== '')
                ? (string) $this->seller->display_name
                : 'Kho người bán – TP.HCM';

            $events[] = $makeEvent(
                'Tiệm đang chuẩn bị hàng',
                'Shop đang đóng gói sản phẩm để bàn giao cho đơn vị vận chuyển.',
                $shopLocation,
                $preparingAt,
                $isShippingOrBeyond || ! $isPreparingOrBeyond
            );
            $lastAt = $preparingAt->copy();
        }

        // 4. Shipping stages strictly from Step 1 up to current tracking_step (never show future unclicked steps)
        $hasRecordedDeliveredEvent = false;

        if ($isShippingOrBeyond && $effectiveTrackingStep >= 1) {
            $storedEvents = is_array($this->tracking_events) ? $this->tracking_events : [];
            $normalizedStored = [];

            foreach ($storedEvents as $rawEv) {
                if (! is_array($rawEv)) {
                    continue;
                }

                $stepNum = (int) ($rawEv['step'] ?? 0);
                if ($stepNum > 0 && $stepNum > $effectiveTrackingStep) {
                    continue;
                }

                $evAt = ! empty($rawEv['timestamp'])
                    ? Carbon::parse((string) $rawEv['timestamp'])->setTimezone($tz)
                    : $lastAt->copy();

                $title = trim((string) ($rawEv['title'] ?? ''));
                if ($title === '') {
                    continue;
                }

                if ($stepNum === 5 || $title === 'Giao hàng thành công') {
                    $hasRecordedDeliveredEvent = true;
                }

                $evCompleted = isset($rawEv['is_completed'])
                    ? (bool) $rawEv['is_completed']
                    : ($isDeliveredOrBeyond || $stepNum < $effectiveTrackingStep || $stepNum !== 4);

                if ($isDeliveredOrBeyond) {
                    $evCompleted = true;
                }

                $evDescription = trim((string) ($rawEv['description'] ?? ''));
                if ($stepNum === 1 || $title === 'Đơn vị vận chuyển đã lấy hàng thành công') {
                    $evDescription = preg_replace('/\s+từ chủ tiệm\.?$/u', '.', $evDescription) ?? $evDescription;
                    if ($evDescription === '' || $evDescription === '.') {
                        $evDescription = "{$carrierName} đã lấy hàng thành công.";
                    }
                }

                $normalizedStored[] = [
                    'title' => $title,
                    'description' => $evDescription,
                    'location' => trim((string) ($rawEv['location'] ?? '')),
                    'time' => trim((string) ($rawEv['time'] ?? '')) !== ''
                        ? trim((string) $rawEv['time'])
                        : $evAt->format('d/m/Y H:i'),
                    'timestamp' => $evAt->toIso8601String(),
                    'is_completed' => $evCompleted,
                ];
                $lastAt = $evAt->copy();
            }

            if (! empty($normalizedStored)) {
                foreach ($normalizedStored as $item) {
                    $events[] = $item;
                }
            } else {
                // Legacy fallback: emit ONLY reached steps 1..min(4, effectiveTrackingStep)
                $rawShippedAt = $this->shipped_at
                    ?? ($this->relationLoaded('shipment') ? $this->shipment?->shipped_at : null);
                $shippedAt = $rawShippedAt
                    ? Carbon::instance($rawShippedAt)->copy()->setTimezone($tz)
                    : $lastAt->copy()->addMinutes(5);
                if ($shippedAt->lt($lastAt)) {
                    $shippedAt = $lastAt->copy();
                }

                $legacyStages = [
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
                        $isDeliveredOrBeyond,
                    ],
                ];

                $maxLegacyStep = min(4, $effectiveTrackingStep);
                for ($step = 1; $step <= $maxLegacyStep; $step++) {
                    $stageAt = $shippedAt->copy()->addMinutes($step - 1);
                    [$title, $desc, $loc, $done] = $legacyStages[$step];
                    $events[] = $makeEvent($title, $desc, $loc, $stageAt, $done);
                    $lastAt = $stageAt->copy();
                }
            }
        }

        // 5. Delivered stage (avoid duplicate if already recorded in tracking_events step 5)
        if ($isDeliveredOrBeyond && ! $hasRecordedDeliveredEvent) {
            $rawDeliveredAt = $this->delivered_at
                ?? ($this->relationLoaded('shipment') ? $this->shipment?->delivered_at : null);
            $deliveredAt = $rawDeliveredAt
                ? Carbon::instance($rawDeliveredAt)->copy()->setTimezone($tz)
                : $lastAt->copy()->addMinutes(5);
            if ($deliveredAt->lt($lastAt)) {
                $deliveredAt = $lastAt->copy()->addMinute();
            }

            $events[] = $makeEvent(
                'Giao hàng thành công',
                'Đã giao đến địa chỉ người nhận.',
                $this->resolveRecipientLocation(),
                $deliveredAt,
                true
            );
            $lastAt = $deliveredAt->copy();
        }

        // 6. Buyer confirmed delivery (order completed)
        if ($isCompleted) {
            $completedAt = $this->completed_at
                ? Carbon::instance($this->completed_at)->copy()->setTimezone($tz)
                : $lastAt->copy()->addMinutes(5);
            if ($completedAt->lt($lastAt)) {
                $completedAt = $lastAt->copy()->addMinute();
            }

            $events[] = $makeEvent(
                'Người mua đã xác nhận nhận hàng',
                'Người mua đã xác nhận đã nhận được hàng thành công.',
                'Hệ thống izithrift',
                $completedAt,
                true
            );
            $lastAt = $completedAt->copy();

            // 6b. Escrow released to seller (ONLY shown once actually released)
            if ($isEscrowReleased) {
                $releasedAt = $this->resolveEscrowReleasedAt() ?? $completedAt->copy();
                if ($releasedAt->lt($lastAt)) {
                    $releasedAt = $lastAt->copy();
                }

                $events[] = $makeEvent(
                    'Đã giải ngân cho shop',
                    'izithrift Đảm Bảo đã giải ngân tiền hàng vào ví khả dụng của người bán.',
                    'Ví Escrow izithrift',
                    $releasedAt,
                    true
                );
                $lastAt = $releasedAt->copy();
            }
        }

        // 7. Cancelled / Refunded terminal stage
        if (in_array($orderStatus, ['CANCELLED', 'REFUNDED', 'REFUND_PENDING'], true)) {
            $cancelledAt = $this->cancelled_at
                ? Carbon::instance($this->cancelled_at)->copy()->setTimezone($tz)
                : $lastAt->copy()->addMinute();
            if ($cancelledAt->lt($lastAt)) {
                $cancelledAt = $lastAt->copy();
            }

            $cancelDesc = trim((string) ($this->cancel_reason ?? ''));
            if ($cancelDesc === '') {
                $cancelDesc = 'Đơn hàng đã bị hủy.';
            }

            $events[] = $makeEvent(
                $orderStatus === 'REFUNDED' ? 'Đơn hàng đã hoàn tiền' : 'Đơn hàng đã bị hủy',
                $cancelDesc,
                'Hệ thống izithrift',
                $cancelledAt,
                true
            );
        }

        // Return newest milestone on top
        return array_values(array_reverse($events));
    }

    /**
     * Format destination district/province from shipping_address_snapshot for the Delivered milestone.
     */
    protected function resolveRecipientLocation(): string
    {
        $snapshot = is_array($this->shipping_address_snapshot) ? $this->shipping_address_snapshot : [];
        $parts = array_values(array_filter([
            trim((string) ($snapshot['district_ward'] ?? '')),
            trim((string) ($snapshot['province_city'] ?? '')),
        ], static fn (string $v): bool => $v !== ''));

        if (! empty($parts)) {
            return implode(', ', $parts);
        }

        return 'Địa chỉ người nhận';
    }
}
