<?php

namespace App\Services\Auction;

use App\Enums\AuctionStatus;
use App\Enums\DisputeStatus;
use App\Enums\EscrowStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductStatus;
use App\Exceptions\InvalidStateTransitionException;
use App\Exceptions\RolePermissionDeniedException;
use App\Models\Auction;
use App\Models\AuctionBid;
use App\Models\AuctionSession;
use App\Models\Notification;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use App\Models\UserAddress;
use App\Services\Governance\AuditLogService;
use App\Services\Governance\PlatformConfigService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class AuctionLifecycleService
{
    public function __construct(
        protected PlatformConfigService $platformConfig,
        protected AuditLogService $auditLogService
    ) {}

    /**
     * Seller closes an auction early for the leading bidder (BR-AU-05 / AF-06 / M-AC-05).
     *
     * @throws RolePermissionDeniedException
     * @throws InvalidStateTransitionException
     */
    public function closeEarlyBySeller(User $seller, int $auctionId): array
    {
        return DB::transaction(function () use ($seller, $auctionId) {
            /** @var Auction $auction */
            $auction = Auction::with(['product.primaryImage'])
                ->where('id', $auctionId)
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $auction->seller_id !== (int) $seller->id) {
                throw new RolePermissionDeniedException('Bạn không phải chủ tiệm của phiên đấu giá này.');
            }

            $status = $auction->status instanceof AuctionStatus
                ? $auction->status->value
                : (string) $auction->status;

            // Rule BR-AU-05: Must be LIVE, not expired (UTC), have bids, and highest bid >= reserve_price (or starting_price)
            $nowUtc = Carbon::now('UTC');
            $endsAtUtc = $auction->auction_ends_at?->copy()->utc();
            $isLive = ($status === 'LIVE' && $endsAtUtc !== null && $nowUtc->lt($endsAtUtc));
            $hasBids = ((int) $auction->bid_count > 0 && $auction->leading_bidder_id !== null);
            $targetFloor = (float) ($auction->reserve_price ?? $auction->starting_price);
            $reserveMet = ((float) $auction->current_highest_bid >= $targetFloor);

            if (!$isLive || !$hasBids || !$reserveMet) {
                throw new InvalidStateTransitionException(
                    'Không thể chốt phiên sớm: Phiên phải đang LIVE, có ít nhất 1 lượt đặt giá và giá hiện tại phải đạt mức giá sàn/giá khởi điểm (BR-AU-05).'
                );
            }

            $auction->closed_early_by_seller = true;
            $auction->save();

            $result = $this->finalizeAuctionWithWinner($auction, $seller);

            $this->auditLogService->record(
                $seller,
                'AUCTION_CLOSED_EARLY',
                'auctions',
                $auction->id,
                'Chủ sản phẩm chốt phiên đấu giá sớm cho người dẫn đầu hợp lệ (BR-AU-05).',
                null,
                [
                    'winner_id' => $result['auction']->winner_id,
                    'winning_price' => $result['auction']->current_highest_bid,
                    'order_id' => $result['order']->id,
                ]
            );

            return $result;
        });
    }

    /**
     * Finalize an auction when a valid winner is determined (Idempotent order & payment generation).
     */
    public function finalizeAuctionWithWinner(Auction $auction, ?User $actor = null): array
    {
        return DB::transaction(function () use ($auction) {
            /** @var Auction $lockedAuction */
            $lockedAuction = Auction::with(['product.primaryImage', 'product.images'])
                ->where('id', $auction->id)
                ->lockForUpdate()
                ->firstOrFail();

            $nowUtc = Carbon::now('UTC');

            // Idempotency: Return existing order if already generated
            $existingOrder = Order::with(['items', 'payments'])->where('auction_id', $lockedAuction->id)->first();
            if ($existingOrder) {
                $currentStatus = $lockedAuction->status instanceof AuctionStatus
                    ? $lockedAuction->status->value
                    : (string) $lockedAuction->status;

                if (in_array($currentStatus, ['LIVE', 'ACTIVE'], true)) {
                    $lockedAuction->status = AuctionStatus::ENDED;
                    $lockedAuction->winner_id = $lockedAuction->winner_id ?? $existingOrder->buyer_id;
                    $lockedAuction->closed_at = $lockedAuction->closed_at ?? $nowUtc;
                    $lockedAuction->save();
                }

                $lockedAuction->setRelation('order', $existingOrder);

                return [
                    'auction' => $lockedAuction,
                    'order' => $existingOrder,
                ];
            }

            $this->hydrateHighestBidIfMissing($lockedAuction);

            $winnerId = $lockedAuction->leading_bidder_id;
            $winningPrice = round((float) $lockedAuction->current_highest_bid, 2);

            if ($winnerId === null || (int) $winnerId === (int) $lockedAuction->seller_id || $winningPrice <= 0.0) {
                throw new InvalidStateTransitionException(
                    'Không thể chốt phiên đấu giá vì thông tin người thắng hoặc mức giá thắng không hợp lệ.'
                );
            }

            // 1. Mark Auction as ENDED
            $lockedAuction->status = AuctionStatus::ENDED;
            $lockedAuction->winner_id = $winnerId;
            $lockedAuction->closed_at = $nowUtc;
            $lockedAuction->save();

            // 2. Lock & mark Product as SOLD so no other buyer can purchase it
            $lockedProduct = Product::with(['primaryImage', 'images'])
                ->where('id', $lockedAuction->product_id)
                ->lockForUpdate()
                ->first();
            if ($lockedProduct) {
                $lockedProduct->update([
                    'status' => ProductStatus::SOLD,
                    'available_quantity' => 0,
                ]);
                $lockedAuction->setRelation('product', $lockedProduct);
            }

            // 3. Calculate Buyer Protection Fee (DEC-04)
            $feeCalc = $this->platformConfig->calculateBuyerProtectionFee($winningPrice);

            // 4. Resolve shipping address snapshot from winner's default UserAddress with safe User fallback (OQ-P6-02)
            $winnerUser = User::find($winnerId);
            $winnerAddress = UserAddress::where('user_id', $winnerId)
                ->orderByDesc('is_default')
                ->orderByDesc('id')
                ->first();

            $fallbackName = trim((string) ($winnerUser?->display_name ?? ''));
            if ($fallbackName === '') {
                $fallbackName = 'Người thắng đấu giá';
            }

            $fallbackPhone = trim((string) ($winnerUser?->phone ?? ''));
            if ($fallbackPhone === '') {
                $fallbackPhone = '0900000000';
            }

            if ($winnerAddress) {
                $recipientName = trim((string) ($winnerAddress->recipient_name ?? ''));
                $recipientPhone = trim((string) ($winnerAddress->recipient_phone ?? ''));
                $provinceCity = trim((string) ($winnerAddress->province_city ?? ''));
                $districtWard = trim((string) ($winnerAddress->district_ward ?? ''));
                $streetAddress = trim((string) ($winnerAddress->street_address ?? ''));

                $resolvedPhone = $recipientPhone !== '' ? $recipientPhone : $fallbackPhone;
                $addressSnapshot = [
                    'recipient_name' => $recipientName !== '' ? $recipientName : $fallbackName,
                    'phone' => $resolvedPhone,
                    'recipient_phone' => $resolvedPhone,
                    'province_city' => $provinceCity !== '' ? $provinceCity : 'Chưa cập nhật',
                    'district_ward' => $districtWard !== '' ? $districtWard : 'Chưa cập nhật',
                    'street_address' => $streetAddress !== '' ? $streetAddress : 'Địa chỉ sẽ được cập nhật khi thanh toán',
                ];
            } else {
                $addressSnapshot = [
                    'recipient_name' => $fallbackName,
                    'phone' => $fallbackPhone,
                    'recipient_phone' => $fallbackPhone,
                    'province_city' => 'Chưa cập nhật',
                    'district_ward' => 'Chưa cập nhật',
                    'street_address' => 'Địa chỉ sẽ được cập nhật khi thanh toán',
                ];
            }

            // 5. Calculate payment deadline in exact UTC seconds (BR-AU-07: demo 300s / prod 1800s)
            $paymentExpiresAt = $nowUtc->copy()->addSeconds($this->platformConfig->auctionWinnerPaymentWindowSeconds());

            // 6-8. Create Order, OrderItem snapshot, and Payment with detailed error logging on failure
            try {
                $order = Order::create([
                    'order_code' => 'ORD-AUC-' . strtoupper(Str::random(10)),
                    'buyer_id' => $winnerId,
                    'seller_id' => $lockedAuction->seller_id,
                    'order_source' => 'AUCTION',
                    'auction_id' => $lockedAuction->id,
                    'item_subtotal' => $feeCalc['item_subtotal'],
                    'shipping_fee' => $feeCalc['shipping_fee'],
                    'protection_fee_rate_applied' => $feeCalc['protection_fee_rate'],
                    'protection_fixed_fee_applied' => $feeCalc['protection_fixed_fee'],
                    'buyer_protection_fee' => $feeCalc['buyer_protection_fee'],
                    'total_amount' => $feeCalc['total_amount'],
                    'seller_net_amount' => $feeCalc['seller_net_amount'],
                    'shipping_address_snapshot' => $addressSnapshot,
                    'order_status' => OrderStatus::PENDING_PAYMENT,
                    'payment_status' => PaymentStatus::UNPAID,
                    'escrow_status' => EscrowStatus::NONE,
                    'dispute_status' => DisputeStatus::NONE,
                    'cancellation_requested' => false,
                    'payment_expires_at' => $paymentExpiresAt,
                ]);

                // 7. Create OrderItem snapshot populating all NOT NULL columns safely within column lengths
                $product = $lockedProduct ?? $lockedAuction->product;
                $conditionVal = $product?->condition instanceof \BackedEnum
                    ? $product->condition->value
                    : trim((string) ($product?->condition ?? ''));
                if ($conditionVal === '') {
                    $conditionVal = 'GOOD';
                }

                $productCodeSnapshot = trim((string) ($product?->product_code ?? ''));
                if ($productCodeSnapshot === '') {
                    $productCodeSnapshot = 'PRD-AUC-' . $lockedAuction->product_id;
                }

                $productTitleSnapshot = trim((string) ($product?->title ?? ''));
                if ($productTitleSnapshot === '') {
                    $productTitleSnapshot = 'Sản phẩm thắng đấu giá';
                }

                $defectInfoSnapshot = trim((string) ($product?->defect_info ?? ''));
                if ($defectInfoSnapshot === '') {
                    $defectInfoSnapshot = 'Không có lỗi';
                }

                $primaryImageUrl = trim((string) (
                    $product?->primaryImage?->image_url
                    ?? $product?->images?->first()?->image_url
                    ?? ''
                ));
                if ($primaryImageUrl === '') {
                    $primaryImageUrl = 'https://izithrift.local/storage/placeholder.jpg';
                }

                OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $lockedAuction->product_id,
                    'product_code_snapshot' => Str::limit($productCodeSnapshot, 30, ''),
                    'product_title_snapshot' => Str::limit($productTitleSnapshot, 150, ''),
                    'unit_price_snapshot' => $feeCalc['item_subtotal'],
                    'quantity' => 1,
                    'line_total' => $feeCalc['item_subtotal'],
                    'condition_snapshot' => Str::limit($conditionVal, 25, ''),
                    'defect_info_snapshot' => $defectInfoSnapshot,
                    'primary_image_snapshot' => Str::limit($primaryImageUrl, 500, ''),
                ]);

                // 8. Create mock Payment record
                Payment::create([
                    'payment_reference' => 'REF-AUC-' . strtoupper(Str::random(12)),
                    'order_id' => $order->id,
                    'payer_id' => $winnerId,
                    'amount' => $order->total_amount,
                    'qr_payload' => 'vietqr://' . $order->order_code,
                    'status' => PaymentStatus::PENDING,
                    'expires_at' => $paymentExpiresAt,
                ]);
            } catch (\Throwable $e) {
                Log::error('Auction settlement failed while creating winning order.', [
                    'auction_id' => $lockedAuction->id,
                    'auction_code' => $lockedAuction->auction_code,
                    'winner_id' => $winnerId,
                    'seller_id' => $lockedAuction->seller_id,
                    'product_id' => $lockedAuction->product_id,
                    'winning_price' => $winningPrice,
                    'payment_expires_at' => $paymentExpiresAt->toIso8601String(),
                    'error' => $e->getMessage(),
                ]);

                throw $e;
            }

            // 9. Send notifications to all participating bidders (winner + losers) and seller
            $this->notifyAuctionParticipantsEnded($lockedAuction, (int) $winnerId);

            Notification::create([
                'user_id' => $lockedAuction->seller_id,
                'type' => 'AUCTION_COMPLETED',
                'title' => 'Phiên đấu giá của bạn đã có người thắng',
                'body' => "Phiên đấu giá #{$lockedAuction->auction_code} đã hoàn tất với mức giá " . number_format($winningPrice, 0, ',', '.') . 'đ. Đơn hàng đang chờ người mua thanh toán.',
                'target_type' => 'order',
                'target_id' => $order->id,
                'deep_link_route' => "/seller/orders/{$order->id}",
                'is_read' => false,
            ]);

            $freshOrder = $order->fresh(['items', 'payments']);
            $freshAuction = $lockedAuction->fresh(['winner.profile', 'leadingBidder.profile']);
            $freshAuction->setRelation('order', $freshOrder);

            return [
                'auction' => $freshAuction,
                'order' => $freshOrder,
            ];
        });
    }

    /**
     * Idempotently finalize a single expired LIVE auction on demand with pessimistic row-locking and UTC checks.
     */
    public function finalizeIfExpired(int $auctionId, ?User $triggeredBy = null): ?Auction
    {
        return DB::transaction(function () use ($auctionId, $triggeredBy) {
            /** @var Auction|null $auction */
            $auction = Auction::with(['product.primaryImage', 'product.images', 'winner', 'seller'])
                ->where('id', $auctionId)
                ->lockForUpdate()
                ->first();

            if (! $auction) {
                return null;
            }

            $nowUtc = Carbon::now('UTC');
            $endsAtUtc = $auction->auction_ends_at?->copy()->utc();
            $status = $auction->status instanceof AuctionStatus
                ? $auction->status->value
                : (string) $auction->status;

            $terminalStatuses = ['ENDED', 'UNSOLD', 'COMPLETED', 'ENDED_UNSOLD', 'WINNER_DEFAULTED', 'CANCELLED'];
            if (in_array($status, $terminalStatuses, true) || $status === 'SCHEDULED' || ! $endsAtUtc || $nowUtc->lt($endsAtUtc)) {
                return $auction;
            }

            $this->hydrateHighestBidIfMissing($auction);

            $hasWinner = ((int) $auction->bid_count > 0
                && $auction->leading_bidder_id !== null
                && (int) $auction->leading_bidder_id !== (int) $auction->seller_id
                && (float) $auction->current_highest_bid > 0
                && (float) $auction->current_highest_bid >= (float) ($auction->reserve_price ?? $auction->starting_price));

            if ($hasWinner) {
                $result = $this->finalizeAuctionWithWinner($auction, $triggeredBy);

                return $result['auction'];
            }

            $auction->update([
                'status' => AuctionStatus::UNSOLD,
                'closed_at' => $nowUtc,
            ]);

            $lockedProduct = Product::where('id', $auction->product_id)
                ->lockForUpdate()
                ->first();
            if ($lockedProduct) {
                $lockedProduct->update([
                    'status' => ProductStatus::APPROVED,
                    'available_quantity' => 1,
                ]);
            }

            $this->notifyAuctionParticipantsEnded($auction, null);

            Notification::create([
                'user_id' => $auction->seller_id,
                'type' => 'AUCTION_ENDED_UNSOLD',
                'title' => 'Phiên đấu giá đã kết thúc',
                'body' => "Phiên đấu giá #{$auction->auction_code} đã kết thúc nhưng không có người thắng hợp lệ. Bạn có thể đăng lại sản phẩm này.",
                'target_type' => 'auction',
                'target_id' => $auction->id,
                'deep_link_route' => "/seller/products/{$auction->product_id}",
                'is_read' => false,
            ]);

            return $auction->fresh();
        });
    }

    /**
     * Seller relists an auction product after ENDED_UNSOLD or WINNER_DEFAULTED (DEC-02 / AF-09).
     *
     * @throws RolePermissionDeniedException
     * @throws InvalidStateTransitionException
     */
    public function relistAuctionProduct(User $seller, Product $product, array $data): Auction
    {
        return DB::transaction(function () use ($seller, $product, $data) {
            /** @var Product $lockedProduct */
            $lockedProduct = Product::where('id', $product->id)->lockForUpdate()->firstOrFail();

            if ((int) $lockedProduct->seller_id !== (int) $seller->id) {
                throw new RolePermissionDeniedException('Bạn không phải chủ sở hữu của sản phẩm này.');
            }

            $listingType = (string) $lockedProduct->listing_type;

            if ($listingType !== 'AUCTION') {
                throw new InvalidStateTransitionException('Chỉ có thể tạo phiên đấu giá cho sản phẩm loại AUCTION.');
            }

            // Check if there is an active/scheduled auction for this product (uq_auctions_active_product guard)
            $activeExists = Auction::where('product_id', $lockedProduct->id)
                ->whereIn('status', [AuctionStatus::SCHEDULED, AuctionStatus::LIVE])
                ->exists();

            if ($activeExists) {
                throw new InvalidStateTransitionException(
                    'Sản phẩm này đang có một phiên đấu giá đang diễn ra hoặc đã lên lịch (DEC-02).'
                );
            }

            // Verify previous auction ended unsuccessfully
            $latestAuction = Auction::where('product_id', $lockedProduct->id)->orderByDesc('id')->first();
            if ($latestAuction) {
                $latestStatus = $latestAuction->status instanceof AuctionStatus
                    ? $latestAuction->status->value
                    : (string) $latestAuction->status;

                if (! in_array($latestStatus, ['UNSOLD', 'ENDED_UNSOLD', 'WINNER_DEFAULTED', 'CANCELLED'], true)) {
                    throw new InvalidStateTransitionException(
                        'Chỉ có thể đăng lại đấu giá sau khi phiên trước đó kết thúc không người mua (UNSOLD), người thắng bỏ cọc (WINNER_DEFAULTED) hoặc đã hủy (DEC-02).'
                    );
                }
            }

            // Target session
            if (!empty($data['session_id'])) {
                $session = AuctionSession::findOrFail($data['session_id']);
            } else {
                $session = AuctionSession::where('status', 'ACTIVE')->latest('id')->first()
                    ?? AuctionSession::latest('id')->first();
            }

            $startingPrice = round((float) $data['starting_price'], 2);

            // Restore Product status
            $lockedProduct->update([
                'status' => ProductStatus::APPROVED,
                'available_quantity' => 1,
                'total_quantity' => 1,
                'price' => $startingPrice,
            ]);

            // Determine schedule in UTC
            $nowUtc = Carbon::now('UTC');
            $startsAt = !empty($data['auction_starts_at'])
                ? Carbon::parse($data['auction_starts_at'])->utc()
                : ($session?->starts_at?->copy()->utc() ?? $nowUtc);

            $endsAt = !empty($data['auction_ends_at'])
                ? Carbon::parse($data['auction_ends_at'])->utc()
                : ($session?->ends_at?->copy()->utc() ?? $nowUtc->copy()->addHours(24));

            $newStatus = ($nowUtc->gte($startsAt) && $nowUtc->lt($endsAt))
                ? AuctionStatus::LIVE
                : AuctionStatus::SCHEDULED;

            $minIncrement = !empty($data['min_bid_increment'])
                ? round((float) $data['min_bid_increment'], 2)
                : ((float) ($session?->default_min_increment ?? 10000.00));

            $reservePrice = !empty($data['reserve_price'])
                ? round((float) $data['reserve_price'], 2)
                : null;

            $newAuction = Auction::create([
                'auction_code' => 'AUC-' . date('Y') . '-' . strtoupper(Str::random(6)),
                'product_id' => $lockedProduct->id,
                'seller_id' => $seller->id,
                'session_id' => $session?->id,
                'starting_price' => $startingPrice,
                'min_bid_increment' => $minIncrement,
                'reserve_price' => $reservePrice,
                'current_highest_bid' => 0.00,
                'bid_count' => 0,
                'watch_count' => 0,
                'status' => $newStatus,
                'auction_starts_at' => $startsAt,
                'auction_ends_at' => $endsAt,
            ]);

            $this->auditLogService->record(
                $seller,
                'AUCTION_RELISTED',
                'auctions',
                $newAuction->id,
                'Đăng lại sản phẩm sau khi phiên trước kết thúc không thành công (DEC-02).',
                null,
                [
                    'auction_id' => $newAuction->id,
                    'product_id' => $lockedProduct->id,
                    'starting_price' => $startingPrice,
                ]
            );

            return $newAuction->fresh(['product.primaryImage', 'session', 'seller.sellerProfile']);
        });
    }

    /**
     * Batch process scheduled auctions that have reached auction_starts_at (FOR UPDATE SKIP LOCKED).
     */
    public function openDueScheduledAuctions(?User $triggeredBy = null): array
    {
        $nowUtcIso = Carbon::now('UTC')->toIso8601String();
        $dueAuctionIds = Auction::where('status', AuctionStatus::SCHEDULED)
            ->where('auction_starts_at', '<=', $nowUtcIso)
            ->pluck('id')
            ->toArray();

        $openedIds = [];

        foreach ($dueAuctionIds as $id) {
            DB::transaction(function () use ($id, &$openedIds) {
                /** @var Auction|null $auction */
                $auction = Auction::with('product')
                    ->where('id', $id)
                    ->lock('FOR UPDATE SKIP LOCKED')
                    ->first();

                if (!$auction) {
                    return;
                }

                $nowUtc = Carbon::now('UTC');
                $startsAtUtc = $auction->auction_starts_at?->copy()->utc();
                $status = $auction->status instanceof AuctionStatus
                    ? $auction->status->value
                    : (string) $auction->status;

                if ($status !== 'SCHEDULED' || ! $startsAtUtc || $nowUtc->lt($startsAtUtc)) {
                    return;
                }

                $productStatus = $auction->product?->status instanceof ProductStatus
                    ? $auction->product->status->value
                    : (string) ($auction->product?->status ?? '');

                if ($productStatus !== 'APPROVED') {
                    return;
                }

                $auction->update(['status' => AuctionStatus::LIVE]);
                $openedIds[] = $auction->id;

                // Notify all watchers
                $watcherIds = DB::table('auction_watches')
                    ->where('auction_id', $auction->id)
                    ->pluck('user_id');

                foreach ($watcherIds as $watcherId) {
                    Notification::create([
                        'user_id' => $watcherId,
                        'type' => 'AUCTION_STARTED',
                        'title' => 'Phiên đấu giá đã bắt đầu!',
                        'body' => "Phiên đấu giá #{$auction->auction_code} cho sản phẩm '{$auction->product->title}' vừa chính thức mở thầu.",
                        'target_type' => 'auctions',
                        'target_id' => $auction->id,
                        'deep_link_route' => "/auctions/{$auction->id}",
                        'is_read' => false,
                    ]);
                }
            });
        }

        return [
            'opened_count' => count($openedIds),
            'opened_auction_ids' => $openedIds,
        ];
    }

    /**
     * Batch close live auctions that have reached auction_ends_at (UTC + FOR UPDATE SKIP LOCKED).
     */
    public function closeExpiredLiveAuctions(?User $triggeredBy = null): array
    {
        $nowUtcIso = Carbon::now('UTC')->toIso8601String();
        $expiredAuctionIds = Auction::whereIn('status', [AuctionStatus::LIVE->value, 'ACTIVE'])
            ->where('auction_ends_at', '<=', $nowUtcIso)
            ->pluck('id')
            ->toArray();

        $completedIds = [];
        $unsoldIds = [];

        foreach ($expiredAuctionIds as $id) {
            DB::transaction(function () use ($id, $triggeredBy, &$completedIds, &$unsoldIds) {
                /** @var Auction|null $auction */
                $auction = Auction::with(['product.primaryImage', 'product.images', 'winner', 'seller'])
                    ->where('id', $id)
                    ->lock('FOR UPDATE SKIP LOCKED')
                    ->first();

                if (! $auction) {
                    return;
                }

                $nowUtc = Carbon::now('UTC');
                $endsAtUtc = $auction->auction_ends_at?->copy()->utc();
                $status = $auction->status instanceof AuctionStatus
                    ? $auction->status->value
                    : (string) $auction->status;

                $terminalStatuses = ['ENDED', 'UNSOLD', 'COMPLETED', 'ENDED_UNSOLD', 'WINNER_DEFAULTED', 'CANCELLED'];
                if (in_array($status, $terminalStatuses, true) || $status === 'SCHEDULED' || ! $endsAtUtc || $nowUtc->lt($endsAtUtc)) {
                    return;
                }

                $this->hydrateHighestBidIfMissing($auction);

                $hasWinner = ((int) $auction->bid_count > 0
                    && $auction->leading_bidder_id !== null
                    && (int) $auction->leading_bidder_id !== (int) $auction->seller_id
                    && (float) $auction->current_highest_bid > 0
                    && (float) $auction->current_highest_bid >= (float) ($auction->reserve_price ?? $auction->starting_price));

                if ($hasWinner) {
                    $this->finalizeAuctionWithWinner($auction, $triggeredBy);
                    $completedIds[] = $auction->id;
                } else {
                    $auction->update([
                        'status' => AuctionStatus::UNSOLD,
                        'closed_at' => $nowUtc,
                    ]);

                    $lockedProduct = Product::where('id', $auction->product_id)
                        ->lockForUpdate()
                        ->first();
                    if ($lockedProduct) {
                        $lockedProduct->update([
                            'status' => ProductStatus::APPROVED,
                            'available_quantity' => 1,
                        ]);
                    }

                    $unsoldIds[] = $auction->id;

                    $this->notifyAuctionParticipantsEnded($auction, null);

                    Notification::create([
                        'user_id' => $auction->seller_id,
                        'type' => 'AUCTION_ENDED_UNSOLD',
                        'title' => 'Phiên đấu giá đã kết thúc',
                        'body' => "Phiên đấu giá #{$auction->auction_code} đã kết thúc nhưng không có người thắng hợp lệ. Bạn có thể đăng lại sản phẩm này.",
                        'target_type' => 'auction',
                        'target_id' => $auction->id,
                        'deep_link_route' => "/seller/products/{$auction->product_id}",
                        'is_read' => false,
                    ]);
                }
            });
        }

        return [
            'completed_count' => count($completedIds),
            'unsold_count' => count($unsoldIds),
            'completed_auction_ids' => $completedIds,
            'unsold_auction_ids' => $unsoldIds,
        ];
    }

    /**
     * Send auction-ended notifications to all bidders who participated in the auction (winner + losers).
     */
    protected function notifyAuctionParticipantsEnded(Auction $auction, ?int $winnerId): void
    {
        $productTitle = trim((string) ($auction->product?->title ?? ''));
        if ($productTitle === '') {
            $productTitle = "#{$auction->auction_code}";
        }

        $bidderIds = AuctionBid::where('auction_id', $auction->id)
            ->distinct()
            ->pluck('bidder_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        if ($winnerId !== null && ! in_array($winnerId, $bidderIds, true)) {
            $bidderIds[] = $winnerId;
        }

        foreach ($bidderIds as $bidderId) {
            if ($winnerId !== null && $bidderId === $winnerId) {
                Notification::create([
                    'user_id' => $bidderId,
                    'type' => 'AUCTION_WON',
                    'title' => '🎉 Chúc mừng bạn đã thắng đấu giá!',
                    'body' => "Phiên đấu giá {$productTitle} đã khép lại. Hãy thanh toán trong 5 phút để giữ món đồ này nhé!",
                    'target_type' => 'auction',
                    'target_id' => $auction->id,
                    'deep_link_route' => "/auctions/{$auction->id}",
                    'is_read' => false,
                ]);
            } else {
                Notification::create([
                    'user_id' => $bidderId,
                    'type' => 'AUCTION_ENDED',
                    'title' => '🔔 Phiên đấu giá đã khép lại',
                    'body' => "Phiên đấu giá {$productTitle} đã hoàn thành. Nhấn để xem kết quả chi tiết tại đây!",
                    'target_type' => 'auction',
                    'target_id' => $auction->id,
                    'deep_link_route' => "/auctions/{$auction->id}",
                    'is_read' => false,
                ]);
            }
        }
    }

    /**
     * Fallback safeguard: ensure leading_bidder_id and current_highest_bid reflect the top AuctionBid row.
     */
    protected function hydrateHighestBidIfMissing(Auction $auction): void
    {
        if (
            $auction->leading_bidder_id !== null
            && (int) $auction->bid_count > 0
            && (float) $auction->current_highest_bid > 0.0
        ) {
            return;
        }

        $topBid = AuctionBid::where('auction_id', $auction->id)
            ->orderByDesc('bid_amount')
            ->orderBy('id')
            ->first();

        if (! $topBid) {
            return;
        }

        $auction->leading_bidder_id = $topBid->bidder_id;
        $auction->current_highest_bid = $topBid->bid_amount;
        $auction->bid_count = max((int) $auction->bid_count, AuctionBid::where('auction_id', $auction->id)->count());
        $auction->save();
    }

    /**
     * Administrative Anti-Fraud Cancel for LIVE or SCHEDULED auction (PERM-AC-09).
     *
     * @throws RolePermissionDeniedException
     * @throws InvalidStateTransitionException
     */
    public function cancelAuctionByAdmin(User $admin, int $auctionId, string $reason): Auction
    {
        if (! $admin->isAdmin() && ! $admin->isModerator()) {
            throw new RolePermissionDeniedException('Chỉ Quản trị viên hoặc Kiểm duyệt viên mới có quyền hủy phiên đấu giá.');
        }

        return DB::transaction(function () use ($admin, $auctionId, $reason) {
            /** @var Auction $auction */
            $auction = Auction::with(['product'])
                ->where('id', $auctionId)
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($auction->status, [AuctionStatus::SCHEDULED, AuctionStatus::LIVE], true)) {
                throw new InvalidStateTransitionException('Chỉ có thể hủy phiên đấu giá đang diễn ra (LIVE) hoặc sắp mở (SCHEDULED).');
            }

            $oldStatus = $auction->status->value;

            $nowUtc = Carbon::now('UTC');
            $auction->update([
                'status' => AuctionStatus::CANCELLED,
                'cancel_reason' => $reason,
                'closed_at' => $nowUtc,
            ]);

            // Restore product to APPROVED so it's not permanently stuck
            if ($auction->product) {
                $auction->product->update([
                    'status' => ProductStatus::APPROVED,
                    'available_quantity' => 1,
                ]);
            }

            // Record immutable audit log
            $this->auditLogService->record(
                actor: $admin,
                action: 'AUCTION_CANCELLED',
                targetType: 'auctions',
                targetId: $auction->id,
                reason: $reason,
                oldValues: ['status' => $oldStatus],
                newValues: ['status' => 'CANCELLED', 'closed_at' => $nowUtc->toIso8601String()],
                ipAddress: request()?->ip() ?? '127.0.0.1'
            );

            // Notify Seller
            Notification::create([
                'user_id' => $auction->seller_id,
                'type' => 'AUCTION_CANCELLED',
                'title' => 'Phiên đấu giá bị hủy bởi quản trị',
                'body' => "Phiên đấu giá #{$auction->auction_code} đã bị quản trị viên hủy với lý do: {$reason}.",
                'target_type' => 'auctions',
                'target_id' => $auction->id,
                'deep_link_route' => "/seller/products/{$auction->product_id}",
                'is_read' => false,
            ]);

            return $auction->fresh();
        });
    }
}
