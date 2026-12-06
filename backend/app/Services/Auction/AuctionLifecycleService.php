<?php

namespace App\Services\Auction;

use App\Enums\AuctionStatus;
use App\Enums\DisputeStatus;
use App\Enums\EscrowStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductCondition;
use App\Enums\ProductStatus;
use App\Exceptions\InvalidStateTransitionException;
use App\Exceptions\RolePermissionDeniedException;
use App\Models\Auction;
use App\Models\AuctionBid;
use App\Models\AuctionSession;
use App\Models\Category;
use App\Models\Notification;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\User;
use App\Models\UserAddress;
use App\Services\Communication\NotificationService;
use App\Services\Governance\AuditLogService;
use App\Services\Governance\PlatformConfigService;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class AuctionLifecycleService
{
    public const AUCTION_TIMEZONE = 'Asia/Ho_Chi_Minh';

    public const PAYMENT_DEADLINE_HOURS = 12;

    public function __construct(
        protected PlatformConfigService $platformConfig,
        protected AuditLogService $auditLogService,
        protected ?NotificationService $notificationService = null
    ) {
        $this->notificationService = $this->notificationService ?? app(NotificationService::class);
    }

    /**
     * Calculate the 12-hour payment deadline from auction_ends_at in Asia/Ho_Chi_Minh timezone.
     */
    public function calculatePaymentDeadline(Auction $auction): ?Carbon
    {
        $baseTime = $auction->auction_ends_at ?? $auction->closed_at;
        if (! $baseTime) {
            return null;
        }

        return Carbon::instance($baseTime)
            ->copy()
            ->setTimezone(self::AUCTION_TIMEZONE)
            ->addHours(self::PAYMENT_DEADLINE_HOURS);
    }

    /**
     * Create a new live/active auction directly from POST /api/v1/auctions.
     * Persists status = ACTIVE, current_highest_bid = starting_price, valid app-timezone end_time
     * (supporting short demo durations such as 2-5 minutes), and full product + images so
     * bidding, 30s anti-sniping, auto-settlement, order creation, and notifications work identically.
     *
     * @param  array<string, mixed>  $data
     * @param  array<int, UploadedFile>  $uploadedImages
     */
    public function createAuction(User $seller, array $data, array $uploadedImages = []): Auction
    {
        return DB::transaction(function () use ($seller, $data, $uploadedImages) {
            $now = now();
            $startingPrice = max(1000.00, round((float) $data['starting_price'], 2));
            $minIncrement = ! empty($data['min_bid_increment'])
                ? max(1000.00, round((float) $data['min_bid_increment'], 2))
                : 20000.00;

            $reservePrice = null;
            if (isset($data['reserve_price']) && $data['reserve_price'] !== '' && $data['reserve_price'] !== null) {
                $parsedReserve = round((float) $data['reserve_price'], 2);
                if ($parsedReserve >= $startingPrice) {
                    $reservePrice = $parsedReserve;
                }
            }

            // Resolve product: reuse existing seller product if product_id provided, else create an APPROVED AUCTION product
            if (! empty($data['product_id'])) {
                /** @var Product $product */
                $product = Product::where('id', (int) $data['product_id'])->lockForUpdate()->firstOrFail();
                if ((int) $product->seller_id !== (int) $seller->id) {
                    throw new RolePermissionDeniedException('Bạn không phải chủ sở hữu của sản phẩm này.');
                }

                $activeExists = Auction::where('product_id', $product->id)
                    ->whereIn('status', [AuctionStatus::SCHEDULED->value, AuctionStatus::LIVE->value, AuctionStatus::ACTIVE->value])
                    ->exists();
                if ($activeExists) {
                    throw new InvalidStateTransitionException('Sản phẩm này đang có một phiên đấu giá đang hoạt động.');
                }

                $product->update([
                    'listing_type' => 'AUCTION',
                    'status' => ProductStatus::APPROVED,
                    'price' => $startingPrice,
                    'total_quantity' => 1,
                    'available_quantity' => 1,
                    'approved_at' => $product->approved_at ?? $now,
                ]);
            } else {
                $title = trim((string) ($data['title'] ?? ''));
                if ($title === '') {
                    $title = 'Phiên đấu giá đồ si vintage #' . strtoupper(Str::random(4));
                }

                $categoryId = ! empty($data['category_id']) ? (int) $data['category_id'] : null;
                if ($categoryId === null || ! Category::where('id', $categoryId)->exists()) {
                    $categoryId = Category::where('is_active', true)->orderBy('sort_order')->value('id')
                        ?? Category::query()->value('id');
                }

                $brandId = ! empty($data['brand_id']) ? (int) $data['brand_id'] : null;
                $conditionRaw = strtoupper(trim((string) ($data['condition'] ?? 'GOOD')));
                $conditionEnum = ProductCondition::tryFrom($conditionRaw) ?? ProductCondition::GOOD;

                $defectInfo = trim((string) ($data['defect_info'] ?? ''));
                if (mb_strlen($defectInfo) < 5) {
                    $defectInfo = 'Đã kiểm tra nguyên bản, hoạt động ổn định.';
                }

                $description = trim((string) ($data['description'] ?? ''));
                if ($description === '') {
                    $description = $title;
                }

                $productCode = 'PRD-' . date('Y') . '-' . strtoupper(Str::random(6));
                $slugBase = Str::slug(Str::limit($title, 80, '')) ?: 'san-pham-dau-gia';
                $slug = $slugBase . '-' . strtolower(Str::random(6));

                $product = Product::create([
                    'product_code' => $productCode,
                    'seller_id' => $seller->id,
                    'category_id' => $categoryId,
                    'brand_id' => $brandId,
                    'title' => Str::limit($title, 150, ''),
                    'slug' => Str::limit($slug, 180, ''),
                    'description' => $description,
                    'condition' => $conditionEnum,
                    'defect_info' => $defectInfo,
                    'listing_type' => 'AUCTION',
                    'price' => $startingPrice,
                    'total_quantity' => 1,
                    'available_quantity' => 1,
                    'verification_level' => 'UNVERIFIED',
                    'status' => ProductStatus::APPROVED,
                    'favorite_count' => 0,
                    'approved_at' => $now,
                ]);

                // Store uploaded images + valid URLs (with fallback vintage image so room always renders cleanly)
                $imageUrls = [];
                foreach ($uploadedImages as $file) {
                    if ($file instanceof UploadedFile && $file->isValid()) {
                        $path = Storage::disk('public')->putFile('products', $file);
                        if ($path) {
                            $imageUrls[] = '/storage/' . ltrim($path, '/');
                        }
                    }
                }

                if (! empty($data['image_urls']) && is_array($data['image_urls'])) {
                    foreach ($data['image_urls'] as $url) {
                        $clean = trim((string) $url);
                        if (
                            $clean !== ''
                            && (str_starts_with($clean, 'http://')
                                || str_starts_with($clean, 'https://')
                                || str_starts_with($clean, '/'))
                        ) {
                            $imageUrls[] = $clean;
                        }
                    }
                }

                if (empty($imageUrls)) {
                    $imageUrls[] = 'https://images.unsplash.com/photo-1523275335684-37898b6baf30?w=800';
                }

                foreach (array_slice(array_values(array_unique($imageUrls)), 0, 10) as $idx => $url) {
                    ProductImage::create([
                        'product_id' => $product->id,
                        'image_url' => Str::limit($url, 500, ''),
                        'image_type' => 'GALLERY',
                        'is_primary' => $idx === 0,
                        'sort_order' => $idx + 1,
                        'file_size_bytes' => 512000,
                    ]);
                }
            }

            // Always open immediately as ACTIVE so bidding, anti-sniping & auto-settlement run uniformly
            $appTz = config('app.timezone') ?: 'Asia/Ho_Chi_Minh';
            $startsAt = $now->copy();
            $endsAt = null;

            if (! empty($data['duration_minutes']) && (int) $data['duration_minutes'] > 0) {
                $durationMinutes = max(1, min(10080, (int) $data['duration_minutes']));
                $endsAt = $startsAt->copy()->addMinutes($durationMinutes);
            } else {
                $rawEnd = $data['end_time'] ?? $data['auction_ends_at'] ?? null;
                if (! empty($rawEnd)) {
                    $parsedEnd = Carbon::parse($rawEnd, $appTz)->setTimezone($appTz);
                    if ($parsedEnd->gt($startsAt)) {
                        $endsAt = $parsedEnd;
                    }
                }
            }

            if ($endsAt === null || $endsAt->lte($startsAt)) {
                $endsAt = $startsAt->copy()->addMinutes(5);
            }

            $session = ! empty($data['session_id'])
                ? AuctionSession::find((int) $data['session_id'])
                : (AuctionSession::where('status', 'ACTIVE')->latest('id')->first()
                    ?? AuctionSession::latest('id')->first());

            $auctionCode = 'AUC-' . now(self::AUCTION_TIMEZONE)->format('Y') . '-' . strtoupper(Str::random(6));
            while (Auction::withTrashed()->where('auction_code', $auctionCode)->exists()) {
                $auctionCode = 'AUC-' . now(self::AUCTION_TIMEZONE)->format('Y') . '-' . strtoupper(Str::random(6));
            }

            $auction = Auction::create([
                'auction_code' => $auctionCode,
                'product_id' => $product->id,
                'seller_id' => $seller->id,
                'session_id' => $session?->id,
                'starting_price' => $startingPrice,
                'min_bid_increment' => $minIncrement,
                'reserve_price' => $reservePrice,
                'current_highest_bid' => $startingPrice,
                'leading_bidder_id' => null,
                'winner_id' => null,
                'bid_count' => 0,
                'watch_count' => 0,
                'auction_starts_at' => $startsAt,
                'auction_ends_at' => $endsAt,
                'extended_count' => 0,
                'closed_early_by_seller' => false,
                'status' => AuctionStatus::ACTIVE,
            ]);

            $this->auditLogService->record(
                $seller,
                'AUCTION_CREATED',
                'auctions',
                $auction->id,
                'Người dùng tạo phiên đấu giá trực tiếp qua POST /api/v1/auctions.',
                null,
                [
                    'auction_id' => $auction->id,
                    'auction_code' => $auction->auction_code,
                    'product_id' => $product->id,
                    'starting_price' => $startingPrice,
                    'status' => AuctionStatus::ACTIVE->value,
                    'auction_ends_at' => $endsAt->toIso8601String(),
                ]
            );

            return $auction->fresh([
                'product.images',
                'product.primaryImage',
                'product.category',
                'product.brand',
                'seller.profile',
                'seller.sellerProfile',
                'session',
            ]);
        });
    }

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

            // Rule BR-AU-05: Must be LIVE/ACTIVE, not expired, have bids, and highest bid >= reserve_price (or starting_price)
            $now = now(self::AUCTION_TIMEZONE);
            $endsAt = $auction->auction_ends_at;
            $isLive = (in_array($status, ['LIVE', 'ACTIVE'], true) && $endsAt !== null && $now->lt($endsAt));
            $hasBids = ((int) $auction->bid_count > 0 && $auction->leading_bidder_id !== null);
            $targetFloor = (float) ($auction->reserve_price ?? $auction->starting_price);
            $reserveMet = ((float) $auction->current_highest_bid >= $targetFloor);

            if (!$isLive || !$hasBids || !$reserveMet) {
                throw new InvalidStateTransitionException(
                    'Không thể chốt phiên sớm: Phiên phải đang LIVE, có ít nhất 1 lượt đặt giá và giá hiện tại phải đạt mức giá sàn/giá khởi điểm (BR-AU-05).'
                );
            }

            $auction->closed_early_by_seller = true;
            $auction->auction_ends_at = $now;
            $auction->closed_at = $now;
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
                    'order_id' => $result['order']?->id,
                    'payment_deadline' => $result['payment_deadline'] ?? null,
                ]
            );

            return $result;
        });
    }

    /**
     * Finalize an auction when a valid winner is determined.
     * Keeps the won auction in waiting-for-payment state with payment_deadline = auction_ends_at + 12 hours
     * in Asia/Ho_Chi_Minh timezone without auto-finalizing the order prior to Checkout.
     */
    public function finalizeAuctionWithWinner(Auction $auction, ?User $actor = null): array
    {
        return DB::transaction(function () use ($auction) {
            /** @var Auction $lockedAuction */
            $lockedAuction = Auction::with(['product.primaryImage', 'product.images'])
                ->where('id', $auction->id)
                ->lockForUpdate()
                ->firstOrFail();

            $now = now(self::AUCTION_TIMEZONE);
            $currentStatus = $lockedAuction->status instanceof AuctionStatus
                ? $lockedAuction->status->value
                : (string) $lockedAuction->status;

            // Idempotency: Return existing order if the winner has already checked out
            $existingOrder = Order::with(['items', 'payments'])->where('auction_id', $lockedAuction->id)->first();
            if ($existingOrder) {
                if (in_array($currentStatus, ['LIVE', 'ACTIVE'], true)) {
                    $lockedAuction->status = AuctionStatus::ENDED;
                    $lockedAuction->winner_id = $lockedAuction->winner_id ?? $existingOrder->buyer_id;
                    $lockedAuction->closed_at = $lockedAuction->closed_at ?? $now;
                    $lockedAuction->save();
                }

                $paymentDeadline = $this->calculatePaymentDeadline($lockedAuction);

                $this->notifyAuctionParticipantsEnded(
                    $lockedAuction,
                    $lockedAuction->winner_id ? (int) $lockedAuction->winner_id : (int) $existingOrder->buyer_id,
                    $existingOrder
                );

                $lockedAuction->setRelation('order', $existingOrder);

                return [
                    'auction' => $lockedAuction,
                    'order' => $existingOrder,
                    'payment_deadline' => $paymentDeadline?->toIso8601String(),
                ];
            }

            // Idempotency: If already settled with a winner and awaiting checkout/payment, do not auto-create order
            if (
                in_array($currentStatus, [AuctionStatus::ENDED->value, AuctionStatus::COMPLETED->value], true)
                && $lockedAuction->winner_id !== null
            ) {
                $paymentDeadline = $this->calculatePaymentDeadline($lockedAuction);
                $lockedAuction->setRelation('order', null);

                return [
                    'auction' => $lockedAuction,
                    'order' => null,
                    'payment_deadline' => $paymentDeadline?->toIso8601String(),
                ];
            }

            $this->hydrateHighestBidIfMissing($lockedAuction);

            $winnerId = $lockedAuction->leading_bidder_id ?? $lockedAuction->winner_id;
            $winningPrice = round((float) $lockedAuction->current_highest_bid, 2);

            if ($winnerId === null || (int) $winnerId === (int) $lockedAuction->seller_id || $winningPrice <= 0.0) {
                throw new InvalidStateTransitionException(
                    'Không thể chốt phiên đấu giá vì thông tin người thắng hoặc mức giá thắng không hợp lệ.'
                );
            }

            // 1. Mark Auction as ENDED (awaiting winner payment within 12 hours) and persist immediately
            $lockedAuction->status = AuctionStatus::ENDED;
            $lockedAuction->winner_id = (int) $winnerId;
            $lockedAuction->closed_at = $lockedAuction->closed_at ?? $now;
            $lockedAuction->save();

            // 2. Lock & reserve Product inside a nested savepoint so no one else can buy it during the 12h window
            try {
                DB::transaction(function () use ($lockedAuction) {
                    $productRow = Product::with(['primaryImage', 'images'])
                        ->where('id', $lockedAuction->product_id)
                        ->lockForUpdate()
                        ->first();

                    if ($productRow) {
                        $productRow->update([
                            'status' => ProductStatus::SOLD,
                            'available_quantity' => 0,
                        ]);
                        $lockedAuction->setRelation('product', $productRow);
                    }
                });
            } catch (\Throwable $e) {
                Log::error('Auction settlement could not update product status to SOLD.', [
                    'auction_id' => $lockedAuction->id,
                    'product_id' => $lockedAuction->product_id,
                    'error' => $e->getMessage(),
                ]);
            }

            // 3. Keep pending-payment state with payment_deadline = auction_ends_at + 12 hours (do not finalize order before Checkout)
            $paymentDeadline = $this->calculatePaymentDeadline($lockedAuction);

            // 4. Send notifications via NotificationService (isolated in savepoint so settlement never rolls back)
            $this->notifyAuctionParticipantsEnded($lockedAuction, (int) $winnerId, null);
            $this->notifyAuctionSellerEnded($lockedAuction, null, $winningPrice);

            $freshAuction = $lockedAuction->fresh(['winner.profile', 'leadingBidder.profile', 'product.primaryImage']);
            $freshAuction->setRelation('order', null);

            return [
                'auction' => $freshAuction,
                'order' => null,
                'payment_deadline' => $paymentDeadline?->toIso8601String(),
            ];
        });
    }

    /**
     * Create winning Order + OrderItem + Payment inside a PostgreSQL savepoint with guaranteed valid fallbacks.
     * Never throws/rolls back the outer auction settlement transaction.
     */
    protected function createWinningOrderWithFallbacks(
        Auction $lockedAuction,
        ?Product $lockedProduct,
        int $winnerId,
        float $winningPrice,
        Carbon $now
    ): ?Order {
        $feeCalc = $this->resolveOrderFeesWithFallback($winningPrice);
        $addressSnapshot = $this->resolveWinnerAddressSnapshot($winnerId);
        $paymentExpiresAt = $this->calculatePaymentDeadline($lockedAuction)
            ?? $now->copy()->setTimezone(self::AUCTION_TIMEZONE)->addHours(self::PAYMENT_DEADLINE_HOURS);

        try {
            return DB::transaction(function () use (
                $lockedAuction,
                $lockedProduct,
                $winnerId,
                $feeCalc,
                $addressSnapshot,
                $paymentExpiresAt
            ) {
                $existingOrder = Order::where('auction_id', $lockedAuction->id)->first();
                if ($existingOrder) {
                    return $existingOrder;
                }

                $orderCode = $this->generateUniqueAuctionOrderCode($lockedAuction->id);

                $order = Order::create([
                    'order_code' => $orderCode,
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

                // Create OrderItem snapshot populating all NOT NULL columns safely within column lengths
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
                    $productTitleSnapshot = 'Sản phẩm thắng đấu giá #' . $lockedAuction->auction_code;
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

                // Create pending Payment record with unique payment_reference
                Payment::create([
                    'payment_reference' => $this->generateUniquePaymentReference($order->id),
                    'order_id' => $order->id,
                    'payer_id' => $winnerId,
                    'amount' => $order->total_amount,
                    'qr_payload' => 'vietqr://' . $order->order_code,
                    'status' => PaymentStatus::PENDING,
                    'expires_at' => $paymentExpiresAt,
                ]);

                return $order;
            });
        } catch (\Throwable $e) {
            Log::error('Auction settlement failed while creating winning order; auction status ENDED preserved.', [
                'auction_id' => $lockedAuction->id,
                'auction_code' => $lockedAuction->auction_code,
                'winner_id' => $winnerId,
                'seller_id' => $lockedAuction->seller_id,
                'product_id' => $lockedAuction->product_id,
                'winning_price' => $winningPrice,
                'payment_expires_at' => $paymentExpiresAt->toIso8601String(),
                'error' => $e->getMessage(),
            ]);

            // Recover if a concurrent worker already created the winning order
            return Order::with(['items', 'payments'])->where('auction_id', $lockedAuction->id)->first();
        }
    }

    /**
     * Resolve order fee breakdown with guaranteed PostgreSQL CHECK constraint invariants.
     */
    protected function resolveOrderFeesWithFallback(float $winningPrice): array
    {
        $subtotal = max(1.00, round($winningPrice, 2));
        $rate = 0.0600;
        $fixed = 7000.00;

        try {
            $calculated = $this->platformConfig->calculateBuyerProtectionFee($subtotal);
            $parsedRate = (float) ($calculated['protection_fee_rate'] ?? $rate);
            $parsedFixed = (float) ($calculated['protection_fixed_fee'] ?? $fixed);

            if ($parsedRate >= 0.0 && $parsedRate <= 0.20) {
                $rate = $parsedRate;
            }
            if ($parsedFixed >= 0.0) {
                $fixed = round($parsedFixed, 2);
            }
        } catch (\Throwable $e) {
            Log::warning('Falling back to default buyer protection fee during auction settlement.', [
                'winning_price' => $subtotal,
                'error' => $e->getMessage(),
            ]);
        }

        $shipping = 0.00;
        $protectionFee = max(0.00, round($subtotal * $rate) + $fixed);
        $total = round($subtotal + $shipping + $protectionFee, 2);

        return [
            'item_subtotal' => number_format($subtotal, 2, '.', ''),
            'shipping_fee' => number_format($shipping, 2, '.', ''),
            'protection_fee_rate' => number_format($rate, 4, '.', ''),
            'protection_fixed_fee' => number_format($fixed, 2, '.', ''),
            'buyer_protection_fee' => number_format($protectionFee, 2, '.', ''),
            'total_amount' => number_format($total, 2, '.', ''),
            'seller_net_amount' => number_format($subtotal, 2, '.', ''),
        ];
    }

    /**
     * Resolve payment deadline window in seconds (fixed 12 hours).
     */
    protected function resolvePaymentWindowSecondsWithFallback(): int
    {
        return self::PAYMENT_DEADLINE_HOURS * 3600;
    }

    /**
     * Resolve winner shipping address snapshot with guaranteed non-empty fallbacks.
     */
    protected function resolveWinnerAddressSnapshot(int $winnerId): array
    {
        $winnerUser = User::find($winnerId);
        $winnerAddress = UserAddress::where('user_id', $winnerId)
            ->orderByDesc('is_default')
            ->orderByDesc('id')
            ->first();

        $fallbackName = trim((string) ($winnerUser?->full_name ?: ($winnerUser?->display_name ?? '')));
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

            return [
                'recipient_name' => $recipientName !== '' ? $recipientName : $fallbackName,
                'phone' => $resolvedPhone,
                'recipient_phone' => $resolvedPhone,
                'province_city' => $provinceCity !== '' ? $provinceCity : 'Chưa cập nhật',
                'district_ward' => $districtWard !== '' ? $districtWard : 'Chưa cập nhật',
                'street_address' => $streetAddress !== '' ? $streetAddress : 'Địa chỉ sẽ được cập nhật khi thanh toán',
            ];
        }

        return [
            'recipient_name' => $fallbackName,
            'phone' => $fallbackPhone,
            'recipient_phone' => $fallbackPhone,
            'province_city' => 'Chưa cập nhật',
            'district_ward' => 'Chưa cập nhật',
            'street_address' => 'Địa chỉ sẽ được cập nhật khi thanh toán',
        ];
    }

    /**
     * Generate a guaranteed unique order_code within the 30-char column limit.
     */
    protected function generateUniqueAuctionOrderCode(int $auctionId): string
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $code = Str::limit('ORD-AUC-' . strtoupper(Str::random(10)), 30, '');
            if (! Order::where('order_code', $code)->exists()) {
                return $code;
            }
        }

        return Str::limit('ORD-AUC-' . $auctionId . '-' . strtoupper(Str::random(6)), 30, '');
    }

    /**
     * Generate a guaranteed unique payment_reference within the 50-char column limit.
     */
    protected function generateUniquePaymentReference(int $orderId): string
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $ref = Str::limit('REF-AUC-' . strtoupper(Str::random(12)), 50, '');
            if (! Payment::where('payment_reference', $ref)->exists()) {
                return $ref;
            }
        }

        return Str::limit('REF-AUC-' . $orderId . '-' . strtoupper(Str::random(8)), 50, '');
    }

    /**
     * Idempotently finalize a single expired LIVE/ACTIVE auction on demand with pessimistic row-locking.
     */
    public function finalizeIfExpired(int $auctionId, ?User $triggeredBy = null): ?Auction
    {
        $precheck = Auction::select(['id', 'status', 'auction_ends_at', 'winner_id'])->find($auctionId);
        if (! $precheck) {
            return null;
        }

        $preStatus = $precheck->status instanceof AuctionStatus
            ? $precheck->status->value
            : (string) $precheck->status;
        $preEndsAt = $precheck->auction_ends_at;
        $preNow = now(self::AUCTION_TIMEZONE);

        $needsSettlement = (
            in_array($preStatus, [AuctionStatus::LIVE->value, AuctionStatus::ACTIVE->value], true)
            && $preEndsAt !== null
            && $preNow->gte($preEndsAt)
        );

        if (! $needsSettlement) {
            return $precheck;
        }

        return DB::transaction(function () use ($auctionId, $triggeredBy) {
            /** @var Auction|null $auction */
            $auction = Auction::with(['product.primaryImage', 'product.images', 'winner', 'seller'])
                ->where('id', $auctionId)
                ->lockForUpdate()
                ->first();

            if (! $auction) {
                return null;
            }

            $now = now(self::AUCTION_TIMEZONE);
            $endsAt = $auction->auction_ends_at;
            $status = $auction->status instanceof AuctionStatus
                ? $auction->status->value
                : (string) $auction->status;

            $isActiveStatus = in_array($status, [AuctionStatus::LIVE->value, AuctionStatus::ACTIVE->value], true);
            if (! $isActiveStatus || ! $endsAt || $now->lt($endsAt)) {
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

            $auction->status = AuctionStatus::UNSOLD;
            $auction->closed_at = $now;
            $auction->save();

            try {
                DB::transaction(function () use ($auction) {
                    $lockedProduct = Product::where('id', $auction->product_id)
                        ->lockForUpdate()
                        ->first();
                    if ($lockedProduct) {
                        $lockedProduct->update([
                            'status' => ProductStatus::APPROVED,
                            'available_quantity' => 1,
                        ]);
                    }
                });
            } catch (\Throwable $e) {
                Log::error('Failed to restore product status after UNSOLD auction settlement.', [
                    'auction_id' => $auction->id,
                    'product_id' => $auction->product_id,
                    'error' => $e->getMessage(),
                ]);
            }

            $this->notifyAuctionParticipantsEnded($auction, null, null);
            $this->notifyAuctionSellerEnded($auction, null, null);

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
                ->whereIn('status', [AuctionStatus::SCHEDULED, AuctionStatus::LIVE, AuctionStatus::ACTIVE])
                ->exists();

            if ($activeExists) {
                throw new InvalidStateTransitionException(
                    'Sản phẩm này đang có một phiên đấu giá đang diễn ra hoặc đã lên lịch (DEC-02).'
                );
            }

            // Verify previous auction ended unsuccessfully (include soft-deleted ended auctions)
            $latestAuction = Auction::withTrashed()->where('product_id', $lockedProduct->id)->orderByDesc('id')->first();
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

            // Determine schedule in app timezone
            $appTz = config('app.timezone') ?: 'Asia/Ho_Chi_Minh';
            $now = now();
            $startsAt = !empty($data['auction_starts_at'])
                ? Carbon::parse($data['auction_starts_at'], $appTz)->setTimezone($appTz)
                : ($session?->starts_at?->copy()->setTimezone($appTz) ?? $now);

            $endsAt = !empty($data['auction_ends_at'])
                ? Carbon::parse($data['auction_ends_at'], $appTz)->setTimezone($appTz)
                : ($session?->ends_at?->copy()->setTimezone($appTz) ?? $now->copy()->addHours(24));

            $newStatus = ($now->gte($startsAt) && $now->lt($endsAt))
                ? AuctionStatus::ACTIVE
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
        $nowIso = now()->toIso8601String();
        $dueAuctionIds = Auction::where('status', AuctionStatus::SCHEDULED->value)
            ->where('auction_starts_at', '<=', $nowIso)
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

                $now = now();
                $startsAt = $auction->auction_starts_at;
                $status = $auction->status instanceof AuctionStatus
                    ? $auction->status->value
                    : (string) $auction->status;

                if ($status !== 'SCHEDULED' || ! $startsAt || $now->lt($startsAt)) {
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
     * Batch close live/active auctions that have reached auction_ends_at (FOR UPDATE SKIP LOCKED).
     */
    public function closeExpiredLiveAuctions(?User $triggeredBy = null): array
    {
        $nowIso = now()->toIso8601String();
        $expiredAuctionIds = Auction::whereIn('status', [AuctionStatus::LIVE->value, AuctionStatus::ACTIVE->value])
            ->where('auction_ends_at', '<=', $nowIso)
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

                $now = now();
                $endsAt = $auction->auction_ends_at;
                $status = $auction->status instanceof AuctionStatus
                    ? $auction->status->value
                    : (string) $auction->status;

                $isActiveStatus = in_array($status, [AuctionStatus::LIVE->value, AuctionStatus::ACTIVE->value], true);
                if (! $isActiveStatus || ! $endsAt || $now->lt($endsAt)) {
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
                    $auction->status = AuctionStatus::UNSOLD;
                    $auction->closed_at = $now;
                    $auction->save();

                    try {
                        DB::transaction(function () use ($auction) {
                            $lockedProduct = Product::where('id', $auction->product_id)
                                ->lockForUpdate()
                                ->first();
                            if ($lockedProduct) {
                                $lockedProduct->update([
                                    'status' => ProductStatus::APPROVED,
                                    'available_quantity' => 1,
                                ]);
                            }
                        });
                    } catch (\Throwable $e) {
                        Log::error('Failed to restore product status after batch UNSOLD settlement.', [
                            'auction_id' => $auction->id,
                            'product_id' => $auction->product_id,
                            'error' => $e->getMessage(),
                        ]);
                    }

                    $unsoldIds[] = $auction->id;

                    $this->notifyAuctionParticipantsEnded($auction, null, null);
                    $this->notifyAuctionSellerEnded($auction, null, null);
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
     * Delegate auction-ended participant notifications to NotificationService inside a safe savepoint.
     */
    protected function notifyAuctionParticipantsEnded(Auction $auction, ?int $winnerId, ?Order $order = null): void
    {
        try {
            $windowMinutes = self::PAYMENT_DEADLINE_HOURS * 60;
            DB::transaction(function () use ($auction, $winnerId, $order, $windowMinutes) {
                $this->notificationService->notifyAuctionEndedParticipants($auction, $winnerId, $order, $windowMinutes);
            });
        } catch (\Throwable $e) {
            Log::error('Failed to dispatch auction participant notifications via NotificationService.', [
                'auction_id' => $auction->id,
                'winner_id' => $winnerId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Delegate auction-ended seller notification to NotificationService inside a safe savepoint.
     */
    protected function notifyAuctionSellerEnded(Auction $auction, ?Order $order = null, ?float $winningPrice = null): void
    {
        try {
            DB::transaction(function () use ($auction, $order, $winningPrice) {
                $this->notificationService->notifyAuctionEndedSeller($auction, $order, $winningPrice);
            });
        } catch (\Throwable $e) {
            Log::error('Failed to dispatch auction seller notification via NotificationService.', [
                'auction_id' => $auction->id,
                'seller_id' => $auction->seller_id,
                'error' => $e->getMessage(),
            ]);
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

            if (! in_array($auction->status, [AuctionStatus::SCHEDULED, AuctionStatus::LIVE, AuctionStatus::ACTIVE], true)) {
                throw new InvalidStateTransitionException('Chỉ có thể hủy phiên đấu giá đang diễn ra (LIVE) hoặc sắp mở (SCHEDULED).');
            }

            $oldStatus = $auction->status->value;

            $now = now();
            $auction->update([
                'status' => AuctionStatus::CANCELLED,
                'cancel_reason' => $reason,
                'closed_at' => $now,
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
                newValues: ['status' => 'CANCELLED', 'closed_at' => $now->toIso8601String()],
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

    /**
     * Soft-delete ended auctions that finished more than $days days ago in Asia/Ho_Chi_Minh timezone
     * based on COALESCE(closed_at, auction_ends_at). Preserves FK integrity with orders.
     *
     * @return array{pruned_count: int, cutoff: string, pruned_auction_ids: array<int, int>}
     */
    public function pruneEndedAuctions(int $days = Auction::ENDED_RETENTION_DAYS): array
    {
        $retentionDays = max(1, $days);
        $now = now(self::AUCTION_TIMEZONE);
        $cutoffIso = $now->copy()->subDays($retentionDays)->toIso8601String();
        $prunedIds = [];

        DB::transaction(function () use ($retentionDays, &$prunedIds) {
            Auction::query()
                ->prunableEnded($retentionDays)
                ->select(['id'])
                ->chunkById(100, function ($auctions) use (&$prunedIds) {
                    foreach ($auctions as $auction) {
                        $auction->delete();
                        $prunedIds[] = (int) $auction->id;
                    }
                });
        });

        return [
            'pruned_count' => count($prunedIds),
            'cutoff' => $cutoffIso,
            'pruned_auction_ids' => $prunedIds,
        ];
    }
}
