<?php

namespace App\Services\Product;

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
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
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

        // Action & Quick Counters
        $ordersPendingShipment = Order::query()
            ->where('seller_id', $seller->id)
            ->whereIn('order_status', [OrderStatus::PAID, OrderStatus::CONFIRMED])
            ->count();

        $ordersPreparingCount = Order::query()
            ->where('seller_id', $seller->id)
            ->where('order_status', OrderStatus::PREPARING)
            ->count();

        $ordersShippingCount = Order::query()
            ->where('seller_id', $seller->id)
            ->whereIn('order_status', [OrderStatus::SHIPPING, OrderStatus::SHIPPED])
            ->count();

        $ordersDeliveredCount = Order::query()
            ->where('seller_id', $seller->id)
            ->where('order_status', OrderStatus::DELIVERED)
            ->count();

        $ordersToProcessCount = $ordersPendingShipment + $ordersPreparingCount;

        $totalRevenue = (float) Order::query()
            ->where('seller_id', $seller->id)
            ->where('order_status', OrderStatus::COMPLETED)
            ->sum('seller_net_amount');

        $cancellationRequests = Order::query()
            ->where('seller_id', $seller->id)
            ->where('order_status', OrderStatus::PREPARING)
            ->where('cancellation_requested', true)
            ->count();

        $openDisputes = Order::query()
            ->where('seller_id', $seller->id)
            ->where('dispute_status', 'OPEN')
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
            'wallet_balance' => (float) ($sellerProfile?->wallet_balance ?? 0.0),
            'available_balance' => (float) ($sellerProfile?->wallet_balance ?? 0.0),
            'escrow_held_balance' => (float) ($sellerProfile?->escrow_held_balance ?? 0.0),
            'total_revenue' => $totalRevenue,
            'total_sales' => max($totalRevenue, (float) ($sellerProfile?->total_sales ?? 0.0)),
            'trust_score' => (float) ($sellerProfile?->trust_score ?? 100.0),
            'average_rating' => (float) ($sellerProfile?->average_rating ?? 0.0),
            'review_count' => (int) ($sellerProfile?->review_count ?? 0),
            'completed_orders_count' => (int) ($sellerProfile?->completed_orders_count ?? 0),
            'pending_shipment_count' => $ordersPendingShipment,
            'preparing_orders_count' => $ordersPreparingCount,
            'shipping_orders_count' => $ordersShippingCount,
            'delivered_orders_count' => $ordersDeliveredCount,
            'orders_to_process_count' => $ordersToProcessCount,
            'active_products_count' => $activeProductsCount,
            'hidden_products_count' => $productsHidden,
            'sold_out_products_count' => $soldOutProductsCount,
            'active_auctions_count' => $activeAuctionsCount,
            'action_counters' => [
                'orders_pending_shipment' => $ordersPendingShipment,
                'orders_preparing' => $ordersPreparingCount,
                'orders_shipping' => $ordersShippingCount,
                'orders_delivered' => $ordersDeliveredCount,
                'orders_to_process' => $ordersToProcessCount,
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
        ?UploadedFile $verificationImage = null
    ): Product {
        return DB::transaction(function () use ($seller, $data, $uploadedImages, $labelImage, $verificationImage) {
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

            // For AUCTION listings, create the corresponding Auction record in pending/scheduled moderation state
            if ($isAuction) {
                $auctionTz = defined(Auction::class . '::AUCTION_TIMEZONE')
                    ? Auction::AUCTION_TIMEZONE
                    : 'Asia/Ho_Chi_Minh';
                $sessionId = null;

                if (! empty($data['session_id'])) {
                    $session = AuctionSession::findOrFail($data['session_id']);
                    $sessionId = $session->id;
                    $startsAt = Carbon::parse($session->starts_at)->timezone($auctionTz);
                    $endsAt = Carbon::parse($session->ends_at)->timezone($auctionTz);
                } else {
                    $startsAt = ! empty($data['auction_starts_at'])
                        ? Carbon::parse($data['auction_starts_at'])->timezone($auctionTz)
                        : now($auctionTz);

                    if (! empty($data['auction_ends_at'])) {
                        $endsAt = Carbon::parse($data['auction_ends_at'])->timezone($auctionTz);
                    } else {
                        $durationMinutes = max(1, (int) ($data['auction_duration_minutes'] ?? 15));
                        $endsAt = $startsAt->copy()->addMinutes($durationMinutes);
                    }

                    if (! $endsAt->gt($startsAt)) {
                        $endsAt = $startsAt->copy()->addMinutes(15);
                    }
                }

                $startingPrice = (float) ($data['starting_price'] ?? $data['price']);
                $auctionStatus = 'SCHEDULED';
                if (enum_exists(\App\Enums\AuctionStatus::class) && is_subclass_of(\App\Enums\AuctionStatus::class, \BackedEnum::class)) {
                    $statusCases = [];
                    foreach (\App\Enums\AuctionStatus::cases() as $case) {
                        $statusCases[strtoupper((string) $case->value)] = $case->value;
                    }
                    foreach (['PENDING_REVIEW', 'PENDING', 'PENDING_APPROVAL', 'SCHEDULED'] as $candidateStatus) {
                        if (isset($statusCases[$candidateStatus])) {
                            $auctionStatus = $statusCases[$candidateStatus];
                            break;
                        }
                    }
                }

                Auction::create([
                    'auction_code' => 'AUC-' . date('Y') . '-' . strtoupper(Str::random(8)),
                    'session_id' => $sessionId,
                    'seller_id' => $seller->id,
                    'product_id' => $product->id,
                    'starting_price' => $startingPrice,
                    'current_highest_bid' => $startingPrice,
                    'reserve_price' => isset($data['reserve_price']) ? (float) $data['reserve_price'] : null,
                    'min_bid_increment' => (float) ($data['min_bid_increment'] ?? 10000.0),
                    'buy_now_price' => isset($data['buy_now_price']) ? (float) $data['buy_now_price'] : null,
                    'auction_starts_at' => $startsAt,
                    'auction_ends_at' => $endsAt,
                    'original_ends_at' => $endsAt,
                    'status' => $auctionStatus,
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
    public function updateOrResubmitListing(User $seller, Product $product, array $data, array $uploadedImages = []): Product
    {
        if ($product->seller_id !== $seller->id) {
            throw new RolePermissionDeniedException('Bạn không có quyền chỉnh sửa bài đăng này.');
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

        return DB::transaction(function () use ($seller, $product, $data, $uploadedImages, $productStatus) {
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
}
