<?php

namespace App\Services\Product;

use App\Enums\AuctionStatus;
use App\Enums\DisputeStatus;
use App\Enums\EscrowStatus;
use App\Enums\OrderStatus;
use App\Enums\ProductStatus;
use App\Exceptions\InvalidStateTransitionException;
use App\Exceptions\RolePermissionDeniedException;
use App\Models\Auction;
use App\Models\AuctionSession;
use App\Models\Brand;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductModerationLog;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Escrow\EscrowReleaseService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class SellerProductService
{
    /**
     * Get seller dashboard metrics and action item counters (M-SL-01).
     */
    public function getSellerDashboardMetrics(User $seller): array
    {
        $seller->loadMissing('sellerProfile');
        $sellerProfile = $seller->sellerProfile;

        $netAmountExpr = 'COALESCE(SUM(CASE WHEN COALESCE(seller_net_amount, 0) > 0 THEN seller_net_amount ELSE COALESCE(item_subtotal, 0) END), 0) as total';

        // 1. Order group counters strictly scoped to authenticated seller_id
        $ordersPendingShipment = (int) Order::query()
            ->where('seller_id', $seller->id)
            ->whereIn('order_status', [
                OrderStatus::PAID->value,
                OrderStatus::CONFIRMED->value,
            ])
            ->count();

        $ordersPreparingOnly = (int) Order::query()
            ->where('seller_id', $seller->id)
            ->where('order_status', OrderStatus::PREPARING->value)
            ->count();

        $preparingCount = $ordersPendingShipment + $ordersPreparingOnly;

        $ordersShippingOnly = (int) Order::query()
            ->where('seller_id', $seller->id)
            ->whereIn('order_status', [
                OrderStatus::SHIPPING->value,
                OrderStatus::SHIPPED->value,
            ])
            ->count();

        $ordersDeliveredCount = (int) Order::query()
            ->where('seller_id', $seller->id)
            ->where('order_status', OrderStatus::DELIVERED->value)
            ->count();

        $shippingCount = $ordersShippingOnly + $ordersDeliveredCount;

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

        $completedCount = (int) (clone $completedOrdersQuery)->count();

        $cancelledOrdersCount = (int) Order::query()
            ->where('seller_id', $seller->id)
            ->whereIn('order_status', [
                OrderStatus::CANCELLED->value,
                OrderStatus::REFUNDED->value,
                OrderStatus::REFUND_PENDING->value,
            ])
            ->count();

        $openDisputes = (int) Order::query()
            ->where('seller_id', $seller->id)
            ->whereIn('dispute_status', [
                DisputeStatus::OPEN->value,
                DisputeStatus::NEED_MORE_INFO->value,
            ])
            ->count();

        $disputedOrdersCount = (int) Order::query()
            ->where('seller_id', $seller->id)
            ->whereNotNull('dispute_status')
            ->where('dispute_status', '!=', DisputeStatus::NONE->value)
            ->count();

        // Deduplicated count of cancelled, refunded, or disputed orders
        $cancelledDisputedCount = (int) Order::query()
            ->where('seller_id', $seller->id)
            ->where(function ($q) {
                $q->whereIn('order_status', [
                    OrderStatus::CANCELLED->value,
                    OrderStatus::REFUNDED->value,
                    OrderStatus::REFUND_PENDING->value,
                ])->orWhere(function ($disputeQ) {
                    $disputeQ->whereNotNull('dispute_status')
                        ->where('dispute_status', '!=', DisputeStatus::NONE->value);
                });
            })
            ->count();

        // 2. Synchronized Financial Metrics computed directly from orders & wallet ledger
        // Doanh số: sum of seller net / item subtotal from COMPLETED orders (excluding CANCELLED & REFUNDED)
        $totalRevenue = round((float) (clone $completedOrdersQuery)
            ->selectRaw($netAmountExpr)
            ->value('total'), 2);

        // Tiền chờ giải ngân: active in-progress orders + COMPLETED orders still in HELD escrow awaiting release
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
                        ->whereIn('escrow_status', [
                            EscrowStatus::HELD->value,
                            EscrowStatus::FROZEN->value,
                        ])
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

        // Số dư khả dụng: synchronized with immutable wallet ledger (allows negative balance on post-release dispute clawback)
        $availableBalance = app(EscrowReleaseService::class)->calculateSellerAvailableBalance((int) $seller->id);

        $cancellationRequests = (int) Order::query()
            ->where('seller_id', $seller->id)
            ->where('order_status', OrderStatus::PREPARING->value)
            ->where('cancellation_requested', true)
            ->count();

        $productsPendingReview = Product::query()
            ->where('seller_id', $seller->id)
            ->where('status', ProductStatus::PENDING_REVIEW)
            ->count();

        $productsRejected = Product::query()
            ->where('seller_id', $seller->id)
            ->where('status', ProductStatus::REJECTED)
            ->count();

        $productsApproved = Product::query()
            ->where('seller_id', $seller->id)
            ->where('status', ProductStatus::APPROVED)
            ->count();

        $productsHidden = Product::query()
            ->where('seller_id', $seller->id)
            ->where('status', ProductStatus::HIDDEN)
            ->count();

        $productsSold = Product::query()
            ->where('seller_id', $seller->id)
            ->where('status', ProductStatus::SOLD)
            ->count();

        $activeProductsCount = Product::query()
            ->where('seller_id', $seller->id)
            ->where('status', ProductStatus::APPROVED)
            ->where('available_quantity', '>', 0)
            ->count();

        $soldOutProductsCount = Product::query()
            ->where('seller_id', $seller->id)
            ->where(function ($sub) {
                $sub->where('available_quantity', '<=', 0)
                    ->orWhere('status', ProductStatus::SOLD);
            })
            ->count();

        $activeAuctionsCount = Auction::query()
            ->where('seller_id', $seller->id)
            ->whereIn('status', ['LIVE', 'ACTIVE'])
            ->where('auction_ends_at', '>', now('Asia/Ho_Chi_Minh')->toIso8601String())
            ->count();

        return [
            'shop_slug' => $sellerProfile?->shop_slug,
            'wallet_balance' => $availableBalance,
            'available_balance' => $availableBalance,
            'pending_balance' => $pendingBalance,
            'escrow_holding' => $pendingBalance,
            'escrow_held_balance' => $pendingBalance,
            'revenue' => $totalRevenue,
            'total_revenue' => $totalRevenue,
            'total_sales' => $totalRevenue,
            'trust_score' => (float) ($sellerProfile?->trust_score ?? 100.0),
            'average_rating' => (float) ($sellerProfile?->average_rating ?? 0.0),
            'review_count' => (int) ($sellerProfile?->review_count ?? 0),
            'completed_orders_count' => $completedCount,
            'completed_count' => $completedCount,
            'preparing_count' => $preparingCount,
            'shipping_count' => $shippingCount,
            'cancelled_disputed_count' => $cancelledDisputedCount,
            'cancelled_orders_count' => $cancelledOrdersCount,
            'disputed_orders_count' => $disputedOrdersCount,
            'pending_shipment_count' => $ordersPendingShipment,
            'preparing_orders_count' => $ordersPreparingOnly,
            'shipping_orders_count' => $shippingCount,
            'delivered_orders_count' => $ordersDeliveredCount,
            'orders_to_process_count' => $preparingCount,
            'active_products_count' => $activeProductsCount,
            'hidden_products_count' => $productsHidden,
            'sold_out_products_count' => $soldOutProductsCount,
            'active_auctions_count' => $activeAuctionsCount,
            'action_counters' => [
                'orders_pending_shipment' => $ordersPendingShipment,
                'orders_preparing' => $ordersPreparingOnly,
                'orders_shipping' => $shippingCount,
                'orders_shipping_in_transit' => $ordersShippingOnly,
                'orders_delivered' => $ordersDeliveredCount,
                'orders_to_process' => $preparingCount,
                'orders_completed' => $completedCount,
                'orders_cancelled' => $cancelledOrdersCount,
                'orders_disputed' => $disputedOrdersCount,
                'orders_cancelled_disputed' => $cancelledDisputedCount,
                'cancellation_requests' => $cancellationRequests,
                'open_disputes' => $openDisputes,
                'products_pending_review' => $productsPendingReview,
                'products_rejected' => $productsRejected,
                'products_approved' => $productsApproved,
                'products_hidden' => $productsHidden,
                'products_sold' => $productsSold,
            ],
        ];
    }

    /**
     * List all products belonging to seller with status/tab/type filters (M-SL-02).
     */
    public function listSellerProducts(User $seller, array $filters = [], int $perPage = 12): LengthAwarePaginator
    {
        $query = Product::query()
            ->where('seller_id', $seller->id)
            ->with(['primaryImage', 'category', 'brand', 'activeAuction', 'latestAuction']);

        $allowedStatuses = array_map(
            static fn (ProductStatus $case): string => $case->value,
            ProductStatus::cases()
        );

        $applyCategoryFilter = function (string $rawFilter) use ($query, $allowedStatuses): void {
            $normalized = strtoupper(trim($rawFilter));
            if ($normalized === '' || $normalized === 'ALL') {
                return;
            }

            if (in_array($normalized, ['ACTIVE', 'ON_SALE', 'IN_STOCK', 'SELLING'], true)) {
                $query->where('status', ProductStatus::APPROVED)
                    ->where('available_quantity', '>', 0);

                return;
            }

            if (in_array($normalized, ['SOLD_OUT', 'OUT_OF_STOCK'], true)) {
                $query->where(function ($sub) {
                    $sub->where('available_quantity', '<=', 0)
                        ->orWhere('status', ProductStatus::SOLD);
                });

                return;
            }

            if ($normalized === 'AUCTION') {
                $query->where(function ($sub) {
                    $sub->where('listing_type', 'AUCTION')
                        ->orWhereHas('auctions');
                });

                return;
            }

            if (in_array($normalized, $allowedStatuses, true)) {
                $query->where('status', $normalized);

                return;
            }

            // Reject unknown filter values safely without hitting PostgreSQL CHECK errors
            $query->whereRaw('1 = 0');
        };

        $tabOrFilter = $filters['filter'] ?? $filters['tab'] ?? null;
        if (is_string($tabOrFilter) && trim($tabOrFilter) !== '') {
            $applyCategoryFilter($tabOrFilter);
        }

        if (! empty($filters['status']) && is_string($filters['status'])) {
            $applyCategoryFilter($filters['status']);
        }

        if (! empty($filters['listing_type']) && is_string($filters['listing_type'])) {
            $listingType = strtoupper(trim($filters['listing_type']));
            if ($listingType === 'AUCTION') {
                $query->where(function ($sub) {
                    $sub->where('listing_type', 'AUCTION')
                        ->orWhereHas('auctions');
                });
            } elseif ($listingType === 'FIXED_PRICE') {
                $query->where('listing_type', 'FIXED_PRICE');
            } elseif ($listingType !== 'ALL') {
                $query->whereRaw('1 = 0');
            }
        }

        if (array_key_exists('is_auction', $filters) && $filters['is_auction'] !== null && $filters['is_auction'] !== '') {
            $isAuction = filter_var($filters['is_auction'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($isAuction === true) {
                $query->where(function ($sub) {
                    $sub->where('listing_type', 'AUCTION')
                        ->orWhereHas('auctions');
                });
            } elseif ($isAuction === false) {
                $query->where('listing_type', 'FIXED_PRICE');
            }
        }

        if (! empty($filters['q']) && is_string($filters['q'])) {
            $keyword = trim($filters['q']);
            if ($keyword !== '') {
                $query->where(function ($sub) use ($keyword) {
                    $sub->where('title', 'ilike', "%{$keyword}%")
                        ->orWhere('product_code', 'ilike', "%{$keyword}%");
                });
            }
        }

        return $query->latest('id')->paginate($perPage);
    }

    /**
     * Create a new product listing (M-SL-03 / BR-PR-01 / BR-PR-03).
     */
    public function createListing(
        User $seller,
        array $data,
        array $uploadedImages = [],
        ?UploadedFile $labelImage = null,
        ?UploadedFile $verificationImage = null,
        array $defectImages = []
    ): Product {
        return DB::transaction(function () use ($seller, $data, $uploadedImages, $labelImage, $verificationImage, $defectImages) {
            $isAuction = ($data['listing_type'] ?? 'FIXED_PRICE') === 'AUCTION';

            // Enforce BR-PR-01: Auction listings are strictly single quantity (1)
            $requestedQuantity = $data['total_quantity']
                ?? $data['quantity']
                ?? $data['stock']
                ?? $data['stock_quantity']
                ?? $data['available_quantity']
                ?? 1;
            $totalQuantity = $isAuction ? 1 : max(1, (int) $requestedQuantity);
            $availableQuantity = $totalQuantity;

            // Determine initial status: PENDING_REVIEW or DRAFT
            $isSubmit = filter_var($data['submit_for_review'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $status = $isSubmit ? ProductStatus::PENDING_REVIEW : ProductStatus::DRAFT;

            $productCode = 'PRD-' . date('Y') . '-' . strtoupper(Str::random(6));
            $baseSlug = Str::slug((string) $data['title']);
            if ($baseSlug === '') {
                $baseSlug = 'san-pham';
            }
            $slug = $baseSlug . '-' . strtolower(Str::random(5));

            $resolvedBrandId = $this->resolveBrandId($data);

            $conditionPercent = isset($data['condition_percent']) && is_numeric($data['condition_percent'])
                ? max(1, min(100, (int) $data['condition_percent']))
                : null;
            $color = is_string($data['color'] ?? null)
                ? (trim($data['color']) !== '' ? mb_substr(trim($data['color']), 0, 60) : null)
                : null;

            $labelImageUrl = is_string($data['label_image_url'] ?? null)
                ? (trim($data['label_image_url']) ?: null)
                : null;
            $verificationImageUrl = is_string($data['verification_image_url'] ?? null)
                ? (trim($data['verification_image_url']) ?: null)
                : null;
            $authenticityCommitted = filter_var($data['authenticity_committed'] ?? false, FILTER_VALIDATE_BOOLEAN);

            $product = Product::create([
                'product_code' => $productCode,
                'seller_id' => $seller->id,
                'category_id' => $data['category_id'],
                'brand_id' => $resolvedBrandId,
                'title' => trim($data['title']),
                'slug' => $slug,
                'description' => trim($data['description'] ?? '') ?: 'Mô tả chi tiết sản phẩm vintage.',
                'condition' => $data['condition'],
                'condition_percent' => $conditionPercent,
                'color' => $color,
                'defect_info' => trim($data['defect_info']),
                'listing_type' => $data['listing_type'],
                'price' => (float) $data['price'],
                'total_quantity' => $totalQuantity,
                'available_quantity' => $availableQuantity,
                'verification_level' => 'UNVERIFIED',
                'status' => $status,
                'label_image_url' => $labelImageUrl,
                'verification_image_url' => $verificationImageUrl,
                'authenticity_committed' => $authenticityCommitted,
            ]);

            // Store Layer 1 verification uploads directly on products table (verification_image_url is strictly for admin moderation, never added to public product_images)
            $verificationDirty = false;
            if ($labelImage instanceof UploadedFile) {
                $labelPath = $labelImage->store("products/{$product->id}/label", 'public');
                $product->label_image_url = '/api/v1/media/' . ltrim($labelPath, '/');
                $verificationDirty = true;
            }
            if ($verificationImage instanceof UploadedFile) {
                $verificationPath = $verificationImage->store("products/{$product->id}/verification", 'public');
                $product->verification_image_url = '/api/v1/media/' . ltrim($verificationPath, '/');
                $verificationDirty = true;
            }
            if ($verificationDirty) {
                $product->save();
            }

            // Save public gallery images (UploadedFile[] or image_urls array) — never uses verification_image_url as cover image
            $this->storeProductImages($product, $uploadedImages, $data['image_urls'] ?? []);

            // Save optional defect close-up photos onto public disk with image_type = DEFECT_CLOSEUP
            $resolvedDefectFiles = $this->extractUploadedDefectImages($defectImages, $data);
            $resolvedDefectUrls = $this->extractDefectImageUrls($data);
            if ($resolvedDefectFiles !== [] || $resolvedDefectUrls !== []) {
                $this->storeDefectImages($product, $resolvedDefectFiles, $resolvedDefectUrls);
            }

            // If submitted for review immediately, create log
            if ($status === ProductStatus::PENDING_REVIEW) {
                ProductModerationLog::create([
                    'product_id' => $product->id,
                    'moderator_id' => $seller->id,
                    'action' => 'SUBMITTED',
                    'previous_status' => 'DRAFT',
                    'new_status' => 'PENDING_REVIEW',
                    'reason' => 'Người bán gửi bài đăng kiểm duyệt lần đầu.',
                ]);
            }

            // For AUCTION listings, create the corresponding Auction record in scheduled moderation state
            if ($isAuction) {
                $auctionTz = defined(Auction::class . '::AUCTION_TIMEZONE')
                    ? Auction::AUCTION_TIMEZONE
                    : 'Asia/Ho_Chi_Minh';

                $rawLaunchMode = strtoupper(trim((string) ($data['launch_mode'] ?? $data['auction_launch_mode'] ?? Auction::LAUNCH_MODE_IMMEDIATE)));
                $launchMode = in_array($rawLaunchMode, [Auction::LAUNCH_MODE_IMMEDIATE, Auction::LAUNCH_MODE_MANUAL], true)
                    ? $rawLaunchMode
                    : Auction::LAUNCH_MODE_IMMEDIATE;

                $rawDurationMinutes = $data['duration_minutes'] ?? $data['auction_duration_minutes'] ?? null;
                $explicitDurationMinutes = (is_numeric($rawDurationMinutes) && (int) $rawDurationMinutes > 0)
                    ? (int) $rawDurationMinutes
                    : null;

                $explicitSession = null;
                if (! empty($data['session_id']) && is_numeric($data['session_id'])) {
                    $explicitSession = AuctionSession::find((int) $data['session_id']);
                }

                if ($explicitSession !== null) {
                    $startsAt = ! empty($data['auction_starts_at'])
                        ? Carbon::parse($data['auction_starts_at'])->timezone($auctionTz)
                        : Carbon::parse($explicitSession->starts_at)->timezone($auctionTz);
                    $endsAt = ! empty($data['auction_ends_at'])
                        ? Carbon::parse($data['auction_ends_at'])->timezone($auctionTz)
                        : ($explicitDurationMinutes !== null
                            ? $startsAt->copy()->addMinutes($explicitDurationMinutes)
                            : Carbon::parse($explicitSession->ends_at)->timezone($auctionTz));
                } else {
                    $startsAt = ! empty($data['auction_starts_at'])
                        ? Carbon::parse($data['auction_starts_at'])->timezone($auctionTz)
                        : now($auctionTz);

                    if (! empty($data['auction_ends_at'])) {
                        $endsAt = Carbon::parse($data['auction_ends_at'])->timezone($auctionTz);
                    } else {
                        $endsAt = $startsAt->copy()->addMinutes($explicitDurationMinutes ?? 15);
                    }
                }

                $computedDurationMinutes = (int) round($startsAt->diffInMinutes($endsAt, false));
                $durationMinutes = $explicitDurationMinutes ?? ($computedDurationMinutes > 0 ? $computedDurationMinutes : 15);

                if (! $endsAt->gt($startsAt)) {
                    $endsAt = $startsAt->copy()->addMinutes($durationMinutes);
                }

                $session = $explicitSession ?? $this->resolveOrCreateAuctionSession(
                    seller: $seller,
                    startsAt: $startsAt,
                    endsAt: $endsAt,
                    defaultMinIncrement: max(1000.0, (float) ($data['min_bid_increment'] ?? 20000.0)),
                    auctionTz: $auctionTz,
                );

                $rawStartingPrice = $data['starting_price'] ?? $data['price'] ?? 1000.0;
                $startingPrice = max(1000.0, (float) $rawStartingPrice);

                $rawMinIncrement = $data['min_bid_increment'] ?? 10000.0;
                $minBidIncrement = is_numeric($rawMinIncrement) && (float) $rawMinIncrement > 0
                    ? (float) $rawMinIncrement
                    : 10000.0;

                $reservePrice = null;
                if (isset($data['reserve_price']) && is_numeric($data['reserve_price'])) {
                    $candidateReserve = (float) $data['reserve_price'];
                    if ($candidateReserve >= $startingPrice) {
                        $reservePrice = $candidateReserve;
                    }
                }

                Auction::create([
                    'auction_code' => 'AUC-' . date('Y') . '-' . strtoupper(Str::random(8)),
                    'session_id' => (int) $session->id,
                    'seller_id' => (int) $seller->id,
                    'product_id' => (int) $product->id,
                    'starting_price' => $startingPrice,
                    'min_bid_increment' => $minBidIncrement,
                    'reserve_price' => $reservePrice,
                    'current_highest_bid' => $startingPrice,
                    'bid_count' => 0,
                    'watch_count' => 0,
                    'auction_starts_at' => $startsAt,
                    'auction_ends_at' => $endsAt,
                    'launch_mode' => $launchMode,
                    'duration_minutes' => $durationMinutes,
                    'extended_count' => 0,
                    'closed_early_by_seller' => false,
                    'status' => 'SCHEDULED',
                ]);
            }

            return $product->load(['images', 'primaryImage', 'category', 'brand', 'latestAuction']);
        });
    }

    /**
     * Update listing or resubmit a rejected listing (M-SL-04 / BR-PR-05 / DEC-05).
     *
     * @throws RolePermissionDeniedException
     * @throws InvalidStateTransitionException
     */
    public function updateOrResubmitListing(User $seller, Product $product, array $data, array $uploadedImages = [], array $defectImages = []): Product
    {
        if ($product->seller_id !== $seller->id) {
            throw new RolePermissionDeniedException('Bạn không có quyền chỉnh sửa bài đăng này.');
        }

        if ($product->isLockedAuctionListing()) {
            throw new InvalidStateTransitionException('Sản phẩm đấu giá đã đăng không thể chỉnh sửa hoặc ẩn.');
        }

        // BR-PR-05: Lock editing if sold, in active order, or live auction with bids
        $productStatus = $product->status instanceof ProductStatus ? $product->status->value : (string) $product->status;
        if ($productStatus === 'SOLD') {
            throw new InvalidStateTransitionException('Không thể chỉnh sửa sản phẩm đã bán thành công (BR-PR-05).');
        }

        $hasActiveOrders = $product->orderItems()->whereHas('order', function ($query) {
            $query->whereIn('order_status', ['PENDING_PAYMENT', 'PAID', 'PREPARING', 'SHIPPED', 'DELIVERED']);
        })->exists();

        if ($hasActiveOrders) {
            throw new InvalidStateTransitionException('Không thể chỉnh sửa sản phẩm đang có đơn hàng đang xử lý hoặc giao hàng (BR-PR-05).');
        }

        $hasLiveAuctionWithBids = $product->auctions()
            ->where('status', 'LIVE')
            ->where('bid_count', '>', 0)
            ->exists();

        if ($hasLiveAuctionWithBids) {
            throw new InvalidStateTransitionException('Không thể chỉnh sửa sản phẩm trong phiên đấu giá trực tiếp đã có người đặt giá (BR-PR-05).');
        }

        return DB::transaction(function () use ($seller, $product, $data, $uploadedImages, $defectImages, $productStatus) {
            // Update Core Fields
            if (isset($data['title'])) {
                $product->title = trim($data['title']);
            }
            if (isset($data['category_id'])) {
                $product->category_id = $data['category_id'];
            }
            if (array_key_exists('brand_id', $data) || array_key_exists('brand_name', $data)) {
                $resolvedBrandId = $this->resolveBrandId($data);
                if ($resolvedBrandId !== null || array_key_exists('brand_id', $data)) {
                    $product->brand_id = $resolvedBrandId;
                }
            }
            if (isset($data['description'])) {
                $product->description = $data['description'];
            }
            if (isset($data['condition'])) {
                $product->condition = $data['condition'];
            }
            if (array_key_exists('condition_percent', $data)) {
                $product->condition_percent = is_numeric($data['condition_percent'])
                    ? max(1, min(100, (int) $data['condition_percent']))
                    : null;
            }
            if (array_key_exists('color', $data)) {
                $trimmedColor = is_string($data['color']) ? trim($data['color']) : '';
                $product->color = $trimmedColor !== '' ? mb_substr($trimmedColor, 0, 60) : null;
            }
            if (isset($data['defect_info'])) {
                $product->defect_info = trim($data['defect_info']);
            }
            if (isset($data['price'])) {
                $product->price = (float) $data['price'];
            }

            $quantityInput = $data['total_quantity']
                ?? $data['stock_quantity']
                ?? $data['available_quantity']
                ?? $data['quantity']
                ?? $data['stock']
                ?? null;

            if ($product->listing_type === 'AUCTION') {
                $product->total_quantity = 1;
                $product->available_quantity = 1;
            } elseif ($quantityInput !== null) {
                $qty = max(1, (int) $quantityInput);
                $product->total_quantity = $qty;
                $product->available_quantity = $qty;
            }

            // Save new images if provided
            if (! empty($uploadedImages) || ! empty($data['image_urls'])) {
                $this->storeProductImages($product, $uploadedImages, $data['image_urls'] ?? []);
            }

            // Save new defect close-up photos if provided
            $resolvedDefectFiles = $this->extractUploadedDefectImages($defectImages, $data);
            $resolvedDefectUrls = $this->extractDefectImageUrls($data);
            if ($resolvedDefectFiles !== [] || $resolvedDefectUrls !== []) {
                $this->storeDefectImages($product, $resolvedDefectFiles, $resolvedDefectUrls);
            }

            // DEC-05: Resubmit flow if requested
            if (! empty($data['submit_for_review'])) {
                $product->status = ProductStatus::PENDING_REVIEW;
                $product->rejection_reason = null; // Clear rejection reason upon resubmit

                ProductModerationLog::create([
                    'product_id' => $product->id,
                    'moderator_id' => $seller->id,
                    'action' => 'SUBMITTED',
                    'previous_status' => $productStatus,
                    'new_status' => 'PENDING_REVIEW',
                    'reason' => 'Người bán chỉnh sửa và gửi duyệt lại bài đăng.',
                ]);
            }

            $product->save();

            return $product->fresh(['images', 'primaryImage', 'category', 'brand', 'activeAuction', 'latestAuction']);
        });
    }

    /**
     * Change product status by seller (APPROVED <-> HIDDEN, ARCHIVED, DRAFT).
     */
    public function changeSellerListingStatus(User $seller, Product $product, string $targetStatus): Product
    {
        return $this->quickUpdateSellerProduct($seller, $product, ['status' => $targetStatus]);
    }

    /**
     * Quick-update seller product visibility (APPROVED <-> HIDDEN / ARCHIVED / DRAFT), price, or stock quantity.
     *
     * @throws RolePermissionDeniedException
     * @throws InvalidStateTransitionException
     */
    public function quickUpdateSellerProduct(User $seller, Product $product, array $payload): Product
    {
        if ($product->seller_id !== $seller->id) {
            throw new RolePermissionDeniedException('Bạn không có quyền thay đổi sản phẩm này.');
        }

        if ($product->isLockedAuctionListing()) {
            throw new InvalidStateTransitionException('Sản phẩm đấu giá đã đăng không thể chỉnh sửa hoặc ẩn.');
        }

        $currentStatus = $product->status instanceof ProductStatus
            ? $product->status->value
            : (string) $product->status;

        $hasLiveAuctionWithBids = $product->auctions()
            ->whereIn('status', ['LIVE', 'ACTIVE'])
            ->where('bid_count', '>', 0)
            ->exists();

        if ($hasLiveAuctionWithBids) {
            throw new InvalidStateTransitionException('Không thể thay đổi sản phẩm đang trong phiên đấu giá đã có lượt đặt giá.');
        }

        return DB::transaction(function () use ($product, $payload, $currentStatus) {
            $lockedProduct = Product::where('id', $product->id)->lockForUpdate()->firstOrFail();

            if (! empty($payload['status'])) {
                $targetStatus = strtoupper(trim((string) $payload['status']));

                if ($targetStatus === ProductStatus::APPROVED->value && in_array($currentStatus, ['REJECTED', 'PENDING_REVIEW'], true)) {
                    throw new InvalidStateTransitionException('Sản phẩm đang chờ duyệt hoặc bị từ chối không thể tự chuyển sang Đang hiển thị.');
                }

                if ($currentStatus === ProductStatus::SOLD->value && $targetStatus === ProductStatus::APPROVED->value && (int) $lockedProduct->available_quantity <= 0) {
                    throw new InvalidStateTransitionException('Sản phẩm đã bán hết, vui lòng cập nhật tồn kho trước khi hiện lại.');
                }

                $lockedProduct->status = ProductStatus::from($targetStatus);
            }

            if (array_key_exists('price', $payload) && $payload['price'] !== null) {
                $lockedProduct->price = round((float) $payload['price'], 2);
            }

            $quantityInput = $payload['available_quantity']
                ?? $payload['stock_quantity']
                ?? $payload['total_quantity']
                ?? null;

            if ($quantityInput !== null) {
                if ($lockedProduct->listing_type === 'AUCTION') {
                    $qty = max(0, min(1, (int) $quantityInput));
                    $lockedProduct->available_quantity = $qty;
                    $lockedProduct->total_quantity = max(1, (int) $lockedProduct->total_quantity);
                } else {
                    $qty = max(0, (int) $quantityInput);
                    $lockedProduct->available_quantity = $qty;
                    if ($qty > (int) $lockedProduct->total_quantity) {
                        $lockedProduct->total_quantity = $qty;
                    }
                    if ($qty > 0 && $lockedProduct->status === ProductStatus::SOLD) {
                        $lockedProduct->status = ProductStatus::APPROVED;
                    }
                }
            }

            $lockedProduct->save();

            return $lockedProduct->fresh(['images', 'primaryImage', 'category', 'brand', 'activeAuction', 'latestAuction']);
        });
    }

    /**
     * Manually launch an approved SCHEDULED auction by its seller.
     *
     * @throws RolePermissionDeniedException
     * @throws InvalidStateTransitionException
     */
    public function startSellerAuction(User $seller, int $productId): Auction
    {
        $result = DB::transaction(function () use ($seller, $productId): array {
            $product = Product::query()
                ->where('id', $productId)
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $product->seller_id !== (int) $seller->id) {
                throw new RolePermissionDeniedException('Bạn không có quyền mở phiên đấu giá cho sản phẩm này.');
            }

            if (strtoupper((string) $product->listing_type) !== 'AUCTION') {
                throw new InvalidStateTransitionException('Sản phẩm này không thuộc hình thức đấu giá.');
            }

            $productStatus = $product->status instanceof ProductStatus
                ? $product->status->value
                : (string) $product->status;

            if (strtoupper($productStatus) !== ProductStatus::APPROVED->value) {
                throw new InvalidStateTransitionException('Sản phẩm phải ở trạng thái đã duyệt (APPROVED) mới có thể mở phiên đấu giá.');
            }

            $auction = Auction::query()
                ->where('product_id', $product->id)
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if ($auction === null) {
                throw new InvalidStateTransitionException('Không tìm thấy phiên đấu giá tương ứng cho sản phẩm này.');
            }

            $auctionStatus = $auction->status instanceof AuctionStatus
                ? $auction->status->value
                : (string) $auction->status;

            if (strtoupper($auctionStatus) !== AuctionStatus::SCHEDULED->value) {
                throw new InvalidStateTransitionException('Phiên đấu giá không ở trạng thái chờ mở (SCHEDULED).');
            }

            $durationMinutes = (int) ($auction->duration_minutes ?? 0);
            if ($durationMinutes <= 0 && $auction->auction_starts_at && $auction->auction_ends_at) {
                $computedMinutes = (int) round(
                    Carbon::parse($auction->auction_starts_at)
                        ->diffInMinutes(Carbon::parse($auction->auction_ends_at), false)
                );
                if ($computedMinutes > 0) {
                    $durationMinutes = $computedMinutes;
                }
            }
            if ($durationMinutes <= 0) {
                $durationMinutes = 15;
            }

            $activatedAt = now(Auction::AUCTION_TIMEZONE);
            $auction->status = AuctionStatus::LIVE;
            $auction->auction_starts_at = $activatedAt;
            $auction->auction_ends_at = $activatedAt->copy()->addMinutes($durationMinutes);
            $auction->duration_minutes = $durationMinutes;
            $auction->save();

            return [
                'product' => $product,
                'auction' => $auction->fresh(['product']),
            ];
        });

        $this->clearMarketplaceCaches($result['product'], $result['auction']);

        return $result['auction'];
    }

    /**
     * Invalidate marketplace feed, product listing, and auction caches immediately after auction launch.
     */
    protected function clearMarketplaceCaches(Product $product, ?Auction $auction = null): void
    {
        try {
            $cacheKeys = [
                'home_feed',
                'home:feed',
                'home:auctions',
                'home:live_auctions',
                'api:home',
                'api:v1:home',
                'products:latest',
                'products:featured',
                'products:list',
                'catalog:taxonomy',
                'auctions:live',
                'auctions:list',
                'auctions:hub',
                'auctions:upcoming',
                "product:{$product->id}",
                "products:{$product->id}",
            ];

            if ($auction !== null) {
                $cacheKeys[] = "auction:{$auction->id}";
                $cacheKeys[] = "auctions:{$auction->id}";
            }

            foreach ($cacheKeys as $key) {
                Cache::forget($key);
            }

            if (Cache::getStore() instanceof \Illuminate\Cache\TaggableStore) {
                Cache::tags(['home', 'products', 'auctions', 'catalog'])->flush();
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * Resolve an active/upcoming AuctionSession or create a valid default session when none exists.
     */
    protected function resolveOrCreateAuctionSession(
        User $seller,
        Carbon $startsAt,
        Carbon $endsAt,
        float $defaultMinIncrement,
        string $auctionTz
    ): AuctionSession {
        $now = now($auctionTz);

        $session = AuctionSession::query()
            ->where('status', 'ACTIVE')
            ->where('ends_at', '>', $now)
            ->orderBy('starts_at')
            ->orderByDesc('id')
            ->first();

        if ($session !== null) {
            return $session;
        }

        $fallbackSession = AuctionSession::query()
            ->orderByRaw("CASE WHEN status = 'ACTIVE' THEN 0 ELSE 1 END")
            ->latest('id')
            ->first();

        if ($fallbackSession !== null) {
            return $fallbackSession;
        }

        $sessionStartsAt = $startsAt->copy();
        $minSessionEndsAt = $sessionStartsAt->copy()->addDays(7);
        $sessionEndsAt = $endsAt->gt($minSessionEndsAt)
            ? $endsAt->copy()
            : $minSessionEndsAt;

        return AuctionSession::create([
            'session_code' => 'SES-' . $now->format('Ymd') . '-' . strtoupper(Str::random(6)),
            'title' => 'Phiên đấu giá mặc định ' . $now->format('d/m/Y'),
            'starts_at' => $sessionStartsAt,
            'ends_at' => $sessionEndsAt,
            'default_min_increment' => max(1000.0, $defaultMinIncrement),
            'status' => 'ACTIVE',
            'created_by' => $seller->id,
        ]);
    }

    /**
     * Resolve brand_id from explicit brand_id or find/create a Brand by custom brand_name.
     *
     * @param  array<string, mixed>  $data
     */
    protected function resolveBrandId(array $data): ?int
    {
        if (! empty($data['brand_id']) && is_numeric($data['brand_id']) && (int) $data['brand_id'] > 0) {
            return (int) $data['brand_id'];
        }

        $rawBrandName = $data['brand_name'] ?? null;
        if (! is_string($rawBrandName)) {
            return null;
        }

        $cleanName = trim((string) preg_replace('/\s+/', ' ', $rawBrandName));
        if ($cleanName === '') {
            return null;
        }

        $existing = Brand::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($cleanName, 'UTF-8')])
            ->first();

        if ($existing) {
            return (int) $existing->id;
        }

        $baseSlug = Str::slug($cleanName);
        if ($baseSlug === '') {
            $baseSlug = 'brand';
        }

        $slug = $baseSlug;
        $suffix = 1;
        while (Brand::where('slug', $slug)->exists()) {
            $slug = "{$baseSlug}-{$suffix}";
            $suffix++;
        }

        $brand = Brand::create([
            'name' => $cleanName,
            'slug' => $slug,
            'is_active' => true,
        ]);

        return (int) $brand->id;
    }

    /**
     * Helper to store product images into database and local storage disk.
     */
    protected function storeProductImages(Product $product, array $uploadedImages, array $imageUrls = []): void
    {
        $order = (int) $product->images()->max('sort_order');
        $hasPrimary = $product->images()->where('is_primary', true)->exists();

        // 1. Process Uploaded Files
        foreach ($uploadedImages as $index => $file) {
            if ($file instanceof UploadedFile) {
                $path = $file->store("products/{$product->id}", 'public');
                $url = '/api/v1/media/' . ltrim($path, '/');

                ProductImage::create([
                    'product_id' => $product->id,
                    'image_url' => $url,
                    'image_type' => 'GALLERY',
                    'is_primary' => (! $hasPrimary && $index === 0),
                    'sort_order' => ++$order,
                    'file_size_bytes' => (int) ($file->getSize() ?: 0),
                ]);

                if (! $hasPrimary && $index === 0) {
                    $hasPrimary = true;
                }
            }
        }

        // 2. Process Direct Image URLs
        foreach ($imageUrls as $index => $url) {
            ProductImage::create([
                'product_id' => $product->id,
                'image_url' => $url,
                'image_type' => 'GALLERY',
                'is_primary' => (! $hasPrimary && $index === 0),
                'sort_order' => ++$order,
                'file_size_bytes' => 1024,
            ]);

            if (! $hasPrimary && $index === 0) {
                $hasPrimary = true;
            }
        }
    }

    /**
     * Collect uploaded defect close-up files from explicit parameter, validated data, or active HTTP request.
     *
     * @param  array<int, UploadedFile>  $explicitFiles
     * @param  array<string, mixed>  $data
     * @return array<int, UploadedFile>
     */
    protected function extractUploadedDefectImages(array $explicitFiles, array $data): array
    {
        $collected = [];
        $seenIds = [];

        $appendCandidate = static function (mixed $candidate) use (&$collected, &$seenIds): void {
            if ($candidate instanceof UploadedFile) {
                $objId = spl_object_id($candidate);
                if (! isset($seenIds[$objId])) {
                    $seenIds[$objId] = true;
                    $collected[] = $candidate;
                }
            } elseif (is_array($candidate)) {
                foreach ($candidate as $item) {
                    if ($item instanceof UploadedFile) {
                        $objId = spl_object_id($item);
                        if (! isset($seenIds[$objId])) {
                            $seenIds[$objId] = true;
                            $collected[] = $item;
                        }
                    }
                }
            }
        };

        $appendCandidate($explicitFiles);
        $appendCandidate($data['defect_images'] ?? null);
        $appendCandidate($data['defect_photos'] ?? null);

        if (function_exists('request') && request() !== null) {
            $req = request();
            $appendCandidate($req->file('defect_images'));
            $appendCandidate($req->file('defect_photos'));
            $appendCandidate($req->file('defect_image'));
        }

        return array_slice($collected, 0, 5);
    }

    /**
     * Collect string defect image URLs from payload if provided.
     *
     * @param  array<string, mixed>  $data
     * @return array<int, string>
     */
    protected function extractDefectImageUrls(array $data): array
    {
        $urls = [];
        $raw = $data['defect_image_urls'] ?? [];
        if (is_array($raw)) {
            foreach ($raw as $url) {
                if (is_string($url) && trim($url) !== '') {
                    $urls[] = trim($url);
                }
            }
        }

        return array_slice(array_values(array_unique($urls)), 0, 5);
    }

    /**
     * Store defect close-up photos onto public disk and persist as DEFECT_CLOSEUP records in product_images.
     *
     * @param  array<int, UploadedFile>  $defectFiles
     * @param  array<int, string>  $defectUrls
     */
    protected function storeDefectImages(Product $product, array $defectFiles, array $defectUrls = []): void
    {
        $order = (int) $product->images()->max('sort_order');

        foreach ($defectFiles as $file) {
            if ($file instanceof UploadedFile) {
                $path = $file->store("products/{$product->id}/defects", 'public');
                $url = '/api/v1/media/' . ltrim($path, '/');

                ProductImage::create([
                    'product_id' => $product->id,
                    'image_url' => $url,
                    'image_type' => 'DEFECT_CLOSEUP',
                    'is_primary' => false,
                    'sort_order' => ++$order,
                    'file_size_bytes' => (int) ($file->getSize() ?: 0),
                ]);
            }
        }

        foreach ($defectUrls as $url) {
            ProductImage::create([
                'product_id' => $product->id,
                'image_url' => $url,
                'image_type' => 'DEFECT_CLOSEUP',
                'is_primary' => false,
                'sort_order' => ++$order,
                'file_size_bytes' => 1024,
            ]);
        }
    }
}
