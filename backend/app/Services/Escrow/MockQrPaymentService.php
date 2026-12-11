<?php

namespace App\Services\Escrow;

use App\Enums\AuctionStatus;
use App\Enums\EscrowStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductStatus;
use App\Exceptions\EscrowLedgerIntegrityException;
use App\Exceptions\InvalidStateTransitionException;
use App\Exceptions\RolePermissionDeniedException;
use App\Models\Auction;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\EscrowTransaction;
use App\Models\Notification;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\SellerProfile;
use App\Models\User;
use App\Services\Auction\AuctionLifecycleService;
use App\Services\Order\OrderCancellationService;
use App\Services\Order\OrderExpirationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MockQrPaymentService
{
    public function __construct(
        protected ?OrderExpirationService $orderExpirationService = null
    ) {
        $this->orderExpirationService = $this->orderExpirationService ?? app(OrderExpirationService::class);
    }

    /**
     * Get payment session details (M-PM-01).
     *
     * @throws RolePermissionDeniedException
     */
    public function getPaymentSession(User $user, int $paymentId): Payment
    {
        $payment = Payment::with(['order.items', 'order.seller.profile', 'order.seller.sellerProfile', 'order.buyer.profile', 'order.shipment'])->findOrFail($paymentId);

        if ($user->id !== $payment->payer_id && $user->id !== $payment->order->seller_id && ! $user->isInternalStaff()) {
            throw new RolePermissionDeniedException('Bạn không có quyền truy cập phiên thanh toán này.');
        }

        $order = $payment->order;
        if ($order && $this->isOrderOverdueForExpiration($order)) {
            $this->orderExpirationService->expireOrderIfOverdue($order->id);
            $payment = Payment::with(['order.items', 'order.seller.profile', 'order.seller.sellerProfile', 'order.buyer.profile', 'order.shipment'])->findOrFail($paymentId);
        }

        return $payment;
    }

    /**
     * Retrieve the active PENDING payment session for a buyer's unpaid order,
     * or create a fresh PENDING payment session if the previous attempt failed before expiration.
     *
     * @throws RolePermissionDeniedException
     * @throws InvalidStateTransitionException
     */
    public function getOrCreatePendingPaymentForOrder(User $buyer, int $orderId): Payment
    {
        $locator = Order::select('id', 'buyer_id', 'order_status', 'payment_status', 'payment_expires_at')
            ->findOrFail($orderId);

        if ((int) $locator->buyer_id !== (int) $buyer->id && ! $buyer->isInternalStaff()) {
            throw new RolePermissionDeniedException('Bạn không có quyền tạo liên kết thanh toán cho đơn hàng này.');
        }

        if ($this->isOrderOverdueForExpiration($locator)) {
            $this->orderExpirationService->expireOrderIfOverdue($locator->id);
            throw new InvalidStateTransitionException('Đơn hàng đã quá hạn thanh toán và đã tự động bị hủy.');
        }

        $payment = DB::transaction(function () use ($buyer, $orderId) {
            /** @var Order $order */
            $order = Order::where('id', $orderId)->lockForUpdate()->firstOrFail();

            if ((int) $order->buyer_id !== (int) $buyer->id && ! $buyer->isInternalStaff()) {
                throw new RolePermissionDeniedException('Bạn không có quyền tạo liên kết thanh toán cho đơn hàng này.');
            }

            $orderStatus = $order->order_status instanceof OrderStatus ? $order->order_status->value : (string) $order->order_status;
            $paymentStatus = $order->payment_status instanceof PaymentStatus ? $order->payment_status->value : (string) $order->payment_status;

            if ($orderStatus !== 'PENDING_PAYMENT' || $paymentStatus !== 'UNPAID') {
                throw new InvalidStateTransitionException("Đơn hàng ở trạng thái '{$orderStatus}' không thể tạo liên kết thanh toán VNPay.");
            }

            $now = now('Asia/Ho_Chi_Minh');
            if ($order->payment_expires_at && $now->gte($order->payment_expires_at)) {
                throw new InvalidStateTransitionException('Phiên thanh toán của đơn hàng đã hết hạn.');
            }

            $existingPending = Payment::where('order_id', $order->id)
                ->where('status', PaymentStatus::PENDING)
                ->latest('id')
                ->first();

            if ($existingPending) {
                return $existingPending;
            }

            $prefix = strtoupper((string) $order->order_source) === 'AUCTION' ? 'PAY-AUC-' : 'PAY-2026-';
            $paymentRef = $prefix . strtoupper(Str::random(8));
            $qrPayload = "IZITHRIFT_QR|{$order->order_code}|{$order->total_amount}";

            return Payment::create([
                'payment_reference' => $paymentRef,
                'order_id' => $order->id,
                'payer_id' => $order->buyer_id,
                'amount' => (float) $order->total_amount,
                'qr_payload' => $qrPayload,
                'status' => PaymentStatus::PENDING,
                'expires_at' => $order->payment_expires_at ?? $now->copy()->addMinutes(15),
            ]);
        });

        return $payment->load(['order.items', 'order.seller.profile', 'order.seller.sellerProfile', 'order.buyer.profile', 'order.shipment']);
    }

    /**
     * Simulate QR payment success with idempotent duplicate prevention (M-PM-02 / BR-FN-03).
     *
     * @throws RolePermissionDeniedException
     * @throws InvalidStateTransitionException
     * @throws EscrowLedgerIntegrityException
     */
    public function simulateSuccess(User $buyer, int $paymentId): array
    {
        $locator = Payment::with('order:id,order_status,payment_status,payment_expires_at')
            ->select('id', 'order_id', 'payer_id')
            ->findOrFail($paymentId);

        if ($locator->payer_id !== $buyer->id && ! $buyer->isInternalStaff()) {
            throw new RolePermissionDeniedException('Bạn không phải người thực hiện thanh toán cho đơn hàng này.');
        }

        if ($locator->order && $this->isOrderOverdueForExpiration($locator->order)) {
            $this->orderExpirationService->expireOrderIfOverdue($locator->order_id);
            throw new InvalidStateTransitionException('Phiên thanh toán đã hết hạn. Đơn hàng đã tự động bị hủy.');
        }

        return DB::transaction(function () use ($buyer, $paymentId, $locator) {
            // Lock Hierarchy: Order -> Payment -> SellerProfile
            /** @var Order $order */
            $order = Order::where('id', $locator->order_id)->lockForUpdate()->firstOrFail();

            /** @var Payment $payment */
            $payment = Payment::where('id', $paymentId)->lockForUpdate()->firstOrFail();

            if ((int) $payment->order_id !== (int) $order->id) {
                throw new InvalidStateTransitionException('Dữ liệu thanh toán không hợp lệ với đơn hàng.');
            }

            if ($payment->payer_id !== $buyer->id && ! $buyer->isInternalStaff()) {
                throw new RolePermissionDeniedException('Bạn không phải người thực hiện thanh toán cho đơn hàng này.');
            }

            $orderStatus = $order->order_status instanceof OrderStatus ? $order->order_status->value : (string) $order->order_status;
            $paymentStatus = $payment->status instanceof PaymentStatus ? $payment->status->value : (string) $payment->status;

            // BR-FN-03: Idempotent replay check (no double escrow hold)
            if ($paymentStatus === 'PAID' && in_array($orderStatus, ['PAID', 'PREPARING', 'SHIPPING', 'SHIPPED', 'DELIVERED', 'COMPLETED'], true)) {
                return [
                    'order' => $order->fresh(['items', 'seller.profile', 'seller.sellerProfile', 'buyer.profile', 'payments', 'shipment', 'dispute']),
                    'payment' => $payment->fresh(),
                    'idempotent_replay' => true,
                ];
            }

            if ($orderStatus !== 'PENDING_PAYMENT' || $paymentStatus !== 'PENDING') {
                throw new InvalidStateTransitionException("Không thể thanh toán đơn hàng ở trạng thái '{$orderStatus}'.");
            }

            $now = now('Asia/Ho_Chi_Minh');
            if ($order->payment_expires_at && $now->gte($order->payment_expires_at)) {
                throw new InvalidStateTransitionException('Phiên thanh toán QR đã hết hạn. Vui lòng đặt lại đơn hàng.');
            }

            // 1. Mark Payment PAID
            // Inventory for FIXED_PRICE orders is already atomically decremented once in
            // CheckoutService::executePlaceOrderTransaction() under lockForUpdate() and restored
            // only if the order transitions to CANCELLED/EXPIRED — never deduct stock a second time here.
            $payment->update([
                'status' => PaymentStatus::PAID,
                'paid_at' => $now,
            ]);

            // 2. Mark Order PREPARING (paid & ready for seller fulfillment) and Escrow HELD
            $order->update([
                'order_status' => OrderStatus::PREPARING,
                'payment_status' => PaymentStatus::PAID,
                'escrow_status' => EscrowStatus::HELD,
                'paid_at' => $now,
                'preparing_at' => $now,
            ]);

            // 3. Record Immutable Escrow HOLD Ledger Record
            $escCode = 'ESC-HOLD-' . strtoupper(Str::random(8));
            EscrowTransaction::create([
                'transaction_code' => $escCode,
                'order_id' => $order->id,
                'payment_id' => $payment->id,
                'buyer_id' => $order->buyer_id,
                'seller_id' => $order->seller_id,
                'transaction_type' => 'HOLD',
                'gross_amount' => (float) $order->total_amount,
                'item_subtotal_amount' => (float) $order->item_subtotal,
                'buyer_protection_fee_amount' => (float) $order->buyer_protection_fee,
                'seller_released_amount' => 0.00,
                'buyer_refunded_amount' => 0.00,
                'platform_fee_retained' => 0.00,
                'triggered_by_user_id' => $buyer->id,
                'note' => 'Giữ tiền trung gian Escrow khi người mua thanh toán QR thành công.',
            ]);

            // 4. Update Seller Profile escrow_held_balance using BCMath (with safe decimal fallback)
            $sellerProfile = SellerProfile::where('user_id', $order->seller_id)->lockForUpdate()->first();
            if (! $sellerProfile) {
                throw new EscrowLedgerIntegrityException('Không tìm thấy hồ sơ người bán để ký quỹ Escrow.');
            }

            $sellerProfile->escrow_held_balance = function_exists('bcadd')
                ? bcadd((string) $sellerProfile->escrow_held_balance, (string) $order->item_subtotal, 2)
                : number_format((float) $sellerProfile->escrow_held_balance + (float) $order->item_subtotal, 2, '.', '');
            $sellerProfile->save();

            // 5. Remove paid order products from buyer's shopping cart (if any remain)
            $buyerCart = Cart::where('user_id', $order->buyer_id)->first();
            if ($buyerCart) {
                $orderedProductIds = $order->items()->pluck('product_id')->filter()->all();
                if (! empty($orderedProductIds)) {
                    CartItem::where('cart_id', $buyerCart->id)
                        ->whereIn('product_id', $orderedProductIds)
                        ->delete();
                }
            }

            // 6. Notify Buyer & Seller
            $this->notifyBuyerPaymentSuccess($order);
            $this->notifySellerNewOrder($order, 'VietQR');

            return [
                'order' => $order->fresh(['items', 'seller.profile', 'seller.sellerProfile', 'buyer.profile', 'payments', 'shipment', 'dispute']),
                'payment' => $payment->fresh(),
                'idempotent_replay' => false,
            ];
        });
    }

    /**
     * Confirm payment paid via external payment gateway callback (e.g. VNPay IPN / Return).
     * Enforces idempotency, pessimistic row-locking (Order -> Payment -> SellerProfile),
     * and append-only Escrow HOLD ledger integrity.
     *
     * @throws InvalidStateTransitionException
     * @throws EscrowLedgerIntegrityException
     */
    public function completePaymentByGateway(int $paymentId, string $gatewayLabel = 'VNPay'): array
    {
        $locator = Payment::with('order:id,order_status,payment_status,payment_expires_at')
            ->select('id', 'order_id')
            ->findOrFail($paymentId);

        if ($locator->order && $this->isOrderOverdueForExpiration($locator->order)) {
            $this->orderExpirationService->expireOrderIfOverdue($locator->order_id);
            throw new InvalidStateTransitionException('Phiên thanh toán đã hết hạn. Đơn hàng đã tự động bị hủy.');
        }

        return DB::transaction(function () use ($paymentId, $locator, $gatewayLabel) {
            // Lock Hierarchy: Order -> Payment -> SellerProfile
            /** @var Order $order */
            $order = Order::where('id', $locator->order_id)->lockForUpdate()->firstOrFail();

            /** @var Payment $payment */
            $payment = Payment::where('id', $paymentId)->lockForUpdate()->firstOrFail();

            if ((int) $payment->order_id !== (int) $order->id) {
                throw new InvalidStateTransitionException('Dữ liệu thanh toán không hợp lệ với đơn hàng.');
            }

            $orderStatus = $order->order_status instanceof OrderStatus ? $order->order_status->value : (string) $order->order_status;
            $paymentStatus = $payment->status instanceof PaymentStatus ? $payment->status->value : (string) $payment->status;

            // Idempotent replay check (no duplicate Escrow hold or double seller balance credit)
            if ($paymentStatus === 'PAID' && in_array($orderStatus, ['PAID', 'PREPARING', 'SHIPPING', 'SHIPPED', 'DELIVERED', 'COMPLETED'], true)) {
                return [
                    'order' => $order->fresh(['items', 'seller.profile', 'seller.sellerProfile', 'buyer.profile', 'payments', 'shipment', 'dispute']),
                    'payment' => $payment->fresh(),
                    'idempotent_replay' => true,
                ];
            }

            if ($orderStatus !== 'PENDING_PAYMENT' || $paymentStatus !== 'PENDING') {
                throw new InvalidStateTransitionException("Không thể xác nhận thanh toán cho đơn hàng ở trạng thái '{$orderStatus}'.");
            }

            $now = now('Asia/Ho_Chi_Minh');
            if ($order->payment_expires_at && $now->gte($order->payment_expires_at)) {
                throw new InvalidStateTransitionException('Phiên thanh toán đã hết hạn.');
            }

            // 1. Mark Payment PAID
            // Inventory for FIXED_PRICE orders is already atomically decremented once in
            // CheckoutService::executePlaceOrderTransaction() under lockForUpdate() — do not double-deduct here.
            $payment->update([
                'status' => PaymentStatus::PAID,
                'paid_at' => $now,
            ]);

            // 2. Mark Order PREPARING (paid & ready for seller fulfillment) and Escrow HELD
            $order->update([
                'order_status' => OrderStatus::PREPARING,
                'payment_status' => PaymentStatus::PAID,
                'escrow_status' => EscrowStatus::HELD,
                'paid_at' => $now,
                'preparing_at' => $now,
            ]);

            // 3. Record Immutable Append-Only Escrow HOLD Ledger Record
            $escCode = 'ESC-HOLD-' . strtoupper(Str::random(8));
            EscrowTransaction::create([
                'transaction_code' => $escCode,
                'order_id' => $order->id,
                'payment_id' => $payment->id,
                'buyer_id' => $order->buyer_id,
                'seller_id' => $order->seller_id,
                'transaction_type' => 'HOLD',
                'gross_amount' => (float) $order->total_amount,
                'item_subtotal_amount' => (float) $order->item_subtotal,
                'buyer_protection_fee_amount' => (float) $order->buyer_protection_fee,
                'seller_released_amount' => 0.00,
                'buyer_refunded_amount' => 0.00,
                'platform_fee_retained' => 0.00,
                'triggered_by_user_id' => $order->buyer_id,
                'note' => "Giữ tiền trung gian Escrow khi người mua thanh toán {$gatewayLabel} thành công.",
            ]);

            // 4. Update Seller Profile escrow_held_balance (if seller profile exists) using BCMath
            $sellerProfile = SellerProfile::where('user_id', $order->seller_id)->lockForUpdate()->first();
            if ($sellerProfile) {
                $sellerProfile->escrow_held_balance = function_exists('bcadd')
                    ? bcadd((string) $sellerProfile->escrow_held_balance, (string) $order->item_subtotal, 2)
                    : number_format((float) $sellerProfile->escrow_held_balance + (float) $order->item_subtotal, 2, '.', '');
                $sellerProfile->save();
            }

            // 5. Remove paid order products from buyer's shopping cart (if any remain)
            $buyerCart = Cart::where('user_id', $order->buyer_id)->first();
            if ($buyerCart) {
                $orderedProductIds = $order->items()->pluck('product_id')->filter()->all();
                if (! empty($orderedProductIds)) {
                    CartItem::where('cart_id', $buyerCart->id)
                        ->whereIn('product_id', $orderedProductIds)
                        ->delete();
                }
            }

            // 6. Notify Buyer & Seller
            $this->notifyBuyerPaymentSuccess($order);
            $this->notifySellerNewOrder($order, $gatewayLabel);

            return [
                'order' => $order->fresh(['items', 'seller.profile', 'seller.sellerProfile', 'buyer.profile', 'payments', 'shipment', 'dispute']),
                'payment' => $payment->fresh(),
                'idempotent_replay' => false,
            ];
        });
    }

    /**
     * Atomically confirm one or more payments belonging to the same VNPay checkout batch.
     * Updates every order to PAID / ESCROW_HELD / PREPARING, records append-only Escrow HOLD ledger entries,
     * credits each seller's escrow_held_balance, removes purchased items from the buyer's cart,
     * and enforces idempotent replays without double-crediting.
     *
     * @param  int[]  $paymentIds
     * @return array{orders: Order[], order_count: int, idempotent_replay: bool}
     *
     * @throws InvalidStateTransitionException
     * @throws EscrowLedgerIntegrityException
     */
    public function completeBatchPaymentsByGateway(array $paymentIds, string $gatewayLabel = 'VNPay'): array
    {
        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $paymentIds), static fn (int $id): bool => $id > 0)));
        if (empty($cleanIds)) {
            throw new InvalidStateTransitionException('Không tìm thấy phiên thanh toán hợp lệ.');
        }

        if (count($cleanIds) === 1) {
            $single = $this->completePaymentByGateway($cleanIds[0], $gatewayLabel);

            return [
                'orders' => [$single['order']],
                'order_count' => 1,
                'idempotent_replay' => (bool) $single['idempotent_replay'],
            ];
        }

        return DB::transaction(function () use ($cleanIds, $gatewayLabel) {
            $now = now('Asia/Ho_Chi_Minh');

            // Deterministic lock ordering by order_id ASC to avoid deadlocks across multi-shop batches
            $payments = Payment::whereIn('id', $cleanIds)
                ->orderBy('order_id')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($payments->isEmpty()) {
                throw new InvalidStateTransitionException('Không tìm thấy phiên thanh toán hợp lệ.');
            }

            $completedOrders = [];
            $allWereAlreadyPaid = true;
            $purchasedProductIdsByBuyer = [];

            foreach ($payments as $payment) {
                /** @var Order $order */
                $order = Order::where('id', $payment->order_id)->lockForUpdate()->firstOrFail();

                $orderStatus = $order->order_status instanceof OrderStatus ? $order->order_status->value : (string) $order->order_status;
                $paymentStatus = $payment->status instanceof PaymentStatus ? $payment->status->value : (string) $payment->status;

                if ($paymentStatus === 'PAID' && in_array($orderStatus, ['PAID', 'PREPARING', 'SHIPPING', 'SHIPPED', 'DELIVERED', 'COMPLETED'], true)) {
                    $completedOrders[] = $order->fresh(['items', 'seller.profile', 'seller.sellerProfile', 'buyer.profile', 'payments', 'shipment', 'dispute']);
                    continue;
                }

                $allWereAlreadyPaid = false;

                if ($orderStatus !== 'PENDING_PAYMENT' || $paymentStatus !== 'PENDING') {
                    throw new InvalidStateTransitionException("Không thể xác nhận thanh toán cho đơn hàng #{$order->order_code} ở trạng thái '{$orderStatus}'.");
                }

                if ($order->payment_expires_at && $now->gte($order->payment_expires_at)) {
                    throw new InvalidStateTransitionException("Phiên thanh toán cho đơn hàng #{$order->order_code} đã hết hạn.");
                }

                // 1. Mark Payment PAID
                $payment->update([
                    'status' => PaymentStatus::PAID,
                    'paid_at' => $now,
                ]);

                // 2. Mark Order PREPARING & Escrow HELD
                $order->update([
                    'order_status' => OrderStatus::PREPARING,
                    'payment_status' => PaymentStatus::PAID,
                    'escrow_status' => EscrowStatus::HELD,
                    'paid_at' => $now,
                    'preparing_at' => $now,
                ]);

                // 3. Record Immutable Append-Only Escrow HOLD Ledger Record
                $escCode = 'ESC-HOLD-' . strtoupper(Str::random(8));
                EscrowTransaction::create([
                    'transaction_code' => $escCode,
                    'order_id' => $order->id,
                    'payment_id' => $payment->id,
                    'buyer_id' => $order->buyer_id,
                    'seller_id' => $order->seller_id,
                    'transaction_type' => 'HOLD',
                    'gross_amount' => (float) $order->total_amount,
                    'item_subtotal_amount' => (float) $order->item_subtotal,
                    'buyer_protection_fee_amount' => (float) $order->buyer_protection_fee,
                    'seller_released_amount' => 0.00,
                    'buyer_refunded_amount' => 0.00,
                    'platform_fee_retained' => 0.00,
                    'triggered_by_user_id' => $order->buyer_id,
                    'note' => "Giữ tiền trung gian Escrow khi người mua thanh toán {$gatewayLabel} thành công.",
                ]);

                // 4. Credit Seller Profile escrow_held_balance (if seller profile exists)
                $sellerProfile = SellerProfile::where('user_id', $order->seller_id)->lockForUpdate()->first();
                if ($sellerProfile) {
                    $sellerProfile->escrow_held_balance = function_exists('bcadd')
                        ? bcadd((string) $sellerProfile->escrow_held_balance, (string) $order->item_subtotal, 2)
                        : number_format((float) $sellerProfile->escrow_held_balance + (float) $order->item_subtotal, 2, '.', '');
                    $sellerProfile->save();
                }

                // 5. Collect purchased products for buyer cart cleanup
                $orderedProductIds = $order->items()->pluck('product_id')->filter()->map(static fn ($pid): int => (int) $pid)->all();
                if (! empty($orderedProductIds)) {
                    $buyerId = (int) $order->buyer_id;
                    $purchasedProductIdsByBuyer[$buyerId] = array_merge(
                        $purchasedProductIdsByBuyer[$buyerId] ?? [],
                        $orderedProductIds
                    );
                }

                // 6. Notify Buyer & Seller
                $this->notifyBuyerPaymentSuccess($order);
                $this->notifySellerNewOrder($order, $gatewayLabel);

                $completedOrders[] = $order->fresh(['items', 'seller.profile', 'seller.sellerProfile', 'buyer.profile', 'payments', 'shipment', 'dispute']);
            }

            // 7. Remove all purchased products across all batch orders from buyer's cart
            foreach ($purchasedProductIdsByBuyer as $buyerId => $productIds) {
                $uniqueIds = array_values(array_unique($productIds));
                $buyerCart = Cart::where('user_id', $buyerId)->first();
                if ($buyerCart && ! empty($uniqueIds)) {
                    CartItem::where('cart_id', $buyerCart->id)
                        ->whereIn('product_id', $uniqueIds)
                        ->delete();
                }
            }

            return [
                'orders' => $completedOrders,
                'order_count' => count($completedOrders),
                'idempotent_replay' => $allWereAlreadyPaid,
            ];
        });
    }

    /**
     * Mark a pending payment as failed when gateway reports non-success status.
     */
    public function markPaymentFailedByGateway(int $paymentId, string $reason): void
    {
        DB::transaction(function () use ($paymentId, $reason) {
            /** @var Payment|null $payment */
            $payment = Payment::where('id', $paymentId)->lockForUpdate()->first();
            if (! $payment) {
                return;
            }

            $paymentStatus = $payment->status instanceof PaymentStatus ? $payment->status->value : (string) $payment->status;
            if ($paymentStatus !== 'PENDING') {
                return;
            }

            $payment->update([
                'status' => PaymentStatus::FAILED,
                'failure_reason' => Str::limit(trim($reason), 250),
            ]);
        });
    }

    /**
     * Atomically cancel all unpaid draft orders linked to a cancelled/failed VNPay payment batch
     * (e.g. vnp_ResponseCode !== '00', including code '24').
     *
     * Inside a single DB::transaction() with deterministic row-locking:
     * 1. Skips any already-PAID order (payment_status === 'PAID') and any already-cancelled order (idempotent).
     * 2. Marks PENDING payments FAILED and transitions unpaid draft orders to CANCELLED with cancel_reason.
     * 3. For FIXED_PRICE orders: restores product stock/available_quantity, reopens ProductStatus::APPROVED
     *    so products reappear on the Home page, and ensures items exist in buyer's cart_items.
     * 4. For AUCTION orders (auction_id != null): keeps winner_id and original 12-hour payment_deadline
     *    untouched (never revokes winning right or resets auction_ends_at) and restores item into cart_items.
     *
     * @param  int[]  $paymentIds
     * @return int[] Cancelled order IDs
     */
    public function cancelBatchUnpaidOrdersByGateway(
        array $paymentIds,
        string $orderCancelReason = 'Người mua hủy thanh toán VNPay',
        ?string $paymentFailureReason = null
    ): array {
        $cleanPaymentIds = array_values(array_unique(array_filter(
            array_map('intval', $paymentIds),
            static fn (int $id): bool => $id > 0
        )));

        if (empty($cleanPaymentIds)) {
            return [];
        }

        return DB::transaction(function () use ($cleanPaymentIds, $orderCancelReason, $paymentFailureReason): array {
            $now = now(AuctionLifecycleService::AUCTION_TIMEZONE);
            $cleanCancelReason = trim($orderCancelReason) !== ''
                ? Str::limit(trim($orderCancelReason), 250)
                : 'Người mua hủy thanh toán VNPay';
            $cleanPaymentReason = Str::limit(
                trim((string) ($paymentFailureReason ?? '')) !== ''
                    ? trim((string) $paymentFailureReason)
                    : $cleanCancelReason,
                250
            );

            // Deterministic lock hierarchy matching completeBatchPaymentsByGateway:
            // Payment (order_id ASC, id ASC) -> Order (id ASC) -> Product / Auction (id ASC)
            $payments = Payment::whereIn('id', $cleanPaymentIds)
                ->orderBy('order_id')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($payments->isEmpty()) {
                return [];
            }

            $orderIds = $payments->pluck('order_id')
                ->filter()
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->values()
                ->all();
            sort($orderIds, SORT_NUMERIC);

            if (empty($orderIds)) {
                return [];
            }

            $orders = Order::whereIn('id', $orderIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $cancelledOrderIds = [];
            $cancelledOrders = [];
            $fixedPriceRestoreQtyByProduct = [];
            $fixedPriceCartCleanupByBuyer = [];
            $cartRestoreEntries = [];
            $auctionOrdersToReopen = [];

            foreach ($orders as $order) {
                $orderPaymentStatus = $order->payment_status instanceof PaymentStatus
                    ? $order->payment_status->value
                    : (string) $order->payment_status;
                $orderStatus = $order->order_status instanceof OrderStatus
                    ? $order->order_status->value
                    : (string) $order->order_status;

                // Only roll back unpaid orders; never cancel or modify an already PAID order
                if ($orderPaymentStatus === PaymentStatus::PAID->value) {
                    continue;
                }

                // Mark any still-PENDING payments for this unpaid order as FAILED
                Payment::where('order_id', $order->id)
                    ->where('status', PaymentStatus::PENDING)
                    ->lockForUpdate()
                    ->update([
                        'status' => PaymentStatus::FAILED,
                        'failure_reason' => $cleanPaymentReason,
                    ]);

                // Strict idempotency guard: only cancel & restore stock when transitioning out of PENDING_PAYMENT
                if ($orderStatus !== OrderStatus::PENDING_PAYMENT->value) {
                    continue;
                }

                // 1. Cancel draft order with exact reason in Asia/Ho_Chi_Minh timezone
                $order->update([
                    'order_status' => OrderStatus::CANCELLED,
                    'payment_status' => PaymentStatus::FAILED,
                    'cancelled_by_role' => 'BUYER',
                    'cancel_reason' => $cleanCancelReason,
                    'cancelled_at' => $now,
                ]);

                $cancelledOrderIds[] = (int) $order->id;
                $cancelledOrders[] = $order;

                $isAuctionOrder = ($order->auction_id !== null || strtoupper((string) $order->order_source) === 'AUCTION');

                if ($isAuctionOrder && $order->auction_id !== null) {
                    $auctionOrdersToReopen[] = $order;
                } else {
                    $items = OrderItem::where('order_id', $order->id)->get();
                    foreach ($items as $item) {
                        $pid = (int) $item->product_id;
                        if ($pid <= 0) {
                            continue;
                        }
                        $qty = max(1, (int) $item->quantity);
                        $fixedPriceRestoreQtyByProduct[$pid] = ($fixedPriceRestoreQtyByProduct[$pid] ?? 0) + $qty;
                        $buyerId = (int) $order->buyer_id;
                        $fixedPriceCartCleanupByBuyer[$buyerId][] = $pid;
                    }
                }
            }

            // 2. Restore stock & reopen ProductStatus::APPROVED for FIXED_PRICE products (sorted by ID ASC)
            if (! empty($fixedPriceRestoreQtyByProduct)) {
                $productIdsToRestore = array_keys($fixedPriceRestoreQtyByProduct);
                sort($productIdsToRestore, SORT_NUMERIC);

                $lockedProducts = Product::whereIn('id', $productIdsToRestore)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                foreach ($productIdsToRestore as $pid) {
                    /** @var Product|null $product */
                    $product = $lockedProducts->get($pid);
                    if (! $product) {
                        continue;
                    }

                    $product->restoreStock($fixedPriceRestoreQtyByProduct[$pid]);
                }
            }

            // 3. Reopen won auctions without revoking winner right or resetting original 12-hour payment_deadline
            if (! empty($auctionOrdersToReopen)) {
                $auctionIds = array_values(array_unique(array_map(
                    static fn (Order $o): int => (int) $o->auction_id,
                    $auctionOrdersToReopen
                )));
                sort($auctionIds, SORT_NUMERIC);

                $lockedAuctions = Auction::whereIn('id', $auctionIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                foreach ($auctionOrdersToReopen as $auctionOrder) {
                    /** @var Auction|null $auction */
                    $auction = $lockedAuctions->get((int) $auctionOrder->auction_id);
                    if (! $auction) {
                        continue;
                    }

                    // Keep auction in ENDED awaiting-payment state with winner_id and original auction_ends_at intact
                    $auctionStatus = $auction->status instanceof AuctionStatus
                        ? $auction->status->value
                        : (string) $auction->status;
                    if (in_array($auctionStatus, [AuctionStatus::ENDED->value, AuctionStatus::COMPLETED->value], true)) {
                        $auction->status = AuctionStatus::ENDED;
                        $auction->winner_id = $auction->winner_id ?? $auctionOrder->buyer_id;
                        $auction->save();
                    }

                    // Keep won auction product reserved for the winner until the original 12-hour deadline expires
                    $auctionProduct = Product::where('id', $auction->product_id)
                        ->lockForUpdate()
                        ->first();
                    if ($auctionProduct && ($auctionProduct->status !== ProductStatus::SOLD || (int) $auctionProduct->available_quantity !== 0)) {
                        $auctionProduct->update([
                            'status' => ProductStatus::SOLD,
                            'available_quantity' => 0,
                        ]);
                    }

                    $cartRestoreEntries[] = [
                        'buyer_id' => (int) $auctionOrder->buyer_id,
                        'product_id' => (int) $auction->product_id,
                        'seller_id' => (int) $auction->seller_id,
                        'quantity' => 1,
                        'is_auction' => true,
                    ];
                }
            }

            // 4a. Purge leftover CartItem rows for cancelled FIXED_PRICE orders so $existingQuantity stays accurate
            foreach ($fixedPriceCartCleanupByBuyer as $buyerId => $cleanupProductIds) {
                $uniqueCleanupIds = array_values(array_unique($cleanupProductIds));
                $buyerCart = Cart::where('user_id', $buyerId)->first();
                if ($buyerCart && ! empty($uniqueCleanupIds)) {
                    CartItem::where('cart_id', $buyerCart->id)
                        ->whereIn('product_id', $uniqueCleanupIds)
                        ->delete();
                }
            }

            // 4b. Keep unexpired won auction items present in buyer's cart_items
            if (! empty($cartRestoreEntries)) {
                $cartsByBuyerId = [];
                foreach ($cartRestoreEntries as $entry) {
                    $buyerId = $entry['buyer_id'];
                    if (! isset($cartsByBuyerId[$buyerId])) {
                        $cartsByBuyerId[$buyerId] = Cart::firstOrCreate(['user_id' => $buyerId]);
                    }
                    $cart = $cartsByBuyerId[$buyerId];

                    $existingCartItem = CartItem::where('cart_id', $cart->id)
                        ->where('product_id', $entry['product_id'])
                        ->first();

                    if ($existingCartItem) {
                        if ($entry['is_auction']) {
                            $existingCartItem->update([
                                'quantity' => 1,
                                'is_selected' => true,
                            ]);
                        }
                    } else {
                        CartItem::create([
                            'cart_id' => $cart->id,
                            'product_id' => $entry['product_id'],
                            'seller_id' => $entry['seller_id'],
                            'quantity' => $entry['is_auction'] ? 1 : max(1, (int) $entry['quantity']),
                            'is_selected' => true,
                        ]);
                    }
                }
            }

            // 5. Prune older duplicate CANCELLED orders for the same buyer_id + product_id, keeping only the latest
            if (! empty($cancelledOrders)) {
                $cancellationService = app(OrderCancellationService::class);
                foreach ($cancelledOrders as $cancelledOrder) {
                    $cancellationService->pruneOlderDuplicateCancelledOrders($cancelledOrder);
                }
            }

            return $cancelledOrderIds;
        });
    }

    /**
     * Simulate QR payment failure and issue new pending payment session for retry (M-PM-02).
     *
     * @throws RolePermissionDeniedException
     * @throws InvalidStateTransitionException
     */
    public function simulateFailure(User $buyer, int $paymentId, ?string $reason = null): array
    {
        $locator = Payment::with('order:id,order_status,payment_status,payment_expires_at')
            ->select('id', 'order_id', 'payer_id')
            ->findOrFail($paymentId);

        if ($locator->payer_id !== $buyer->id && ! $buyer->isInternalStaff()) {
            throw new RolePermissionDeniedException('Bạn không phải người thực hiện thanh toán cho đơn hàng này.');
        }

        if ($locator->order && $this->isOrderOverdueForExpiration($locator->order)) {
            $this->orderExpirationService->expireOrderIfOverdue($locator->order_id);
            throw new InvalidStateTransitionException('Phiên thanh toán đã hết hạn. Đơn hàng đã tự động bị hủy.');
        }

        return DB::transaction(function () use ($buyer, $paymentId, $locator, $reason) {
            // Lock Hierarchy: Order -> Payment
            /** @var Order $order */
            $order = Order::where('id', $locator->order_id)->lockForUpdate()->firstOrFail();

            /** @var Payment $payment */
            $payment = Payment::where('id', $paymentId)->lockForUpdate()->firstOrFail();

            if ((int) $payment->order_id !== (int) $order->id) {
                throw new InvalidStateTransitionException('Dữ liệu thanh toán không hợp lệ với đơn hàng.');
            }

            if ($payment->payer_id !== $buyer->id && ! $buyer->isInternalStaff()) {
                throw new RolePermissionDeniedException('Bạn không phải người thực hiện thanh toán cho đơn hàng này.');
            }

            $orderPaymentStatus = $order->payment_status instanceof PaymentStatus ? $order->payment_status->value : (string) $order->payment_status;
            if ($orderPaymentStatus === 'PAID') {
                throw new InvalidStateTransitionException('Đơn hàng đã được thanh toán thành công, không thể giả lập thất bại.');
            }

            $orderStatus = $order->order_status instanceof OrderStatus ? $order->order_status->value : (string) $order->order_status;
            if ($orderStatus === 'CANCELLED') {
                throw new InvalidStateTransitionException('Đơn hàng đã bị hủy, không thể tiếp tục thanh toán.');
            }

            // 1. Mark current payment FAILED
            $cleanReason = trim($reason ?? '') ?: 'Người dùng giả lập thanh toán QR thất bại.';
            $payment->update([
                'status' => PaymentStatus::FAILED,
                'failure_reason' => $cleanReason,
            ]);

            // 2. Automatically generate new PENDING payment session for retry
            $newPaymentRef = 'PAY-2026-' . strtoupper(Str::random(8));
            $qrPayload = "IZITHRIFT_QR|{$order->order_code}|{$order->total_amount}";

            $newPayment = Payment::create([
                'payment_reference' => $newPaymentRef,
                'order_id' => $order->id,
                'payer_id' => $order->buyer_id,
                'amount' => (float) $order->total_amount,
                'qr_payload' => $qrPayload,
                'status' => PaymentStatus::PENDING,
                'expires_at' => $order->payment_expires_at,
            ]);

            return [
                'failed_payment' => $payment->fresh(),
                'new_payment' => $newPayment,
                'order' => $order->fresh(['items', 'seller.profile', 'seller.sellerProfile', 'buyer.profile', 'payments', 'shipment', 'dispute']),
            ];
        });
    }

    protected function notifyBuyerPaymentSuccess(Order $order): void
    {
        $isAuctionOrder = strtoupper((string) $order->order_source) === 'AUCTION';

        Notification::create([
            'user_id' => $order->buyer_id,
            'type' => $isAuctionOrder ? 'AUCTION_PAYMENT_SUCCESS' : 'ORDER_PAYMENT_SUCCESS',
            'title' => $isAuctionOrder ? 'Thanh toán đấu giá thành công' : 'Thanh toán đơn hàng thành công',
            'body' => $isAuctionOrder
                ? "Thanh toán thành công đơn đấu giá {$order->order_code}. Shop sẽ sớm gửi hàng cho bạn."
                : "Thanh toán thành công đơn hàng {$order->order_code}. Shop sẽ sớm gửi hàng cho bạn.",
            'target_type' => 'order',
            'target_id' => $order->id,
            'deep_link_route' => "/buyer/orders/{$order->id}",
            'is_read' => false,
        ]);
    }

    protected function notifySellerNewOrder(Order $order, string $paymentChannel): void
    {
        Notification::create([
            'user_id' => $order->seller_id,
            'type' => 'SELLER_NEW_ORDER',
            'title' => 'Đơn hàng mới đã được thanh toán',
            'body' => "Đơn hàng #{$order->order_code} đã thanh toán thành công qua {$paymentChannel}. Vui lòng chuẩn bị hàng để bàn giao vận chuyển.",
            'target_type' => 'order',
            'target_id' => $order->id,
            'deep_link_route' => "/seller/orders/{$order->id}",
            'data' => [
                'order_id' => (int) $order->id,
                'order_code' => (string) $order->order_code,
                'status' => OrderStatus::PREPARING->value,
                'role' => 'seller',
            ],
            'is_read' => false,
        ]);
    }

    protected function isOrderOverdueForExpiration(Order $order): bool
    {
        $orderStatus = $order->order_status instanceof OrderStatus
            ? $order->order_status->value
            : (string) $order->order_status;
        $paymentStatus = $order->payment_status instanceof PaymentStatus
            ? $order->payment_status->value
            : (string) $order->payment_status;

        return $orderStatus === 'PENDING_PAYMENT'
            && $paymentStatus === 'UNPAID'
            && $order->payment_expires_at !== null
            && now('Asia/Ho_Chi_Minh')->gte($order->payment_expires_at);
    }
}
