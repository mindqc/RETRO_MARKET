<?php

namespace App\Services\Order;

use App\Enums\AuctionStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductStatus;
use App\Exceptions\EscrowLedgerIntegrityException;
use App\Exceptions\InvalidStateTransitionException;
use App\Models\Auction;
use App\Models\Notification;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\SellerProfile;
use App\Models\User;
use App\Services\Governance\PlatformConfigService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class OrderExpirationService
{
    /**
     * Lazily & idempotently expire a single overdue unpaid order with pessimistic row-locking.
     */
    public function expireOrderIfOverdue(int $orderId): ?Order
    {
        return DB::transaction(function () use ($orderId) {
            /** @var Order|null $order */
            $order = Order::with(['items.product', 'auction.product'])
                ->where('id', $orderId)
                ->lockForUpdate()
                ->first();

            if (! $order) {
                return null;
            }

            $orderStatus = $order->order_status instanceof OrderStatus
                ? $order->order_status->value
                : (string) $order->order_status;

            $paymentStatus = $order->payment_status instanceof PaymentStatus
                ? $order->payment_status->value
                : (string) $order->payment_status;

            $nowUtc = Carbon::now('UTC');

            if (
                $orderStatus === 'CANCELLED'
                || $orderStatus !== 'PENDING_PAYMENT'
                || $paymentStatus !== 'UNPAID'
                || ! $order->payment_expires_at
                || $order->payment_expires_at->copy()->utc()->gt($nowUtc)
            ) {
                return $order;
            }

            $windowMinutes = app(PlatformConfigService::class)->auctionWinnerPaymentDeadlineMinutes();
            $timeoutReason = "Quá hạn thanh toán {$windowMinutes} phút (BR-AU-07).";

            if ($order->order_source === 'AUCTION' && $order->auction_id !== null) {
                return self::processAuctionWinnerDefault($order, 'SYSTEM', $timeoutReason);
            }

            $order->update([
                'order_status' => OrderStatus::CANCELLED,
                'payment_status' => PaymentStatus::EXPIRED,
                'cancelled_by_role' => 'SYSTEM',
                'cancel_reason' => $timeoutReason,
                'cancelled_at' => $nowUtc,
            ]);

            Payment::where('order_id', $order->id)
                ->where('status', PaymentStatus::PENDING)
                ->lockForUpdate()
                ->update(['status' => PaymentStatus::EXPIRED]);

            $this->restoreFixedPriceStock($order, $orderStatus);

            return $order->fresh(['items', 'seller.sellerProfile', 'payments']);
        });
    }

    /**
     * Lazily expire the winning order of an auction if it is still PENDING_PAYMENT past payment_expires_at.
     */
    public function expireOverdueOrderForAuction(int $auctionId): ?Order
    {
        $pendingOrder = Order::select(['id', 'order_status', 'payment_status', 'payment_expires_at'])
            ->where('auction_id', $auctionId)
            ->first();

        if (! $pendingOrder || ! $pendingOrder->payment_expires_at) {
            return null;
        }

        $orderStatus = $pendingOrder->order_status instanceof OrderStatus
            ? $pendingOrder->order_status->value
            : (string) $pendingOrder->order_status;

        $paymentStatus = $pendingOrder->payment_status instanceof PaymentStatus
            ? $pendingOrder->payment_status->value
            : (string) $pendingOrder->payment_status;

        if (
            $orderStatus !== 'PENDING_PAYMENT'
            || $paymentStatus !== 'UNPAID'
            || $pendingOrder->payment_expires_at->copy()->utc()->gt(Carbon::now('UTC'))
        ) {
            return null;
        }

        return $this->expireOrderIfOverdue($pendingOrder->id);
    }
    /**
     * Expire overdue unpaid orders (BR-AU-07 / DEC-02 / FOR UPDATE SKIP LOCKED).
     */
    public function expireOverdueUnpaidOrders(?User $triggeredBy = null): array
    {
        $nowUtcIso = Carbon::now('UTC')->toIso8601String();
        $dueOrderIds = Order::where('order_status', OrderStatus::PENDING_PAYMENT)
            ->where('payment_status', PaymentStatus::UNPAID)
            ->where('payment_expires_at', '<=', $nowUtcIso)
            ->pluck('id')
            ->toArray();

        $expiredOrderIds = [];
        $defaultedAuctionIds = [];

        foreach ($dueOrderIds as $id) {
            DB::transaction(function () use ($id, &$expiredOrderIds, &$defaultedAuctionIds) {
                /** @var Order|null $order */
                $order = Order::with(['items.product', 'auction.product'])
                    ->where('id', $id)
                    ->lock('FOR UPDATE SKIP LOCKED')
                    ->first();

                if (! $order) {
                    return;
                }

                $orderStatus = $order->order_status instanceof OrderStatus
                    ? $order->order_status->value
                    : (string) $order->order_status;

                $paymentStatus = $order->payment_status instanceof PaymentStatus
                    ? $order->payment_status->value
                    : (string) $order->payment_status;

                $nowUtc = Carbon::now('UTC');

                if (
                    $orderStatus === 'CANCELLED'
                    || $orderStatus !== 'PENDING_PAYMENT'
                    || $paymentStatus !== 'UNPAID'
                    || ! $order->payment_expires_at
                    || $order->payment_expires_at->copy()->utc()->gt($nowUtc)
                ) {
                    return;
                }

                $windowMinutes = app(PlatformConfigService::class)->auctionWinnerPaymentDeadlineMinutes();
                $timeoutReason = "Quá hạn thanh toán {$windowMinutes} phút (BR-AU-07).";

                if ($order->order_source === 'AUCTION' && $order->auction_id !== null) {
                    self::processAuctionWinnerDefault($order, 'SYSTEM', $timeoutReason);
                    $defaultedAuctionIds[] = $order->auction_id;
                } else {
                    // 1. Mark Order as CANCELLED & EXPIRED
                    $order->update([
                        'order_status' => OrderStatus::CANCELLED,
                        'payment_status' => PaymentStatus::EXPIRED,
                        'cancelled_by_role' => 'SYSTEM',
                        'cancel_reason' => $timeoutReason,
                        'cancelled_at' => $nowUtc,
                    ]);

                    // 2. Expire pending Payment records with row lock
                    Payment::where('order_id', $order->id)
                        ->where('status', PaymentStatus::PENDING)
                        ->lockForUpdate()
                        ->update(['status' => PaymentStatus::EXPIRED]);

                    // FIXED_PRICE: Restore stock once with sorted product IDs
                    $this->restoreFixedPriceStock($order, $orderStatus);
                }

                $expiredOrderIds[] = $order->id;
            });
        }

        return [
            'expired_orders_count' => count($expiredOrderIds),
            'defaulted_auctions_count' => count($defaultedAuctionIds),
            'expired_order_ids' => $expiredOrderIds,
        ];
    }

    /**
     * Unified execution for Auction Winner Default (BR-AU-07 / DEC-02 / P9-03).
     *
     * @throws InvalidStateTransitionException
     * @throws EscrowLedgerIntegrityException
     */
    public static function processAuctionWinnerDefault(Order $lockedOrder, string $cancelledByRole = 'SYSTEM', ?string $reason = null): Order
    {
        $currentOrderStatus = $lockedOrder->order_status instanceof OrderStatus
            ? $lockedOrder->order_status->value
            : (string) $lockedOrder->order_status;

        // Defense-in-depth idempotency guard: never re-penalize or re-restore if already CANCELLED
        if ($currentOrderStatus === 'CANCELLED') {
            return $lockedOrder->fresh(['items', 'seller.sellerProfile', 'payments']);
        }

        // 1. Lock Payment: Lock pending payments and update status to EXPIRED
        Payment::where('order_id', $lockedOrder->id)
            ->where('status', PaymentStatus::PENDING)
            ->lockForUpdate()
            ->update(['status' => PaymentStatus::EXPIRED]);

        // 2. Lock Auction
        if (! $lockedOrder->auction_id) {
            throw new InvalidStateTransitionException('Đơn hàng đấu giá không có thông tin phiên đấu giá hợp lệ.');
        }

        /** @var Auction $auction */
        $auction = Auction::where('id', $lockedOrder->auction_id)
            ->lockForUpdate()
            ->firstOrFail();

        $auction->update(['status' => AuctionStatus::WINNER_DEFAULTED]);

        // 3. Validate OrderItem
        $items = OrderItem::where('order_id', $lockedOrder->id)->get();
        if ($items->isEmpty() || $items->count() > 1) {
            throw new InvalidStateTransitionException('Dữ liệu sản phẩm của đơn hàng đấu giá không hợp lệ.');
        }

        $item = $items->first();
        if ((int) $item->product_id !== (int) $auction->product_id) {
            throw new InvalidStateTransitionException('Sản phẩm trong đơn hàng không khớp với phiên đấu giá.');
        }

        // 4. Lock Product & restore for relisting (DEC-02)
        /** @var Product $product */
        $product = Product::where('id', $auction->product_id)
            ->lockForUpdate()
            ->firstOrFail();

        $prodStatusVal = $product->status instanceof ProductStatus
            ? $product->status->value
            : (string) $product->status;

        if ($prodStatusVal !== 'SOLD') {
            throw new InvalidStateTransitionException('Trạng thái sản phẩm đấu giá không hợp lệ để khôi phục.');
        }

        $product->update([
            'status' => ProductStatus::APPROVED,
            'available_quantity' => 1,
        ]);

        // 5. Lock Buyer SellerProfile & apply default count penalty
        /** @var SellerProfile|null $buyerProfile */
        $buyerProfile = SellerProfile::where('user_id', $lockedOrder->buyer_id)
            ->lockForUpdate()
            ->first();

        if (! $buyerProfile) {
            throw new EscrowLedgerIntegrityException('Không tìm thấy hồ sơ người bán/người mua để cập nhật số lần bỏ cọc.');
        }

        $buyerProfile->increment('auction_default_count');

        // 6. Update Order status
        $windowMinutes = app(PlatformConfigService::class)->auctionWinnerPaymentDeadlineMinutes();
        $defaultReason = $cancelledByRole === 'BUYER'
            ? 'Người mua tự nguyện hủy đơn hàng đấu giá chưa thanh toán.'
            : "Quá hạn thanh toán {$windowMinutes} phút (BR-AU-07).";

        $lockedOrder->update([
            'order_status' => OrderStatus::CANCELLED,
            'payment_status' => PaymentStatus::EXPIRED,
            'cancelled_by_role' => $cancelledByRole,
            'cancel_reason' => $reason ?? $defaultReason,
            'cancelled_at' => Carbon::now('UTC'),
        ]);

        // 7. Send Notifications
        $buyerBody = $cancelledByRole === 'BUYER'
            ? "Đơn hàng thắng đấu giá #{$lockedOrder->order_code} đã bị hủy do bạn tự nguyện hủy. Tài khoản của bạn đã bị ghi nhận 1 lần bỏ cọc."
            : "Đơn hàng thắng đấu giá #{$lockedOrder->order_code} đã bị hủy do quá hạn thanh toán {$windowMinutes} phút. Tài khoản của bạn đã bị ghi nhận 1 lần bỏ cọc.";

        $buyerTitle = $cancelledByRole === 'BUYER'
            ? 'Bạn đã hủy đơn hàng thắng đấu giá'
            : 'Bạn đã bỏ lỡ hạn thanh toán phiên đấu giá';

        Notification::create([
            'user_id' => $lockedOrder->buyer_id,
            'type' => 'AUCTION_WINNER_DEFAULTED',
            'title' => $buyerTitle,
            'body' => $buyerBody,
            'target_type' => 'orders',
            'target_id' => $lockedOrder->id,
            'deep_link_route' => "/buyer/orders/{$lockedOrder->id}",
            'is_read' => false,
        ]);

        Notification::create([
            'user_id' => $lockedOrder->seller_id,
            'type' => 'AUCTION_WINNER_DEFAULTED',
            'title' => 'Người thắng đấu giá không hoàn tất thanh toán',
            'body' => "Người thắng phiên đấu giá #{$auction->auction_code} đã không hoàn tất thanh toán (đơn hàng #{$lockedOrder->order_code}). Sản phẩm đã được tự động mở khóa để bạn có thể đăng lại.",
            'target_type' => 'auctions',
            'target_id' => $auction->id,
            'deep_link_route' => "/seller/products/{$auction->product_id}",
            'is_read' => false,
        ]);

        return $lockedOrder->fresh(['items', 'seller.sellerProfile', 'payments']);
    }

    /**
     * Helper to restore inventory safely once when a fixed-price order transitions into CANCELLED/EXPIRED.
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
                $restoreQty = $restoreByProduct[$pid];
                $maxQty = max((int) $product->total_quantity, (int) $product->available_quantity);
                $newQty = min($maxQty, (int) $product->available_quantity + $restoreQty);
                $prodStatusVal = $product->status instanceof ProductStatus
                    ? $product->status->value
                    : (string) $product->status;

                $newStatus = (in_array($prodStatusVal, ['SOLD', 'SOLD_OUT'], true) && $newQty > 0)
                    ? ProductStatus::APPROVED
                    : $product->status;

                $product->update([
                    'available_quantity' => $newQty,
                    'status' => $newStatus,
                ]);
            }
        }
    }
}
