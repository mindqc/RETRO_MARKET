<?php

namespace App\Services\Order;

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
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OrderCancellationService
{
    public const REFUND_MESSAGE_24H = 'Số tiền sẽ được hoàn về tài khoản quý khách trong vòng 24h tới.';
    /**
     * Buyer initiates cancellation or cancellation request based on 3-tier rules (DEC-06 / DEC-07 / M-OR-04 / P9-03).
     *
     * @throws RolePermissionDeniedException
     * @throws InvalidStateTransitionException
     * @throws EscrowLedgerIntegrityException
     */
    public function buyerCancelOrRequest(User $buyer, Order $order, string $reason): Order
    {
        return DB::transaction(function () use ($buyer, $order, $reason) {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::where('id', $order->id)->lockForUpdate()->firstOrFail();

            if ((int) $lockedOrder->buyer_id !== (int) $buyer->id) {
                throw new RolePermissionDeniedException('Bạn không có quyền thao tác trên đơn hàng này.');
            }

            $status = $lockedOrder->order_status instanceof OrderStatus
                ? $lockedOrder->order_status->value
                : (string) $lockedOrder->order_status;
            $paymentStatus = $lockedOrder->payment_status instanceof PaymentStatus
                ? $lockedOrder->payment_status->value
                : (string) $lockedOrder->payment_status;
            $escrowStatus = $lockedOrder->escrow_status instanceof EscrowStatus
                ? $lockedOrder->escrow_status->value
                : (string) $lockedOrder->escrow_status;

            // Strict idempotency guard: never cancel or restore stock twice if already CANCELLED/REFUNDED/REFUND_PENDING
            if (in_array($status, ['CANCELLED', 'REFUNDED', 'REFUND_PENDING'], true)) {
                throw new InvalidStateTransitionException('Đơn hàng này đã được hủy hoặc đang chờ hoàn tiền trước đó.');
            }

            $now = now(AuctionLifecycleService::AUCTION_TIMEZONE);
            $cleanReason = trim($reason);
            $isAuctionOrder = ($lockedOrder->auction_id !== null || $lockedOrder->order_source === 'AUCTION');
            $isPaidOrEscrowHeld = ($status === 'PAID' || $paymentStatus === 'PAID' || $escrowStatus === 'HELD');

            // Tier 1 & 2 (Pre-preparing): Direct cancellation for PAID / ESCROW_HELD (both fixed-price and auction)
            if ($isPaidOrEscrowHeld && in_array($status, ['PAID', 'CONFIRMED', 'PENDING_PAYMENT'], true)) {
                // Strict lock hierarchy: Product (sorted ASC) -> SellerProfile
                if (! $isAuctionOrder) {
                    $this->restoreFixedPriceStock($lockedOrder, $status);
                }

                $sellerProfile = SellerProfile::where('user_id', $lockedOrder->seller_id)->lockForUpdate()->first();
                if (! $sellerProfile) {
                    throw new EscrowLedgerIntegrityException('Không tìm thấy hồ sơ người bán để hoàn tiền ký quỹ.');
                }

                $held = (string) $sellerProfile->escrow_held_balance;
                $subtotal = (string) $lockedOrder->item_subtotal;
                if (bccomp($held, $subtotal, 2) < 0) {
                    throw new EscrowLedgerIntegrityException("Số dư ký quỹ không đủ để hoàn tiền (số dư hiện tại: {$held}, yêu cầu: {$subtotal}).");
                }

                $sellerProfile->escrow_held_balance = bcsub($held, $subtotal, 2);
                $sellerProfile->save();

                $lockedOrder->update([
                    'order_status' => OrderStatus::REFUND_PENDING,
                    'payment_status' => PaymentStatus::REFUND_PENDING,
                    'escrow_status' => EscrowStatus::REFUND_PENDING,
                    'cancelled_by_role' => 'BUYER',
                    'cancel_reason' => $cleanReason,
                    'cancelled_at' => $now,
                ]);

                // Record append-only 100% FULL_REFUND Escrow Ledger entry (DEC-07 / chk_escrow_accounting_balance)
                $lastPayment = Payment::where('order_id', $lockedOrder->id)
                    ->where('status', PaymentStatus::PAID)
                    ->latest('id')
                    ->first();

                $escCode = 'ESC-REF-' . strtoupper(Str::random(8));
                EscrowTransaction::create([
                    'transaction_code' => $escCode,
                    'order_id' => $lockedOrder->id,
                    'payment_id' => $lastPayment?->id,
                    'buyer_id' => $buyer->id,
                    'seller_id' => $lockedOrder->seller_id,
                    'transaction_type' => 'FULL_REFUND',
                    'gross_amount' => (float) $lockedOrder->total_amount,
                    'item_subtotal_amount' => (float) $lockedOrder->item_subtotal,
                    'buyer_protection_fee_amount' => (float) $lockedOrder->buyer_protection_fee,
                    'seller_released_amount' => 0.00,
                    'buyer_refunded_amount' => (float) $lockedOrder->total_amount,
                    'platform_fee_retained' => 0.00,
                    'triggered_by_user_id' => $buyer->id,
                    'note' => 'Khởi tạo hoàn tiền 100% (REFUND_PENDING) do người mua hủy đơn đã thanh toán.',
                ]);

                $reopenMeta = ['reopened' => false, 'payment_deadline' => null];
                if ($isAuctionOrder) {
                    $reopenMeta = $this->reopenOrExpireAuctionAfterCancel($lockedOrder, $buyer, $now);
                }

                // Notify Seller
                Notification::create([
                    'user_id' => $lockedOrder->seller_id,
                    'type' => 'ORDER_CANCELLED',
                    'title' => 'Đơn hàng đã bị hủy bởi người mua',
                    'body' => "Đơn hàng #{$lockedOrder->order_code} đã bị hủy bởi người mua trước khi đóng gói. Hệ thống đã chuyển sang chờ hoàn tiền.",
                    'target_type' => 'orders',
                    'target_id' => $lockedOrder->id,
                    'deep_link_route' => "/seller/orders/{$lockedOrder->id}",
                    'is_read' => false,
                ]);

                // Notify Buyer about 24h refund
                Notification::create([
                    'user_id' => $buyer->id,
                    'type' => 'ORDER_REFUND_PENDING',
                    'title' => 'Đã ghi nhận yêu cầu hoàn tiền',
                    'body' => "Đơn hàng #{$lockedOrder->order_code} đã được hủy. " . self::REFUND_MESSAGE_24H,
                    'target_type' => 'orders',
                    'target_id' => $lockedOrder->id,
                    'deep_link_route' => "/buyer/orders/{$lockedOrder->id}",
                    'is_read' => false,
                ]);

                $freshOrder = $lockedOrder->fresh(['items', 'seller.sellerProfile', 'payments']);
                $freshOrder->setAttribute('refund_initiated', true);
                $freshOrder->setAttribute('refund_message', self::REFUND_MESSAGE_24H);
                $freshOrder->setAttribute('reopened_in_cart', $reopenMeta['reopened']);
                $freshOrder->setAttribute('original_payment_deadline', $reopenMeta['payment_deadline']);

                return $freshOrder;
            }

            // Tier 1 (Unpaid): PENDING_PAYMENT or COD CONFIRMED -> Immediate cancellation without refund
            if (in_array($status, ['PENDING_PAYMENT', 'CONFIRMED'], true)) {
                if ($isAuctionOrder) {
                    $originalDeadline = $this->resolveOriginalAuctionDeadline($lockedOrder);

                    // If still before original 12h payment_deadline, reopen waiting-for-payment state
                    // so the won product reappears in Cart with its original payment_deadline (no reset).
                    if ($originalDeadline !== null && $now->lt($originalDeadline)) {
                        $lockedOrder->update([
                            'order_status' => OrderStatus::CANCELLED,
                            'payment_status' => $status === 'CONFIRMED' ? PaymentStatus::UNPAID : PaymentStatus::EXPIRED,
                            'cancelled_by_role' => 'BUYER',
                            'cancel_reason' => $cleanReason ?: 'Người mua hủy đơn đấu giá trước hạn thanh toán 12 giờ.',
                            'cancelled_at' => $now,
                        ]);

                        Payment::where('order_id', $lockedOrder->id)
                            ->where('status', PaymentStatus::PENDING)
                            ->lockForUpdate()
                            ->update(['status' => PaymentStatus::EXPIRED]);

                        $reopenMeta = $this->reopenOrExpireAuctionAfterCancel($lockedOrder, $buyer, $now);

                        $this->pruneOlderDuplicateCancelledOrders($lockedOrder);

                        $freshOrder = $lockedOrder->fresh(['items', 'seller.sellerProfile', 'payments']);
                        $freshOrder->setAttribute('refund_initiated', false);
                        $freshOrder->setAttribute('refund_message', null);
                        $freshOrder->setAttribute('reopened_in_cart', $reopenMeta['reopened']);
                        $freshOrder->setAttribute('original_payment_deadline', $reopenMeta['payment_deadline']);

                        return $freshOrder;
                    }

                    // Past original payment deadline: default the winner
                    $defaultedOrder = OrderExpirationService::processAuctionWinnerDefault(
                        $lockedOrder,
                        'BUYER',
                        $cleanReason ?: 'Người mua tự nguyện hủy đơn hàng đấu giá quá hạn thanh toán.'
                    );
                    $defaultedOrder->setAttribute('refund_initiated', false);
                    $defaultedOrder->setAttribute('refund_message', null);
                    $defaultedOrder->setAttribute('reopened_in_cart', false);

                    return $defaultedOrder;
                }

                $lockedOrder->update([
                    'order_status' => OrderStatus::CANCELLED,
                    'payment_status' => $status === 'CONFIRMED' ? PaymentStatus::UNPAID : PaymentStatus::EXPIRED,
                    'cancelled_by_role' => 'BUYER',
                    'cancel_reason' => $cleanReason,
                    'cancelled_at' => $now,
                ]);

                // Expire pending payments with row lock
                Payment::where('order_id', $lockedOrder->id)
                    ->where('status', PaymentStatus::PENDING)
                    ->lockForUpdate()
                    ->update(['status' => PaymentStatus::EXPIRED]);

                // Restore stock once for FIXED_PRICE products (guarded by prior non-CANCELLED status)
                $this->restoreFixedPriceStock($lockedOrder, $status);

                $this->pruneOlderDuplicateCancelledOrders($lockedOrder);

                $freshOrder = $lockedOrder->fresh(['items', 'seller.sellerProfile', 'payments']);
                $freshOrder->setAttribute('refund_initiated', false);
                $freshOrder->setAttribute('refund_message', null);
                $freshOrder->setAttribute('reopened_in_cart', false);

                return $freshOrder;
            }

            // Tier 3: PREPARING -> Requires seller approval (DEC-06)
            if ($status === 'PREPARING') {
                if ($isAuctionOrder) {
                    throw new InvalidStateTransitionException('Không thể yêu cầu hủy đơn hàng đấu giá ở trạng thái đang chuẩn bị hàng.');
                }

                if ($lockedOrder->cancellation_requested) {
                    throw new InvalidStateTransitionException('Đơn hàng đã có yêu cầu hủy đang chờ người bán xử lý.');
                }

                $lockedOrder->update([
                    'cancellation_requested' => true,
                    'cancellation_request_reason' => $cleanReason,
                ]);

                // Notify Seller about cancellation request
                Notification::create([
                    'user_id' => $lockedOrder->seller_id,
                    'type' => 'ORDER_CANCEL_REQUESTED',
                    'title' => 'Người mua yêu cầu hủy đơn hàng',
                    'body' => "Người mua yêu cầu hủy đơn #{$lockedOrder->order_code} với lý do: {$cleanReason}. Vui lòng phản hồi yêu cầu.",
                    'target_type' => 'orders',
                    'target_id' => $lockedOrder->id,
                    'deep_link_route' => "/seller/orders/{$lockedOrder->id}",
                    'is_read' => false,
                ]);

                $freshOrder = $lockedOrder->fresh(['items', 'seller.sellerProfile', 'payments']);
                $freshOrder->setAttribute('refund_initiated', false);
                $freshOrder->setAttribute('refund_message', null);
                $freshOrder->setAttribute('reopened_in_cart', false);

                return $freshOrder;
            }

            // Other statuses: SHIPPED, DELIVERED, COMPLETED, CANCELLED, REFUNDED -> Cannot cancel
            throw new InvalidStateTransitionException('Không thể hủy đơn hàng khi đơn đã được giao cho đơn vị vận chuyển hoặc đã kết thúc (BR-OR-04).');
        });
    }

    /**
     * Resolve the original 12-hour payment_deadline for an auction order in Asia/Ho_Chi_Minh timezone
     * without resetting the original auction_ends_at timestamp.
     */
    protected function resolveOriginalAuctionDeadline(Order $order, ?Auction $auction = null): ?Carbon
    {
        if ($auction === null && $order->auction_id !== null) {
            $auction = Auction::find($order->auction_id);
        }

        if ($auction !== null) {
            $baseTime = $auction->auction_ends_at ?? $auction->closed_at;
            if ($baseTime !== null) {
                return Carbon::instance($baseTime)
                    ->copy()
                    ->setTimezone(AuctionLifecycleService::AUCTION_TIMEZONE)
                    ->addHours(AuctionLifecycleService::PAYMENT_DEADLINE_HOURS);
            }
        }

        if ($order->payment_expires_at !== null) {
            return Carbon::instance($order->payment_expires_at)
                ->copy()
                ->setTimezone(AuctionLifecycleService::AUCTION_TIMEZONE);
        }

        return null;
    }

    /**
     * If now('Asia/Ho_Chi_Minh') is still before the original 12h payment_deadline, keep the auction
     * in waiting-for-payment state (ENDED) with its original auction_ends_at untouched so the item
     * automatically reappears in Cart; otherwise mark the auction as WINNER_DEFAULTED and release stock.
     *
     * @return array{reopened: bool, payment_deadline: ?string}
     */
    protected function reopenOrExpireAuctionAfterCancel(Order $lockedOrder, User $buyer, Carbon $now): array
    {
        if ($lockedOrder->auction_id === null) {
            return ['reopened' => false, 'payment_deadline' => null];
        }

        /** @var Auction|null $auction */
        $auction = Auction::where('id', $lockedOrder->auction_id)
            ->lockForUpdate()
            ->first();

        if (! $auction) {
            return ['reopened' => false, 'payment_deadline' => null];
        }

        $originalDeadline = $this->resolveOriginalAuctionDeadline($lockedOrder, $auction);

        if ($originalDeadline !== null && $now->lt($originalDeadline)) {
            // Reopen awaiting-payment state while strictly preserving original auction_ends_at (no 12h reset)
            $auction->status = AuctionStatus::ENDED;
            $auction->winner_id = $auction->winner_id ?? $buyer->id;
            $auction->save();

            // Keep product reserved for the winner until the original 12-hour deadline expires
            $product = Product::where('id', $auction->product_id)->lockForUpdate()->first();
            if ($product && ($product->status !== ProductStatus::SOLD || (int) $product->available_quantity !== 0)) {
                $product->update([
                    'status' => ProductStatus::SOLD,
                    'available_quantity' => 0,
                ]);
            }

            return [
                'reopened' => true,
                'payment_deadline' => $originalDeadline->toIso8601String(),
            ];
        }

        // Original 12-hour window already passed -> default auction and release product for relisting
        $auction->status = AuctionStatus::WINNER_DEFAULTED;
        $auction->save();

        $product = Product::where('id', $auction->product_id)->lockForUpdate()->first();
        if ($product) {
            $product->update([
                'status' => ProductStatus::APPROVED,
                'available_quantity' => 1,
            ]);
        }

        return [
            'reopened' => false,
            'payment_deadline' => $originalDeadline?->toIso8601String(),
        ];
    }

    /**
     * Buyer withdraws pending cancellation request in PREPARING status (UX-CHECK-02).
     *
     * @throws RolePermissionDeniedException
     * @throws InvalidStateTransitionException
     */
    public function buyerWithdrawCancelRequest(User $buyer, Order $order): Order
    {
        return DB::transaction(function () use ($buyer, $order) {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::where('id', $order->id)->lockForUpdate()->firstOrFail();

            if ($lockedOrder->buyer_id !== $buyer->id) {
                throw new RolePermissionDeniedException('Bạn không có quyền thao tác trên đơn hàng này.');
            }

            $status = $lockedOrder->order_status instanceof OrderStatus
                ? $lockedOrder->order_status->value
                : (string) $lockedOrder->order_status;

            if ($status !== 'PREPARING' || ! $lockedOrder->cancellation_requested) {
                throw new InvalidStateTransitionException('Không tìm thấy yêu cầu hủy đơn đang chờ xử lý để rút lại.');
            }

            $lockedOrder->update([
                'cancellation_requested' => false,
                'cancellation_request_reason' => null,
            ]);

            return $lockedOrder->fresh(['items', 'seller.sellerProfile', 'payments']);
        });
    }

    /**
     * Seller responds to buyer's cancellation request (APPROVE or REJECT) (DEC-06 / M-SL-06 / P9-03).
     *
     * @throws RolePermissionDeniedException
     * @throws InvalidStateTransitionException
     * @throws EscrowLedgerIntegrityException
     */
    public function sellerRespondCancelRequest(User $seller, Order $order, string $decision, ?string $note = null): Order
    {
        return DB::transaction(function () use ($seller, $order, $decision, $note) {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::where('id', $order->id)->lockForUpdate()->firstOrFail();

            if ($lockedOrder->seller_id !== $seller->id) {
                throw new RolePermissionDeniedException('Bạn không có quyền phản hồi yêu cầu hủy đơn này.');
            }

            $status = $lockedOrder->order_status instanceof OrderStatus
                ? $lockedOrder->order_status->value
                : (string) $lockedOrder->order_status;

            if ($status !== 'PREPARING' || ! $lockedOrder->cancellation_requested) {
                throw new InvalidStateTransitionException('Đơn hàng không có yêu cầu hủy nào đang chờ người bán phản hồi.');
            }

            $upperDecision = strtoupper($decision);

            if ($upperDecision === 'APPROVE') {
                $cancelNote = $lockedOrder->cancellation_request_reason . ($note ? " (Người bán duyệt: {$note})" : '');

                // Strict lock hierarchy: Product (sorted ASC) -> SellerProfile
                $this->restoreFixedPriceStock($lockedOrder, $status);

                $sellerProfile = SellerProfile::where('user_id', $lockedOrder->seller_id)->lockForUpdate()->first();
                if (! $sellerProfile) {
                    throw new EscrowLedgerIntegrityException('Không tìm thấy hồ sơ người bán để hoàn tiền ký quỹ.');
                }

                $held = (string) $sellerProfile->escrow_held_balance;
                $subtotal = (string) $lockedOrder->item_subtotal;
                if (bccomp($held, $subtotal, 2) < 0) {
                    throw new EscrowLedgerIntegrityException("Số dư ký quỹ không đủ để hoàn tiền (số dư hiện tại: {$held}, yêu cầu: {$subtotal}).");
                }

                $sellerProfile->escrow_held_balance = bcsub($held, $subtotal, 2);
                $sellerProfile->save();

                $lockedOrder->update([
                    'order_status' => OrderStatus::CANCELLED,
                    'payment_status' => PaymentStatus::REFUNDED,
                    'escrow_status' => EscrowStatus::REFUNDED,
                    'cancellation_requested' => false,
                    'cancelled_by_role' => 'BUYER',
                    'cancel_reason' => $cancelNote,
                    'cancelled_at' => now(),
                ]);

                // Record 100% FULL_REFUND Escrow Ledger Record (DEC-07)
                $lastPayment = Payment::where('order_id', $lockedOrder->id)
                    ->where('status', PaymentStatus::PAID)
                    ->latest('id')
                    ->first();

                $escCode = 'ESC-REF-' . strtoupper(Str::random(8));
                EscrowTransaction::create([
                    'transaction_code' => $escCode,
                    'order_id' => $lockedOrder->id,
                    'payment_id' => $lastPayment?->id,
                    'buyer_id' => $lockedOrder->buyer_id,
                    'seller_id' => $lockedOrder->seller_id,
                    'transaction_type' => 'FULL_REFUND',
                    'gross_amount' => (float) $lockedOrder->total_amount,
                    'item_subtotal_amount' => (float) $lockedOrder->item_subtotal,
                    'buyer_protection_fee_amount' => (float) $lockedOrder->buyer_protection_fee,
                    'seller_released_amount' => 0.00,
                    'buyer_refunded_amount' => (float) $lockedOrder->total_amount,
                    'platform_fee_retained' => 0.00,
                    'triggered_by_user_id' => $seller->id,
                    'note' => 'Người bán đồng ý yêu cầu hủy đơn hàng ở bước PREPARING (DEC-06 / DEC-07).',
                ]);

                // Notify Buyer
                Notification::create([
                    'user_id' => $lockedOrder->buyer_id,
                    'type' => 'ORDER_CANCEL_APPROVED',
                    'title' => 'Yêu cầu hủy đơn được chấp thuận',
                    'body' => "Người bán đã đồng ý yêu cầu hủy đơn #{$lockedOrder->order_code}. Toàn bộ số tiền đã được hoàn trả 100%.",
                    'target_type' => 'orders',
                    'target_id' => $lockedOrder->id,
                    'deep_link_route' => "/buyer/orders/{$lockedOrder->id}",
                    'is_read' => false,
                ]);

                $this->pruneOlderDuplicateCancelledOrders($lockedOrder);
            } else {
                // Decision is REJECT
                $lockedOrder->update([
                    'cancellation_requested' => false,
                ]);

                // Notify Buyer
                Notification::create([
                    'user_id' => $lockedOrder->buyer_id,
                    'type' => 'ORDER_CANCEL_REJECTED',
                    'title' => 'Yêu cầu hủy đơn bị từ chối',
                    'body' => "Người bán đã từ chối yêu cầu hủy đơn #{$lockedOrder->order_code}" . ($note ? ": {$note}" : '') . '. Đơn hàng tiếp tục được chuẩn bị đóng gói.',
                    'target_type' => 'orders',
                    'target_id' => $lockedOrder->id,
                    'deep_link_route' => "/buyer/orders/{$lockedOrder->id}",
                    'is_read' => false,
                ]);
            }

            return $lockedOrder->fresh(['items', 'seller.sellerProfile', 'payments']);
        });
    }

    /**
     * Seller directly cancels an order at PAID or PREPARING (P9-03).
     *
     * @throws RolePermissionDeniedException
     * @throws InvalidStateTransitionException
     * @throws EscrowLedgerIntegrityException
     */
    public function sellerDirectCancel(User $seller, Order $order, string $reason): Order
    {
        return DB::transaction(function () use ($seller, $order, $reason) {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::where('id', $order->id)->lockForUpdate()->firstOrFail();

            if ($lockedOrder->seller_id !== $seller->id) {
                throw new RolePermissionDeniedException('Bạn không có quyền thao tác trên đơn hàng này.');
            }

            if ($lockedOrder->order_source !== 'FIXED_PRICE') {
                throw new InvalidStateTransitionException('Không hỗ trợ người bán hủy đơn hàng đấu giá trực tiếp.');
            }

            $status = $lockedOrder->order_status instanceof OrderStatus
                ? $lockedOrder->order_status->value
                : (string) $lockedOrder->order_status;

            if (! in_array($status, ['PENDING_PAYMENT', 'PAID', 'PREPARING'], true)) {
                throw new InvalidStateTransitionException("Người bán chỉ có thể hủy đơn hàng trước khi chuyển sang Đang giao (trạng thái hiện tại: {$status}).");
            }

            // Case B check: P9-03-DEC-01 Option A
            if ($lockedOrder->cancellation_requested) {
                throw new InvalidStateTransitionException('Không thể hủy trực tiếp khi đơn hàng đang có yêu cầu hủy từ người mua.');
            }

            $cleanReason = trim($reason) !== '' ? trim($reason) : 'Người bán chủ động hủy đơn hàng.';

            // Strict lock hierarchy: Product (sorted ASC) -> SellerProfile
            $this->restoreFixedPriceStock($lockedOrder, $status);

            if ($status === 'PENDING_PAYMENT') {
                Payment::where('order_id', $lockedOrder->id)
                    ->where('status', PaymentStatus::PENDING)
                    ->lockForUpdate()
                    ->update(['status' => PaymentStatus::EXPIRED]);

                $lockedOrder->update([
                    'order_status' => OrderStatus::CANCELLED,
                    'payment_status' => PaymentStatus::EXPIRED,
                    'cancelled_by_role' => 'SELLER',
                    'cancel_reason' => $cleanReason,
                    'cancelled_at' => now(),
                ]);

                Notification::create([
                    'user_id' => $lockedOrder->buyer_id,
                    'type' => 'ORDER_CANCELLED',
                    'title' => 'Đơn hàng đã bị hủy bởi người bán',
                    'body' => "Đơn hàng #{$lockedOrder->order_code} đã bị hủy bởi người bán với lý do: {$cleanReason}.",
                    'target_type' => 'orders',
                    'target_id' => $lockedOrder->id,
                    'deep_link_route' => "/buyer/orders/{$lockedOrder->id}",
                    'is_read' => false,
                ]);

                $this->pruneOlderDuplicateCancelledOrders($lockedOrder);

                return $lockedOrder->fresh(['items', 'buyer.profile', 'seller.sellerProfile', 'shipment', 'payments']);
            }

            $sellerProfile = SellerProfile::where('user_id', $lockedOrder->seller_id)->lockForUpdate()->first();
            if (! $sellerProfile) {
                throw new EscrowLedgerIntegrityException('Không tìm thấy hồ sơ người bán để hoàn tiền ký quỹ.');
            }

            $held = (string) $sellerProfile->escrow_held_balance;
            $subtotal = (string) $lockedOrder->item_subtotal;
            if (bccomp($held, $subtotal, 2) < 0) {
                throw new EscrowLedgerIntegrityException("Số dư ký quỹ không đủ để hoàn tiền (số dư hiện tại: {$held}, yêu cầu: {$subtotal}).");
            }

            $sellerProfile->escrow_held_balance = bcsub($held, $subtotal, 2);
            $sellerProfile->save();

            $lockedOrder->update([
                'order_status' => OrderStatus::CANCELLED,
                'payment_status' => PaymentStatus::REFUNDED,
                'escrow_status' => EscrowStatus::REFUNDED,
                'cancelled_by_role' => 'SELLER',
                'cancel_reason' => $cleanReason,
                'cancelled_at' => now(),
            ]);

            // Record 100% FULL_REFUND Escrow Ledger Record (DEC-07 / P9-03)
            $lastPayment = Payment::where('order_id', $lockedOrder->id)
                ->where('status', PaymentStatus::PAID)
                ->latest('id')
                ->first();

            $escCode = 'ESC-REF-' . strtoupper(Str::random(8));
            EscrowTransaction::create([
                'transaction_code' => $escCode,
                'order_id' => $lockedOrder->id,
                'payment_id' => $lastPayment?->id,
                'buyer_id' => $lockedOrder->buyer_id,
                'seller_id' => $lockedOrder->seller_id,
                'transaction_type' => 'FULL_REFUND',
                'gross_amount' => (float) $lockedOrder->total_amount,
                'item_subtotal_amount' => (float) $lockedOrder->item_subtotal,
                'buyer_protection_fee_amount' => (float) $lockedOrder->buyer_protection_fee,
                'seller_released_amount' => 0.00,
                'buyer_refunded_amount' => (float) $lockedOrder->total_amount,
                'platform_fee_retained' => 0.00,
                'triggered_by_user_id' => $seller->id,
                'note' => 'Người bán chủ động hủy đơn hàng trực tiếp (P9-03).',
            ]);

            // Notify Buyer
            Notification::create([
                'user_id' => $lockedOrder->buyer_id,
                'type' => 'ORDER_CANCELLED',
                'title' => 'Đơn hàng đã bị hủy bởi người bán',
                'body' => "Đơn hàng #{$lockedOrder->order_code} đã bị hủy bởi người bán với lý do: {$cleanReason}. Toàn bộ số tiền đã được hoàn trả 100%.",
                'target_type' => 'orders',
                'target_id' => $lockedOrder->id,
                'deep_link_route' => "/buyer/orders/{$lockedOrder->id}",
                'is_read' => false,
            ]);

            $this->pruneOlderDuplicateCancelledOrders($lockedOrder);

            return $lockedOrder->fresh(['items', 'buyer.profile', 'seller.sellerProfile', 'shipment', 'payments']);
        });
    }

    /**
     * Delete older CANCELLED orders belonging to the same buyer_id that contain the same product_id(s),
     * keeping only the latest CANCELLED order per (buyer_id, product_id).
     *
     * Strictly preserves append-only financial ledgers (escrow_transactions, wallet_transactions),
     * PAID payments, disputes, reviews, and multi-item orders containing unrelated products.
     */
    public function pruneOlderDuplicateCancelledOrders(Order $latestCancelledOrder): int
    {
        $latestStatus = $latestCancelledOrder->order_status instanceof OrderStatus
            ? $latestCancelledOrder->order_status->value
            : (string) $latestCancelledOrder->order_status;

        if ($latestStatus !== OrderStatus::CANCELLED->value || ! $latestCancelledOrder->buyer_id) {
            return 0;
        }

        $productIds = OrderItem::where('order_id', $latestCancelledOrder->id)
            ->pluck('product_id')
            ->filter()
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        if (empty($productIds)) {
            return 0;
        }

        $candidateOrders = Order::where('buyer_id', $latestCancelledOrder->buyer_id)
            ->where('order_status', OrderStatus::CANCELLED)
            ->where('id', '!=', $latestCancelledOrder->id)
            ->whereHas('items', static function ($query) use ($productIds): void {
                $query->whereIn('product_id', $productIds);
            })
            ->orderBy('id', 'asc')
            ->lockForUpdate()
            ->get();

        if ($candidateOrders->isEmpty()) {
            return 0;
        }

        $latestCancelledTs = $latestCancelledOrder->cancelled_at?->getTimestamp();
        $deletedCount = 0;

        foreach ($candidateOrders as $oldOrder) {
            // Only prune orders that are strictly older than $latestCancelledOrder
            $oldCancelledTs = $oldOrder->cancelled_at?->getTimestamp();
            $isStrictlyOlder = false;
            if ($oldCancelledTs === null && $latestCancelledTs !== null) {
                $isStrictlyOlder = true;
            } elseif ($oldCancelledTs !== null && $latestCancelledTs !== null) {
                if ($oldCancelledTs < $latestCancelledTs) {
                    $isStrictlyOlder = true;
                } elseif ($oldCancelledTs === $latestCancelledTs && (int) $oldOrder->id < (int) $latestCancelledOrder->id) {
                    $isStrictlyOlder = true;
                }
            } elseif ((int) $oldOrder->id < (int) $latestCancelledOrder->id) {
                $isStrictlyOlder = true;
            }

            if (! $isStrictlyOlder) {
                continue;
            }

            // Never delete a multi-item order that also contains another unrelated product
            $hasUnrelatedProduct = OrderItem::where('order_id', $oldOrder->id)
                ->whereNotIn('product_id', $productIds)
                ->exists();
            if ($hasUnrelatedProduct) {
                continue;
            }

            // Preserve append-only financial ledgers, PAID payments, disputes, and reviews
            $hasProtectedRecords = EscrowTransaction::where('order_id', $oldOrder->id)->exists()
                || DB::table('wallet_transactions')->where('order_id', $oldOrder->id)->exists()
                || Payment::where('order_id', $oldOrder->id)->where('status', PaymentStatus::PAID)->exists()
                || $oldOrder->dispute()->exists()
                || $oldOrder->review()->exists();

            if ($hasProtectedRecords) {
                continue;
            }

            // Remove unpaid/failed/expired payment rows first to satisfy payments.order_id RESTRICT ON DELETE
            Payment::where('order_id', $oldOrder->id)
                ->where('status', '!=', PaymentStatus::PAID)
                ->delete();

            // Cascade deletes order_items and shipments via PostgreSQL FK ON DELETE CASCADE
            $oldOrder->delete();
            $deletedCount++;
        }

        return $deletedCount;
    }

    /**
     * Helper to restore inventory safely once when an order transitions into CANCELLED.
     * Enforces sorted ascending row-lock acquisition order on Product table and blocks double restoration.
     */
    protected function restoreFixedPriceStock(Order $order, string $previousOrderStatus): void
    {
        if ($previousOrderStatus === 'CANCELLED' || $order->order_source !== 'FIXED_PRICE') {
            return;
        }

        $items = OrderItem::where('order_id', $order->id)->get();
        if ($items->isEmpty()) {
            return;
        }

        $restoreByProduct = [];
        foreach ($items as $item) {
            $pid = (int) $item->product_id;
            $restoreByProduct[$pid] = ($restoreByProduct[$pid] ?? 0) + max(1, (int) $item->quantity);
        }

        $productIds = array_keys($restoreByProduct);
        sort($productIds, SORT_NUMERIC);

        // Lock products in strictly ascending ID order to avoid deadlocks
        $products = Product::whereIn('id', $productIds)
            ->orderBy('id', 'asc')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        foreach ($productIds as $pid) {
            /** @var Product|null $product */
            $product = $products->get($pid);
            if ($product) {
                $product->restoreStock($restoreByProduct[$pid]);
            }
        }

        // Remove any leftover CartItem rows for cancelled FIXED_PRICE orders (e.g. deferred VNPay checkout)
        if ($order->buyer_id && ! empty($productIds)) {
            $buyerCart = Cart::where('user_id', $order->buyer_id)->first();
            if ($buyerCart) {
                CartItem::where('cart_id', $buyerCart->id)
                    ->whereIn('product_id', $productIds)
                    ->delete();
            }
        }
    }
}
