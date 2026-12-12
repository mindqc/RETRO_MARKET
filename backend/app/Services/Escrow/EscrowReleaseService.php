<?php

namespace App\Services\Escrow;

use App\Enums\DisputeStatus;
use App\Enums\EscrowStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\InvalidStateTransitionException;
use App\Exceptions\RolePermissionDeniedException;
use App\Models\EscrowTransaction;
use App\Models\Notification;
use App\Models\Order;
use App\Models\Payment;
use App\Models\SellerBankAccount;
use App\Models\SellerProfile;
use App\Models\User;
use App\Models\WalletTransaction;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EscrowReleaseService
{
    public const TIMEZONE = 'Asia/Ho_Chi_Minh';

    public const AUTO_COMPLETE_DAYS = 3;

    public const OUTFLOW_ENTRY_TYPES = [
        'DEBIT',
        'WITHDRAWAL',
        'DISPUTE_CLAWBACK',
        'REFUND_DEDUCTION',
    ];

    protected static ?bool $hasTotalSalesColumn = null;

    /**
     * Buyer confirms receipt of a DELIVERED order, transitioning it to COMPLETED.
     * - Online/Escrow-paid orders: mark COMPLETED & set completed_at, keeping escrow_status = HELD
     *   (funds remain in pending/held escrow until manual Admin/Moderator approval or 3-day auto-release).
     * - COD orders: mark COMPLETED & payment_status = PAID and record revenue immediately.
     *
     * @throws RolePermissionDeniedException
     * @throws InvalidStateTransitionException
     */
    public function confirmDeliveryByBuyer(User $buyer, Order $order): Order
    {
        if ((int) $order->buyer_id !== (int) $buyer->id) {
            throw new RolePermissionDeniedException('Bạn không có quyền xác nhận nhận hàng cho đơn này.');
        }

        $orderStatus = $order->order_status instanceof OrderStatus
            ? $order->order_status->value
            : (string) $order->order_status;

        // Idempotency: If order is already completed, return immediately without releasing escrow
        if ($orderStatus === OrderStatus::COMPLETED->value) {
            return $order->fresh(['items', 'seller.sellerProfile', 'shipment', 'escrowTransactions', 'walletTransaction', 'review']);
        }

        if ($orderStatus !== OrderStatus::DELIVERED->value) {
            throw new InvalidStateTransitionException('Chỉ có thể xác nhận nhận hàng khi đơn hàng đang ở trạng thái Đã giao (DELIVERED).');
        }

        $isCod = strtoupper((string) ($order->payment_method ?? 'VIETQR')) === 'COD';
        if ($isCod) {
            return $this->completeDeliveredOrder(
                $order,
                $buyer,
                'Người mua xác nhận đã nhận hàng COD hợp lệ (OF-05).'
            );
        }

        return DB::transaction(function () use ($order): Order {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::where('id', $order->id)->lockForUpdate()->firstOrFail();

            $disputeStatus = $lockedOrder->dispute_status instanceof DisputeStatus
                ? $lockedOrder->dispute_status->value
                : (string) $lockedOrder->dispute_status;

            // Dispute Freeze Guard (BR-DP-02)
            if ($disputeStatus !== DisputeStatus::NONE->value || $lockedOrder->escrow_frozen_at !== null) {
                throw new InvalidStateTransitionException('Đơn hàng đang có khiếu nại nên tiền trung gian Escrow đã bị đóng băng (BR-DP-02).');
            }

            $currentOrderStatus = $lockedOrder->order_status instanceof OrderStatus
                ? $lockedOrder->order_status->value
                : (string) $lockedOrder->order_status;

            if ($currentOrderStatus === OrderStatus::COMPLETED->value) {
                return $lockedOrder->fresh(['items', 'seller.sellerProfile', 'shipment', 'escrowTransactions', 'walletTransaction', 'review']);
            }

            if ($currentOrderStatus !== OrderStatus::DELIVERED->value) {
                throw new InvalidStateTransitionException('Chỉ có thể xác nhận nhận hàng khi đơn hàng đang ở trạng thái Đã giao (DELIVERED).');
            }

            $now = now(self::TIMEZONE);
            $salesAmount = round((float) ((float) $lockedOrder->seller_net_amount > 0 ? $lockedOrder->seller_net_amount : $lockedOrder->item_subtotal), 2);
            $formattedAmount = number_format($salesAmount, 0, ',', '.');

            // Transition ONLY order_status -> COMPLETED; keep escrow_status = HELD (do NOT release immediately)
            $lockedOrder->update([
                'order_status' => OrderStatus::COMPLETED,
                'delivered_at' => $lockedOrder->delivered_at ?? $now,
                'completed_at' => $now,
            ]);

            Notification::create([
                'user_id' => $lockedOrder->seller_id,
                'type' => 'ORDER_COMPLETED',
                'title' => 'Người mua đã xác nhận nhận hàng',
                'body' => "Người mua đã xác nhận nhận hàng đơn #{$lockedOrder->order_code}. Số tiền {$formattedAmount}đ đang được tạm giữ an toàn và chờ giải ngân vào số dư khả dụng.",
                'target_type' => 'orders',
                'target_id' => $lockedOrder->id,
                'deep_link_route' => "/seller/orders/{$lockedOrder->id}",
                'is_read' => false,
            ]);

            return $lockedOrder->fresh(['items', 'seller.sellerProfile', 'shipment', 'escrowTransactions', 'walletTransaction', 'review']);
        });
    }

    /**
     * Complete a delivered order (both Escrow-paid and COD):
     * - Paid/Escrow-held orders: release item_subtotal from escrow_held_balance to wallet_balance (available_balance),
     *   increment seller completed_orders_count & total_sales, write immutable EscrowTransaction & WalletTransaction,
     *   and notify seller.
     * - COD orders: mark order COMPLETED & payment_status PAID, increment seller completed_orders_count & total_sales,
     *   and notify seller.
     *
     * @throws InvalidStateTransitionException
     */
    public function completeDeliveredOrder(
        Order $order,
        ?User $triggeredBy = null,
        string $note = '',
        bool $fromAdminDisputeVerdict = false
    ): Order {
        return DB::transaction(function () use ($order, $triggeredBy, $note, $fromAdminDisputeVerdict) {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::where('id', $order->id)->lockForUpdate()->firstOrFail();

            $disputeStatus = $lockedOrder->dispute_status instanceof DisputeStatus
                ? $lockedOrder->dispute_status->value
                : (string) $lockedOrder->dispute_status;

            // Dispute Freeze Guard (BR-DP-02)
            if (! $fromAdminDisputeVerdict && ($disputeStatus !== 'NONE' || $lockedOrder->escrow_frozen_at !== null)) {
                throw new InvalidStateTransitionException('Đơn hàng đang có khiếu nại nên tiền trung gian Escrow đã bị đóng băng (BR-DP-02).');
            }

            $currentOrderStatus = $lockedOrder->order_status instanceof OrderStatus
                ? $lockedOrder->order_status->value
                : (string) $lockedOrder->order_status;
            $paymentStatus = $lockedOrder->payment_status instanceof PaymentStatus
                ? $lockedOrder->payment_status->value
                : (string) $lockedOrder->payment_status;
            $escrowStatus = $lockedOrder->escrow_status instanceof EscrowStatus
                ? $lockedOrder->escrow_status->value
                : (string) $lockedOrder->escrow_status;
            $isCod = strtoupper((string) ($lockedOrder->payment_method ?? 'VIETQR')) === 'COD';
            $now = now(self::TIMEZONE);

            // Idempotency Guard (BR-FN-07): Do not complete or release twice
            if ($currentOrderStatus === OrderStatus::COMPLETED->value && ($isCod || $escrowStatus === EscrowStatus::RELEASED->value)) {
                return $lockedOrder->fresh(['items', 'seller.sellerProfile', 'shipment', 'escrowTransactions', 'walletTransaction', 'review']);
            }

            if (! $fromAdminDisputeVerdict && $currentOrderStatus !== OrderStatus::DELIVERED->value) {
                throw new InvalidStateTransitionException('Chỉ có thể hoàn tất đơn hàng đang ở trạng thái Đã giao (DELIVERED).');
            }

            if (
                ! $isCod
                && ($escrowStatus === EscrowStatus::RELEASED->value || WalletTransaction::where('order_id', $lockedOrder->id)->where('entry_type', 'CREDIT')->exists())
            ) {
                if ($escrowStatus !== EscrowStatus::RELEASED->value || $currentOrderStatus !== OrderStatus::COMPLETED->value) {
                    $lockedOrder->update([
                        'order_status' => OrderStatus::COMPLETED,
                        'escrow_status' => EscrowStatus::RELEASED,
                        'completed_at' => $lockedOrder->completed_at ?? $now,
                    ]);
                }

                return $lockedOrder->fresh(['items', 'seller.sellerProfile', 'shipment', 'escrowTransactions', 'walletTransaction', 'review']);
            }

            $sellerProfile = SellerProfile::where('user_id', $lockedOrder->seller_id)->lockForUpdate()->first();
            if (! $sellerProfile) {
                SellerProfile::firstOrCreate(['user_id' => $lockedOrder->seller_id]);
                $sellerProfile = SellerProfile::where('user_id', $lockedOrder->seller_id)->lockForUpdate()->firstOrFail();
            }
            $salesAmount = round((float) ((float) $lockedOrder->seller_net_amount > 0 ? $lockedOrder->seller_net_amount : $lockedOrder->item_subtotal), 2);
            $formattedAmount = number_format($salesAmount, 0, ',', '.');

            $isEscrowPaidOrder = ($paymentStatus === PaymentStatus::PAID->value && $escrowStatus === EscrowStatus::HELD->value);

            if ($isEscrowPaidOrder) {
                $paidPayment = Payment::where('order_id', $lockedOrder->id)
                    ->where('status', PaymentStatus::PAID)
                    ->first();

                // 1. Create immutable EscrowTransaction (RELEASE)
                $escrowTx = EscrowTransaction::create([
                    'transaction_code' => 'ESC-REL-' . strtoupper(Str::random(10)),
                    'order_id' => $lockedOrder->id,
                    'payment_id' => $paidPayment?->id,
                    'buyer_id' => $lockedOrder->buyer_id,
                    'seller_id' => $lockedOrder->seller_id,
                    'transaction_type' => 'RELEASE',
                    'gross_amount' => $lockedOrder->total_amount,
                    'item_subtotal_amount' => $lockedOrder->item_subtotal,
                    'buyer_protection_fee_amount' => $lockedOrder->buyer_protection_fee,
                    'seller_released_amount' => $lockedOrder->item_subtotal,
                    'buyer_refunded_amount' => 0.00,
                    'platform_fee_retained' => $lockedOrder->buyer_protection_fee,
                    'triggered_by_user_id' => $triggeredBy?->id,
                    'note' => $note ?: 'Giải ngân tiền trung gian cho người bán (DEC-04 / OF-05).',
                ]);

                // 2. Credit available wallet_balance (automatically offsets any negative balance) and deduct escrow_held_balance
                $balanceBefore = $this->calculateSellerAvailableBalance((int) $lockedOrder->seller_id);
                $balanceAfter = round($balanceBefore + $salesAmount, 2);

                // 3. Create immutable WalletTransaction (CREDIT)
                WalletTransaction::create([
                    'wallet_tx_code' => 'WTX-' . $now->format('Y') . '-' . strtoupper(Str::random(8)),
                    'seller_id' => $lockedOrder->seller_id,
                    'order_id' => $lockedOrder->id,
                    'escrow_transaction_id' => $escrowTx->id,
                    'entry_type' => 'CREDIT',
                    'amount' => $salesAmount,
                    'balance_before' => $balanceBefore,
                    'balance_after' => $balanceAfter,
                    'description' => 'Giải ngân 100% tiền hàng từ đơn ' . $lockedOrder->order_code,
                ]);

                $profileUpdates = [
                    'wallet_balance' => $balanceAfter,
                    'escrow_held_balance' => max(0.00, round((float) $sellerProfile->escrow_held_balance - $salesAmount, 2)),
                    'completed_orders_count' => (int) $sellerProfile->completed_orders_count + 1,
                ];
                if ($this->sellerProfileHasTotalSalesColumn()) {
                    $profileUpdates['total_sales'] = round((float) ($sellerProfile->total_sales ?? 0.0) + $salesAmount, 2);
                }
                $sellerProfile->update($profileUpdates);

                // 4. Update Order status
                $lockedOrder->update([
                    'order_status' => OrderStatus::COMPLETED,
                    'escrow_status' => EscrowStatus::RELEASED,
                    'delivered_at' => $lockedOrder->delivered_at ?? $now,
                    'completed_at' => $now,
                ]);

                // 5. Notify Seller with released amount & sales revenue
                Notification::create([
                    'user_id' => $lockedOrder->seller_id,
                    'type' => 'ESCROW_RELEASED',
                    'title' => 'Tiền hàng đã được giải ngân vào ví',
                    'body' => "Đơn hàng #{$lockedOrder->order_code} đã hoàn tất. Số tiền {$formattedAmount}đ đã được giải ngân vào số dư khả dụng và cộng vào doanh số bán hàng của bạn.",
                    'target_type' => 'orders',
                    'target_id' => $lockedOrder->id,
                    'deep_link_route' => '/seller/wallet',
                    'is_read' => false,
                ]);

                return $lockedOrder->fresh(['items', 'seller.sellerProfile', 'shipment', 'escrowTransactions', 'walletTransaction', 'review']);
            }

            if ($isCod) {
                $balanceBefore = $this->calculateSellerAvailableBalance((int) $lockedOrder->seller_id);
                $balanceAfter = $balanceBefore;

                if (! WalletTransaction::where('order_id', $lockedOrder->id)->where('entry_type', 'CREDIT')->exists()) {
                    $escrowTx = EscrowTransaction::create([
                        'transaction_code' => 'ESC-COD-' . strtoupper(Str::random(10)),
                        'order_id' => $lockedOrder->id,
                        'payment_id' => null,
                        'buyer_id' => $lockedOrder->buyer_id,
                        'seller_id' => $lockedOrder->seller_id,
                        'transaction_type' => 'RELEASE',
                        'gross_amount' => $lockedOrder->total_amount,
                        'item_subtotal_amount' => $lockedOrder->item_subtotal,
                        'buyer_protection_fee_amount' => $lockedOrder->buyer_protection_fee,
                        'seller_released_amount' => $salesAmount,
                        'buyer_refunded_amount' => 0.00,
                        'platform_fee_retained' => $lockedOrder->buyer_protection_fee,
                        'triggered_by_user_id' => $triggeredBy?->id,
                        'note' => $note ?: 'Ghi nhận doanh thu và giải ngân tiền hàng đơn COD hoàn tất.',
                    ]);

                    $balanceAfter = round($balanceBefore + $salesAmount, 2);

                    WalletTransaction::create([
                        'wallet_tx_code' => 'WTX-' . $now->format('Y') . '-' . strtoupper(Str::random(8)),
                        'seller_id' => $lockedOrder->seller_id,
                        'order_id' => $lockedOrder->id,
                        'escrow_transaction_id' => $escrowTx->id,
                        'entry_type' => 'CREDIT',
                        'amount' => $salesAmount,
                        'balance_before' => $balanceBefore,
                        'balance_after' => $balanceAfter,
                        'description' => 'Giải ngân tiền hàng COD từ đơn ' . $lockedOrder->order_code,
                    ]);
                }

                $profileUpdates = [
                    'wallet_balance' => $balanceAfter,
                    'escrow_held_balance' => max(0.00, round((float) $sellerProfile->escrow_held_balance - $salesAmount, 2)),
                    'completed_orders_count' => (int) $sellerProfile->completed_orders_count + 1,
                ];
                if ($this->sellerProfileHasTotalSalesColumn()) {
                    $profileUpdates['total_sales'] = round((float) ($sellerProfile->total_sales ?? 0.0) + $salesAmount, 2);
                }
                $sellerProfile->update($profileUpdates);

                $lockedOrder->update([
                    'order_status' => OrderStatus::COMPLETED,
                    'payment_status' => PaymentStatus::PAID,
                    'paid_at' => $lockedOrder->paid_at ?? $now,
                    'delivered_at' => $lockedOrder->delivered_at ?? $now,
                    'completed_at' => $now,
                ]);

                Notification::create([
                    'user_id' => $lockedOrder->seller_id,
                    'type' => 'ORDER_COMPLETED',
                    'title' => 'Đơn hàng COD đã hoàn tất',
                    'body' => "Đơn hàng COD #{$lockedOrder->order_code} đã hoàn tất. Số tiền {$formattedAmount}đ đã được cộng vào số dư khả dụng và doanh số bán hàng của bạn.",
                    'target_type' => 'orders',
                    'target_id' => $lockedOrder->id,
                    'deep_link_route' => "/seller/orders/{$lockedOrder->id}",
                    'is_read' => false,
                ]);

                return $lockedOrder->fresh(['items', 'seller.sellerProfile', 'shipment', 'escrowTransactions', 'walletTransaction', 'review']);
            }

            throw new InvalidStateTransitionException('Đơn hàng phải ở trạng thái đã thanh toán (PAID/HELD) hoặc đơn COD mới có thể hoàn tất và ghi nhận doanh số.');
        });
    }

    /**
     * Release Escrow funds for a COMPLETED (or Admin-approved HELD / dispute-resolved DELIVERED) order that is still HELD.
     * Used by Admin manual PIN-verified release, background 3-day auto-release command, and Dispute verdicts.
     *
     * @throws InvalidStateTransitionException
     */
    public function releaseCompletedOrderEscrow(
        Order $order,
        ?User $triggeredBy = null,
        string $note = '',
        bool $fromAdminDisputeVerdict = false,
        bool $allowAdminForceRelease = false
    ): Order {
        return DB::transaction(function () use ($order, $triggeredBy, $note, $fromAdminDisputeVerdict, $allowAdminForceRelease): Order {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::where('id', $order->id)->lockForUpdate()->firstOrFail();

            $disputeStatus = $lockedOrder->dispute_status instanceof DisputeStatus
                ? $lockedOrder->dispute_status->value
                : strtoupper((string) $lockedOrder->dispute_status);

            if (! $fromAdminDisputeVerdict) {
                $activeDisputeValues = array_merge(DisputeStatus::activeValues(), ['DISPUTED']);
                $hasOpenDispute = $lockedOrder->dispute()
                    ->whereIn('status', $activeDisputeValues)
                    ->exists();

                if (in_array($disputeStatus, $activeDisputeValues, true) || $lockedOrder->escrow_frozen_at !== null || $hasOpenDispute) {
                    throw new InvalidStateTransitionException('Đơn hàng đang có khiếu nại hoặc Escrow bị đóng băng nên không thể giải ngân.');
                }
            }

            $currentOrderStatus = $lockedOrder->order_status instanceof OrderStatus
                ? $lockedOrder->order_status->value
                : strtoupper((string) $lockedOrder->order_status);
            $paymentStatus = $lockedOrder->payment_status instanceof PaymentStatus
                ? $lockedOrder->payment_status->value
                : strtoupper((string) $lockedOrder->payment_status);
            $escrowStatus = $lockedOrder->escrow_status instanceof EscrowStatus
                ? $lockedOrder->escrow_status->value
                : strtoupper((string) $lockedOrder->escrow_status);

            if ($allowAdminForceRelease) {
                $blockedOrderStatuses = ['CANCELLED', 'REFUNDED', 'PENDING_PAYMENT', 'UNPAID'];
                if (in_array($currentOrderStatus, $blockedOrderStatuses, true)) {
                    throw new InvalidStateTransitionException('Không thể giải ngân cho đơn hàng đã hủy, đã hoàn tiền hoặc chưa thanh toán.');
                }
            } else {
                $allowedOrderStatuses = $fromAdminDisputeVerdict
                    ? [OrderStatus::COMPLETED->value, OrderStatus::DELIVERED->value]
                    : [OrderStatus::COMPLETED->value];

                if (! in_array($currentOrderStatus, $allowedOrderStatuses, true)) {
                    throw new InvalidStateTransitionException('Chỉ có thể giải ngân cho đơn hàng đã hoàn thành (COMPLETED).');
                }
            }

            $hasTerminalEscrowTx = EscrowTransaction::where('order_id', $lockedOrder->id)
                ->whereRaw("UPPER(CAST(transaction_type AS TEXT)) IN ('RELEASE', 'FULL_REFUND', 'PARTIAL_REFUND', 'REFUND')")
                ->exists();
            $hasCreditWalletTx = WalletTransaction::where('order_id', $lockedOrder->id)
                ->where('entry_type', 'CREDIT')
                ->exists();

            if ($escrowStatus === EscrowStatus::RELEASED->value || $hasTerminalEscrowTx || $hasCreditWalletTx) {
                throw new InvalidStateTransitionException('Đơn hàng này đã được giải ngân hoặc hoàn tiền trước đó.');
            }

            if ($paymentStatus !== PaymentStatus::PAID->value || ! in_array($escrowStatus, [EscrowStatus::HELD->value, 'HOLD'], true)) {
                throw new InvalidStateTransitionException('Đơn hàng phải đang ở trạng thái Tạm giữ tiền (PAID/HELD) mới có thể giải ngân.');
            }

            $sellerProfile = SellerProfile::where('user_id', $lockedOrder->seller_id)->lockForUpdate()->first();
            if (! $sellerProfile) {
                SellerProfile::firstOrCreate(['user_id' => $lockedOrder->seller_id]);
                $sellerProfile = SellerProfile::where('user_id', $lockedOrder->seller_id)->lockForUpdate()->firstOrFail();
            }

            $now = now(self::TIMEZONE);
            $salesAmount = round((float) ((float) $lockedOrder->seller_net_amount > 0 ? $lockedOrder->seller_net_amount : $lockedOrder->item_subtotal), 2);
            $formattedAmount = number_format($salesAmount, 0, ',', '.');

            $paidPayment = Payment::where('order_id', $lockedOrder->id)
                ->where('status', PaymentStatus::PAID)
                ->first();

            // 1. Append immutable EscrowTransaction (RELEASE)
            $escrowTx = EscrowTransaction::create([
                'transaction_code' => 'ESC-REL-' . strtoupper(Str::random(10)),
                'order_id' => $lockedOrder->id,
                'payment_id' => $paidPayment?->id,
                'buyer_id' => $lockedOrder->buyer_id,
                'seller_id' => $lockedOrder->seller_id,
                'transaction_type' => 'RELEASE',
                'gross_amount' => $lockedOrder->total_amount,
                'item_subtotal_amount' => $lockedOrder->item_subtotal,
                'buyer_protection_fee_amount' => $lockedOrder->buyer_protection_fee,
                'seller_released_amount' => $lockedOrder->item_subtotal,
                'buyer_refunded_amount' => 0.00,
                'platform_fee_retained' => $lockedOrder->buyer_protection_fee,
                'triggered_by_user_id' => $triggeredBy?->id,
                'note' => $note ?: 'Giải ngân tiền trung gian cho người bán (DEC-04 / OF-05).',
            ]);

            // 2. Credit available wallet_balance (offsets any negative clawback balance) & deduct escrow_held_balance
            $balanceBefore = $this->calculateSellerAvailableBalance((int) $lockedOrder->seller_id);
            $balanceAfter = round($balanceBefore + $salesAmount, 2);

            // 3. Append immutable WalletTransaction (CREDIT)
            WalletTransaction::create([
                'wallet_tx_code' => 'WTX-' . $now->format('Y') . '-' . strtoupper(Str::random(8)),
                'seller_id' => $lockedOrder->seller_id,
                'order_id' => $lockedOrder->id,
                'escrow_transaction_id' => $escrowTx->id,
                'entry_type' => 'CREDIT',
                'amount' => $salesAmount,
                'balance_before' => $balanceBefore,
                'balance_after' => $balanceAfter,
                'description' => 'Giải ngân 100% tiền hàng từ đơn ' . $lockedOrder->order_code,
            ]);

            $profileUpdates = [
                'wallet_balance' => $balanceAfter,
                'escrow_held_balance' => max(0.00, round((float) $sellerProfile->escrow_held_balance - $salesAmount, 2)),
                'completed_orders_count' => (int) $sellerProfile->completed_orders_count + 1,
            ];
            if ($this->sellerProfileHasTotalSalesColumn()) {
                $profileUpdates['total_sales'] = round((float) ($sellerProfile->total_sales ?? 0.0) + $salesAmount, 2);
            }
            $sellerProfile->update($profileUpdates);

            // 4. Update Order status to COMPLETED & escrow_status to RELEASED
            $lockedOrder->update([
                'order_status' => OrderStatus::COMPLETED,
                'escrow_status' => EscrowStatus::RELEASED,
                'delivered_at' => $lockedOrder->delivered_at ?? $now,
                'completed_at' => $lockedOrder->completed_at ?? $now,
            ]);

            // 5. Notify Seller
            Notification::create([
                'user_id' => $lockedOrder->seller_id,
                'type' => 'ESCROW_RELEASED',
                'title' => 'Tiền hàng đã được giải ngân vào ví',
                'body' => "Đơn hàng #{$lockedOrder->order_code} đã được giải ngân. Số tiền {$formattedAmount}đ đã được cộng vào số dư khả dụng của bạn.",
                'target_type' => 'orders',
                'target_id' => $lockedOrder->id,
                'deep_link_route' => '/seller/wallet',
                'is_read' => false,
            ]);

            return $lockedOrder->fresh(['items', 'seller.sellerProfile', 'shipment', 'escrowTransactions', 'walletTransaction', 'review']);
        });
    }

    /**
     * Backward-compatible alias for DisputeService and other callers releasing Escrow to seller.
     *
     * @throws InvalidStateTransitionException
     */
    public function releaseOrderEscrowToSeller(
        Order $order,
        ?User $triggeredBy = null,
        string $note = '',
        bool $fromAdminDisputeVerdict = false
    ): Order {
        $orderStatus = $order->order_status instanceof OrderStatus
            ? $order->order_status->value
            : (string) $order->order_status;
        $escrowStatus = $order->escrow_status instanceof EscrowStatus
            ? $order->escrow_status->value
            : (string) $order->escrow_status;

        if ($orderStatus === OrderStatus::COMPLETED->value && $escrowStatus === EscrowStatus::HELD->value) {
            return $this->releaseCompletedOrderEscrow($order, $triggeredBy, $note, $fromAdminDisputeVerdict);
        }

        return $this->completeDeliveredOrder($order, $triggeredBy, $note, $fromAdminDisputeVerdict);
    }

    /**
     * Get seller wallet overview, balance summary, and immutable ledger transactions.
     */
    public function getSellerWalletSummary(User $seller, int $perPage = 15): array
    {
        $sellerProfile = SellerProfile::where('user_id', $seller->id)->first();

        $walletTransactions = WalletTransaction::where('seller_id', $seller->id)
            ->with(['order', 'escrowTransaction', 'bankAccount'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage);

        $recentEscrowTransactions = EscrowTransaction::where('seller_id', $seller->id)
            ->orderByDesc('created_at')
            ->limit(10)
            ->get();

        $netAmountExpr = 'COALESCE(SUM(CASE WHEN COALESCE(seller_net_amount, 0) > 0 THEN seller_net_amount ELSE COALESCE(item_subtotal, 0) END), 0) as total';

        $completedOrdersQuery = Order::query()
            ->where('seller_id', $seller->id)
            ->where('order_status', OrderStatus::COMPLETED->value)
            ->where(function ($q) {
                $q->whereNull('escrow_status')
                    ->orWhereNotIn('escrow_status', [
                        EscrowStatus::REFUNDED->value,
                        EscrowStatus::REFUND_PENDING->value,
                    ]);
            });

        $completedOrdersCount = (int) (clone $completedOrdersQuery)->count();
        $totalSales = round((float) (clone $completedOrdersQuery)
            ->selectRaw($netAmountExpr)
            ->value('total'), 2);

        $pendingBalance = round((float) Order::query()
            ->where('seller_id', $seller->id)
            ->where(function ($q) {
                $q->where(function ($inProgressQ) {
                    $inProgressQ->whereIn('order_status', [
                        OrderStatus::CONFIRMED->value,
                        OrderStatus::PAID->value,
                        OrderStatus::PREPARING->value,
                        OrderStatus::SHIPPING->value,
                        OrderStatus::SHIPPED->value,
                        OrderStatus::DELIVERED->value,
                    ])->where(function ($escrowQ) {
                        $escrowQ->whereNull('escrow_status')
                            ->orWhereNotIn('escrow_status', [
                                EscrowStatus::RELEASED->value,
                                EscrowStatus::REFUNDED->value,
                                EscrowStatus::REFUND_PENDING->value,
                            ]);
                    });
                })->orWhere(function ($completedHeldQ) {
                    $completedHeldQ->where('order_status', OrderStatus::COMPLETED->value)
                        ->where('escrow_status', EscrowStatus::HELD->value)
                        ->whereNotExists(function ($sub) {
                            $sub->selectRaw('1')
                                ->from('escrow_transactions')
                                ->whereColumn('escrow_transactions.order_id', 'orders.id')
                                ->whereRaw("UPPER(CAST(escrow_transactions.transaction_type AS TEXT)) IN ('RELEASE', 'FULL_REFUND', 'PARTIAL_REFUND', 'REFUND')");
                        });
                });
            })
            ->selectRaw($netAmountExpr)
            ->value('total'), 2);

        $availableBalance = $this->calculateSellerAvailableBalance((int) $seller->id);
        $withdrawnTotal = $this->calculateSellerWithdrawnTotal((int) $seller->id);

        return [
            'seller_profile' => $sellerProfile,
            'wallet_balance' => number_format($availableBalance, 2, '.', ''),
            'available_balance' => number_format($availableBalance, 2, '.', ''),
            'pending_balance' => number_format($pendingBalance, 2, '.', ''),
            'escrow_holding' => number_format($pendingBalance, 2, '.', ''),
            'escrow_held_balance' => number_format($pendingBalance, 2, '.', ''),
            'completed_orders_count' => $completedOrdersCount,
            'total_sales' => number_format($totalSales, 2, '.', ''),
            'withdrawn_total' => number_format($withdrawnTotal, 2, '.', ''),
            'wallet_transactions' => $walletTransactions,
            'recent_escrow_transactions' => $recentEscrowTransactions,
        ];
    }

    /**
     * List all linked bank accounts belonging to the authenticated seller.
     *
     * @return Collection<int, SellerBankAccount>
     */
    public function listSellerBankAccounts(User $seller): Collection
    {
        return SellerBankAccount::query()
            ->where('user_id', $seller->id)
            ->orderByDesc('is_default')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Link a new bank account for the authenticated seller.
     * Automatically sets is_default = true for the seller's first bank account.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function createSellerBankAccount(User $seller, array $data): SellerBankAccount
    {
        return DB::transaction(function () use ($seller, $data): SellerBankAccount {
            $bankCode = strtoupper(trim((string) $data['bank_code']));
            $bankName = trim((string) $data['bank_name']);
            $accountNumber = preg_replace('/\s+/', '', trim((string) $data['account_number'])) ?: '';
            $accountHolder = mb_strtoupper(trim((string) $data['account_holder']), 'UTF-8');

            $duplicateExists = SellerBankAccount::query()
                ->where('user_id', $seller->id)
                ->where('bank_code', $bankCode)
                ->where('account_number', $accountNumber)
                ->exists();

            if ($duplicateExists) {
                throw ValidationException::withMessages([
                    'account_number' => ['Tài khoản ngân hàng này đã được liên kết trước đó.'],
                ]);
            }

            $hasExisting = SellerBankAccount::query()
                ->where('user_id', $seller->id)
                ->exists();

            $isDefault = ! $hasExisting ? true : (bool) ($data['is_default'] ?? false);

            if ($isDefault && $hasExisting) {
                SellerBankAccount::query()
                    ->where('user_id', $seller->id)
                    ->where('is_default', true)
                    ->update(['is_default' => false]);
            }

            return SellerBankAccount::create([
                'user_id' => $seller->id,
                'bank_code' => $bankCode,
                'bank_name' => $bankName,
                'account_number' => $accountNumber,
                'account_holder' => $accountHolder,
                'is_default' => $isDefault,
            ]);
        });
    }

    /**
     * Delete a bank account owned by the authenticated seller.
     * Promotes the latest remaining account to default if the deleted one was default.
     */
    public function deleteSellerBankAccount(User $seller, int $bankAccountId): void
    {
        DB::transaction(function () use ($seller, $bankAccountId): void {
            /** @var SellerBankAccount $account */
            $account = SellerBankAccount::query()
                ->where('id', $bankAccountId)
                ->where('user_id', $seller->id)
                ->lockForUpdate()
                ->firstOrFail();

            $wasDefault = (bool) $account->is_default;
            $account->delete();

            if ($wasDefault) {
                $nextDefault = SellerBankAccount::query()
                    ->where('user_id', $seller->id)
                    ->orderByDesc('id')
                    ->first();

                if ($nextDefault !== null) {
                    $nextDefault->update(['is_default' => true]);
                }
            }
        });
    }

    /**
     * Atomically withdraw funds from seller's available balance to a linked bank account
     * and append an immutable WITHDRAWAL entry to wallet_transactions.
     *
     * @return array{
     *     available_balance: float,
     *     wallet_balance: float,
     *     withdrawn_amount: float,
     *     bank_account: SellerBankAccount,
     *     transaction: WalletTransaction
     * }
     *
     * @throws ValidationException
     */
    public function withdrawToBankAccount(User $seller, int $bankAccountId, float $amount): array
    {
        return DB::transaction(function () use ($seller, $bankAccountId, $amount): array {
            $bankAccount = SellerBankAccount::query()
                ->where('id', $bankAccountId)
                ->where('user_id', $seller->id)
                ->first();

            if (! $bankAccount) {
                throw ValidationException::withMessages([
                    'bank_account_id' => ['Tài khoản ngân hàng không tồn tại hoặc không thuộc quyền sở hữu của bạn.'],
                ]);
            }

            // Acquire pessimistic row lock on SellerProfile to prevent concurrent double-withdrawal races
            $sellerProfile = SellerProfile::where('user_id', $seller->id)->lockForUpdate()->first();
            if (! $sellerProfile) {
                SellerProfile::firstOrCreate(['user_id' => $seller->id]);
                $sellerProfile = SellerProfile::where('user_id', $seller->id)->lockForUpdate()->firstOrFail();
            }

            $availableBalance = $this->calculateSellerAvailableBalance((int) $seller->id);
            $withdrawAmount = round($amount, 2);

            if ($availableBalance <= 0.00) {
                throw ValidationException::withMessages([
                    'available_balance' => [
                        'Số dư ví đang âm do cấn trừ khiếu nại. Doanh thu từ các đơn hàng tiếp theo sẽ tự động bù trừ khoản này.',
                    ],
                ]);
            }

            if ($withdrawAmount < 10000.00) {
                throw ValidationException::withMessages([
                    'amount' => ['Số tiền rút tối thiểu là 10.000đ.'],
                ]);
            }

            if ($withdrawAmount > $availableBalance) {
                throw ValidationException::withMessages([
                    'amount' => [
                        'Số tiền rút vượt quá số dư ví khả dụng hiện tại (' . number_format($availableBalance, 0, ',', '.') . 'đ).',
                    ],
                ]);
            }

            $now = now(self::TIMEZONE);
            $balanceBefore = $availableBalance;
            $balanceAfter = round($balanceBefore - $withdrawAmount, 2);

            $sellerProfile->update([
                'wallet_balance' => $balanceAfter,
            ]);

            $walletTx = WalletTransaction::create([
                'wallet_tx_code' => 'WDR-' . $now->format('Y') . '-' . strtoupper(Str::random(8)),
                'seller_id' => $seller->id,
                'order_id' => null,
                'escrow_transaction_id' => null,
                'bank_account_id' => $bankAccount->id,
                'entry_type' => 'WITHDRAWAL',
                'status' => 'COMPLETED',
                'amount' => -$withdrawAmount,
                'balance_before' => $balanceBefore,
                'balance_after' => $balanceAfter,
                'description' => "Rút tiền về {$bankAccount->bank_name} •••• {$bankAccount->last4}",
            ]);

            $formattedAmount = number_format($withdrawAmount, 0, ',', '.');
            Notification::create([
                'user_id' => $seller->id,
                'type' => 'WALLET_WITHDRAWAL',
                'title' => 'Rút tiền về ngân hàng thành công',
                'body' => "Yêu cầu rút {$formattedAmount}đ về {$bankAccount->bank_name} •••• {$bankAccount->last4} đã hoàn tất.",
                'target_type' => 'wallet',
                'target_id' => $walletTx->id,
                'deep_link_route' => '/seller/wallet',
                'is_read' => false,
            ]);

            return [
                'available_balance' => $balanceAfter,
                'wallet_balance' => $balanceAfter,
                'withdrawn_amount' => $withdrawAmount,
                'bank_account' => $bankAccount,
                'transaction' => $walletTx->load('bankAccount'),
            ];
        });
    }

    /**
     * Compute seller revenue, completed order count, withdrawn total, and bar chart series
     * for the requested period (month | quarter | year) in Asia/Ho_Chi_Minh timezone.
     *
     * @return array<string, mixed>
     */
    public function getSellerWalletStats(User $seller, string $period = 'month'): array
    {
        $normalizedPeriod = in_array(strtolower(trim($period)), ['month', 'quarter', 'year'], true)
            ? strtolower(trim($period))
            : 'month';

        $now = now(self::TIMEZONE);

        if ($normalizedPeriod === 'quarter') {
            $start = $now->copy()->firstOfQuarter()->startOfDay();
            $end = $now->copy()->lastOfQuarter()->endOfDay();
            $quarterStartMonth = (int) $start->month;
            $periodLabel = 'Quý ' . $now->quarter . '/' . $now->year;

            $buckets = [];
            for ($i = 0; $i < 3; $i++) {
                $monthNum = $quarterStartMonth + $i;
                $buckets[$monthNum] = [
                    'label' => 'T' . $monthNum,
                    'revenue' => 0.0,
                    'withdrawn' => 0.0,
                ];
            }
        } elseif ($normalizedPeriod === 'year') {
            $start = $now->copy()->startOfYear();
            $end = $now->copy()->endOfYear();
            $periodLabel = 'Năm ' . $now->year;

            $buckets = [
                1 => ['label' => 'Q1', 'revenue' => 0.0, 'withdrawn' => 0.0],
                2 => ['label' => 'Q2', 'revenue' => 0.0, 'withdrawn' => 0.0],
                3 => ['label' => 'Q3', 'revenue' => 0.0, 'withdrawn' => 0.0],
                4 => ['label' => 'Q4', 'revenue' => 0.0, 'withdrawn' => 0.0],
            ];
        } else {
            $start = $now->copy()->startOfMonth();
            $end = $now->copy()->endOfMonth();
            $periodLabel = 'Tháng ' . $now->format('m/Y');

            $buckets = [
                1 => ['label' => 'T1', 'revenue' => 0.0, 'withdrawn' => 0.0],
                2 => ['label' => 'T2', 'revenue' => 0.0, 'withdrawn' => 0.0],
                3 => ['label' => 'T3', 'revenue' => 0.0, 'withdrawn' => 0.0],
                4 => ['label' => 'T4', 'revenue' => 0.0, 'withdrawn' => 0.0],
            ];
        }

        $resolveBucketKey = static function (Carbon $dt) use ($normalizedPeriod): int {
            $local = $dt->copy()->setTimezone(self::TIMEZONE);
            if ($normalizedPeriod === 'quarter') {
                return (int) $local->month;
            }
            if ($normalizedPeriod === 'year') {
                return (int) $local->quarter;
            }

            // Month: 4 weeks (days 1-7 => T1, 8-14 => T2, 15-21 => T3, 22-end => T4)
            return min(4, (int) floor(((int) $local->day - 1) / 7) + 1);
        };

        $completedOrders = Order::query()
            ->select(['id', 'seller_net_amount', 'item_subtotal', 'completed_at', 'updated_at', 'created_at'])
            ->where('seller_id', $seller->id)
            ->where('order_status', OrderStatus::COMPLETED->value)
            ->where(function ($q) {
                $q->whereNull('escrow_status')
                    ->orWhereNotIn('escrow_status', [
                        EscrowStatus::REFUNDED->value,
                        EscrowStatus::REFUND_PENDING->value,
                    ]);
            })
            ->whereRaw('COALESCE(completed_at, updated_at, created_at) BETWEEN ? AND ?', [$start, $end])
            ->get();

        $salesRevenue = 0.0;
        foreach ($completedOrders as $order) {
            $net = (float) $order->seller_net_amount > 0
                ? (float) $order->seller_net_amount
                : (float) ($order->item_subtotal ?? 0.0);
            $net = round($net, 2);
            $salesRevenue = round($salesRevenue + $net, 2);

            $effectiveTimestamp = $order->completed_at ?? $order->updated_at ?? $order->created_at;
            if ($effectiveTimestamp !== null) {
                $key = $resolveBucketKey(Carbon::parse($effectiveTimestamp));
                if (isset($buckets[$key])) {
                    $buckets[$key]['revenue'] = round($buckets[$key]['revenue'] + $net, 2);
                }
            }
        }

        $withdrawals = WalletTransaction::query()
            ->select(['id', 'amount', 'created_at'])
            ->where('seller_id', $seller->id)
            ->where('entry_type', 'WITHDRAWAL')
            ->where(function ($q) {
                $q->whereNull('status')
                    ->orWhere('status', 'COMPLETED');
            })
            ->whereBetween('created_at', [$start, $end])
            ->get();

        $withdrawnTotal = 0.0;
        foreach ($withdrawals as $tx) {
            $amt = round(abs((float) $tx->amount), 2);
            $withdrawnTotal = round($withdrawnTotal + $amt, 2);

            if ($tx->created_at !== null) {
                $key = $resolveBucketKey(Carbon::parse($tx->created_at));
                if (isset($buckets[$key])) {
                    $buckets[$key]['withdrawn'] = round($buckets[$key]['withdrawn'] + $amt, 2);
                }
            }
        }

        return [
            'period' => $normalizedPeriod,
            'period_label' => $periodLabel,
            'range' => [
                'start' => $start->toIso8601String(),
                'end' => $end->toIso8601String(),
            ],
            'sales_revenue' => $salesRevenue,
            'completed_orders_count' => $completedOrders->count(),
            'withdrawn_total' => $withdrawnTotal,
            'chart_series' => array_values($buckets),
        ];
    }

    /**
     * Compute the seller's true available wallet balance from immutable ledger entries
     * plus any legacy completed/clawed-back orders predating CREDIT ledger entries.
     * Allowed to go negative when post-release dispute clawbacks exceed remaining balance.
     */
    public function calculateSellerAvailableBalance(int $sellerId): float
    {
        $creditedInflows = round((float) WalletTransaction::query()
            ->where('seller_id', $sellerId)
            ->whereIn('entry_type', ['CREDIT', 'DISPUTE_COMPENSATION'])
            ->where(function ($q) {
                $q->whereNull('status')
                    ->orWhere('status', 'COMPLETED');
            })
            ->selectRaw('COALESCE(SUM(ABS(amount)), 0) as total')
            ->value('total'), 2);

        $netAmountExpr = 'COALESCE(SUM(CASE WHEN COALESCE(seller_net_amount, 0) > 0 THEN seller_net_amount ELSE COALESCE(item_subtotal, 0) END), 0) as total';

        $legacyUncreditedInflows = round((float) Order::query()
            ->where('seller_id', $sellerId)
            ->whereNotExists(function ($sub) use ($sellerId) {
                $sub->selectRaw('1')
                    ->from('wallet_transactions')
                    ->whereColumn('wallet_transactions.order_id', 'orders.id')
                    ->where('wallet_transactions.seller_id', $sellerId)
                    ->where('wallet_transactions.entry_type', 'CREDIT');
            })
            ->where(function ($q) use ($sellerId) {
                $q->where(function ($completedQ) {
                    $completedQ->where('order_status', OrderStatus::COMPLETED->value)
                        ->where(function ($escrowQ) {
                            $escrowQ->whereNull('escrow_status')
                                ->orWhereNotIn('escrow_status', [
                                    EscrowStatus::HELD->value,
                                    EscrowStatus::REFUNDED->value,
                                    EscrowStatus::REFUND_PENDING->value,
                                ]);
                        });
                })->orWhereExists(function ($clawbackSub) use ($sellerId) {
                    $clawbackSub->selectRaw('1')
                        ->from('wallet_transactions')
                        ->whereColumn('wallet_transactions.order_id', 'orders.id')
                        ->where('wallet_transactions.seller_id', $sellerId)
                        ->whereIn('wallet_transactions.entry_type', ['DISPUTE_CLAWBACK', 'REFUND_DEDUCTION']);
                });
            })
            ->selectRaw($netAmountExpr)
            ->value('total'), 2);

        $walletOutflows = $this->calculateSellerWalletOutflows($sellerId);

        return round(($creditedInflows + $legacyUncreditedInflows) - $walletOutflows, 2);
    }

    /**
     * Sum completed outflow ledger entries (WITHDRAWAL, DEBIT, DISPUTE_CLAWBACK, REFUND_DEDUCTION).
     */
    protected function calculateSellerWalletOutflows(int $sellerId): float
    {
        return round((float) WalletTransaction::query()
            ->where('seller_id', $sellerId)
            ->whereIn('entry_type', self::OUTFLOW_ENTRY_TYPES)
            ->where(function ($q) {
                $q->whereNull('status')
                    ->orWhere('status', 'COMPLETED');
            })
            ->selectRaw('COALESCE(SUM(ABS(amount)), 0) as total')
            ->value('total'), 2);
    }

    /**
     * Sum completed WITHDRAWAL entries for a seller (positive magnitude).
     */
    protected function calculateSellerWithdrawnTotal(int $sellerId): float
    {
        return round((float) WalletTransaction::query()
            ->where('seller_id', $sellerId)
            ->where('entry_type', 'WITHDRAWAL')
            ->where(function ($q) {
                $q->whereNull('status')
                    ->orWhere('status', 'COMPLETED');
            })
            ->selectRaw('COALESCE(SUM(ABS(amount)), 0) as total')
            ->value('total'), 2);
    }

    /**
     * Auto-complete DELIVERED orders whose delivered_at <= now('Asia/Ho_Chi_Minh')->subDays($days),
     * releasing Escrow / updating seller sales and sending seller notifications identically to buyer confirmation.
     */
    public function autoCompleteDeliveredOrdersOlderThan(int $days = self::AUTO_COMPLETE_DAYS, ?User $triggeredBy = null): array
    {
        $days = max(1, $days);
        $cutoff = now(self::TIMEZONE)->subDays($days);

        $dueOrderIds = Order::where('order_status', OrderStatus::DELIVERED)
            ->where('dispute_status', DisputeStatus::NONE)
            ->whereNull('escrow_frozen_at')
            ->whereNotNull('delivered_at')
            ->where('delivered_at', '<=', $cutoff)
            ->pluck('id')
            ->toArray();

        $completedOrderIds = [];

        foreach ($dueOrderIds as $id) {
            try {
                $order = Order::where('id', $id)
                    ->where('order_status', OrderStatus::DELIVERED)
                    ->where('dispute_status', DisputeStatus::NONE)
                    ->whereNull('escrow_frozen_at')
                    ->whereNotNull('delivered_at')
                    ->where('delivered_at', '<=', $cutoff)
                    ->first();

                if ($order) {
                    $this->completeDeliveredOrder(
                        $order,
                        $triggeredBy,
                        "Tự động hoàn tất đơn hàng sau {$days} ngày kể từ khi giao hàng (Asia/Ho_Chi_Minh)."
                    );
                    $completedOrderIds[] = $order->id;
                }
            } catch (\Throwable $e) {
                continue;
            }
        }

        return [
            'auto_completed_count' => count($completedOrderIds),
            'auto_completed_order_ids' => $completedOrderIds,
            'cutoff' => $cutoff->toIso8601String(),
        ];
    }

    /**
     * Batch auto-complete due delivered orders based on auto_complete_at or 3-day delivered_at threshold.
     */
    public function autoCompleteDueDeliveredOrders(?User $triggeredBy = null): array
    {
        $now = now(self::TIMEZONE);
        $cutoff3Days = $now->copy()->subDays(self::AUTO_COMPLETE_DAYS);

        $dueOrderIds = Order::where('order_status', OrderStatus::DELIVERED)
            ->where('dispute_status', DisputeStatus::NONE)
            ->whereNull('escrow_frozen_at')
            ->where(function ($query) use ($now, $cutoff3Days) {
                $query->where('auto_complete_at', '<=', $now)
                    ->orWhere(function ($sub) use ($cutoff3Days) {
                        $sub->whereNotNull('delivered_at')
                            ->where('delivered_at', '<=', $cutoff3Days);
                    });
            })
            ->pluck('id')
            ->toArray();

        $completedOrderIds = [];

        foreach ($dueOrderIds as $id) {
            try {
                $order = Order::where('id', $id)
                    ->where('order_status', OrderStatus::DELIVERED)
                    ->where('dispute_status', DisputeStatus::NONE)
                    ->whereNull('escrow_frozen_at')
                    ->first();

                if ($order) {
                    $this->completeDeliveredOrder(
                        $order,
                        $triggeredBy,
                        'Tự động hoàn tất đơn hàng và giải ngân 100% tiền hàng sau 3 ngày kể từ khi giao hàng (Asia/Ho_Chi_Minh).'
                    );
                    $completedOrderIds[] = $order->id;
                }
            } catch (\Throwable $e) {
                // If skipped or locked by concurrent transaction, continue
                continue;
            }
        }

        return [
            'auto_completed_count' => count($completedOrderIds),
            'auto_completed_order_ids' => $completedOrderIds,
        ];
    }

    /**
     * Silently auto-release Escrow for COMPLETED orders whose completed_at <= now - $days,
     * still in HELD escrow (no RELEASE/refund transaction) and with no open dispute.
     */
    public function autoReleaseCompletedOrdersOlderThan(int $days = self::AUTO_COMPLETE_DAYS): array
    {
        $days = max(1, $days);
        $cutoff = now(self::TIMEZONE)->subDays($days);

        $dueOrderIds = Order::query()
            ->where('order_status', OrderStatus::COMPLETED)
            ->where('payment_status', PaymentStatus::PAID)
            ->where('escrow_status', EscrowStatus::HELD)
            ->where('dispute_status', DisputeStatus::NONE)
            ->whereNull('escrow_frozen_at')
            ->whereNotNull('completed_at')
            ->where('completed_at', '<=', $cutoff)
            ->whereDoesntHave('escrowTransactions', function ($q) {
                $q->whereRaw("UPPER(CAST(transaction_type AS TEXT)) IN ('RELEASE', 'FULL_REFUND', 'PARTIAL_REFUND', 'REFUND')");
            })
            ->whereDoesntHave('dispute', function ($q) {
                $q->whereIn('status', DisputeStatus::activeValues());
            })
            ->pluck('id')
            ->toArray();

        $releasedOrderIds = [];

        foreach ($dueOrderIds as $id) {
            try {
                $order = Order::query()
                    ->where('id', $id)
                    ->where('order_status', OrderStatus::COMPLETED)
                    ->where('payment_status', PaymentStatus::PAID)
                    ->where('escrow_status', EscrowStatus::HELD)
                    ->where('dispute_status', DisputeStatus::NONE)
                    ->whereNull('escrow_frozen_at')
                    ->whereNotNull('completed_at')
                    ->where('completed_at', '<=', $cutoff)
                    ->first();

                if ($order) {
                    $this->releaseCompletedOrderEscrow(
                        $order,
                        null,
                        "Tự động giải ngân sau {$days} ngày kể từ khi hoàn thành đơn"
                    );
                    $releasedOrderIds[] = $order->id;
                }
            } catch (\Throwable $e) {
                continue;
            }
        }

        return [
            'auto_released_count' => count($releasedOrderIds),
            'auto_released_order_ids' => $releasedOrderIds,
            'cutoff' => $cutoff->toIso8601String(),
        ];
    }

    protected function sellerProfileHasTotalSalesColumn(): bool
    {
        if (self::$hasTotalSalesColumn === null) {
            self::$hasTotalSalesColumn = Schema::hasColumn('seller_profiles', 'total_sales');
        }

        return self::$hasTotalSalesColumn;
    }
}
