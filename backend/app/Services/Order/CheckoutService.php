<?php

namespace App\Services\Order;

use App\Enums\AuctionStatus;
use App\Enums\DisputeStatus;
use App\Enums\EscrowStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductStatus;
use App\Exceptions\CheckoutOutOfStockException;
use App\Exceptions\IdempotencyConflictException;
use App\Exceptions\InvalidStateTransitionException;
use App\Exceptions\ProductOutOfStockException;
use App\Exceptions\RolePermissionDeniedException;
use App\Exceptions\SelfTransactionForbiddenException;
use App\Models\Auction;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Notification;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use App\Models\UserAddress;
use App\Services\Auction\AuctionLifecycleService;
use App\Services\Governance\PlatformConfigService;
use Carbon\Carbon;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CheckoutService
{
    public const SHIPPING_METHOD_FAST = 'FAST';

    public const SHIPPING_METHOD_EXPRESS = 'EXPRESS';

    public const SHIPPING_FEE_FAST = 25000.00;

    public const SHIPPING_FEE_EXPRESS = 55000.00;

    public const VOUCHER_IZI30K = 'IZI30K';

    public const VOUCHER_FREESHIP = 'FREESHIP';

    public const VOUCHER_IZI30K_AMOUNT = 30000.00;

    public function __construct(
        protected PlatformConfigService $platformConfig
    ) {}

    /**
     * Resolve and normalize shipping method (defaults to FAST).
     */
    protected function resolveShippingMethod(?string $raw): string
    {
        $normalized = strtoupper(trim((string) ($raw ?? '')));

        return $normalized === self::SHIPPING_METHOD_EXPRESS
            ? self::SHIPPING_METHOD_EXPRESS
            : self::SHIPPING_METHOD_FAST;
    }

    /**
     * Resolve fixed shipping fee by shipping method.
     */
    protected function resolveShippingFee(string $shippingMethod): float
    {
        return $shippingMethod === self::SHIPPING_METHOD_EXPRESS
            ? self::SHIPPING_FEE_EXPRESS
            : self::SHIPPING_FEE_FAST;
    }

    /**
     * Resolve and normalize payment method (VNPAY, BANK_TRANSFER, VIETQR, COD).
     */
    protected function resolvePaymentMethod(?string $raw): string
    {
        $normalized = strtoupper(trim((string) ($raw ?? 'VIETQR')));
        if (! in_array($normalized, ['COD', 'VIETQR', 'BANK_TRANSFER', 'VNPAY'], true)) {
            return 'VIETQR';
        }

        return $normalized;
    }

    /**
     * Resolve and validate optional demo voucher code (case-insensitive: IZI30K, FREESHIP).
     *
     * @throws ValidationException
     */
    protected function resolveVoucherCode(?string $raw): ?string
    {
        $normalized = strtoupper(trim((string) ($raw ?? '')));
        if ($normalized === '') {
            return null;
        }

        if (! in_array($normalized, [self::VOUCHER_IZI30K, self::VOUCHER_FREESHIP], true)) {
            throw ValidationException::withMessages([
                'voucher_code' => ['Mã ưu đãi không hợp lệ. Vui lòng thử mã IZI30K hoặc FREESHIP.'],
            ]);
        }

        return $normalized;
    }

    /**
     * Compute order-level shipping fee, discount amount, and final total amount.
     *
     * @return array{
     *     item_subtotal: float,
     *     shipping_fee: float,
     *     protection_fee_rate: float,
     *     protection_fixed_fee: float,
     *     buyer_protection_fee: float,
     *     discount_amount: float,
     *     total_amount: float,
     *     seller_net_amount: float
     * }
     */
    protected function calculateOrderFinancials(
        float $itemSubtotal,
        float $shippingFee,
        ?string $voucherCode,
        float &$remainingOrderVoucherBudget
    ): array {
        $fees = $this->platformConfig->calculateBuyerProtectionFee($itemSubtotal);
        $subtotal = round((float) $fees['item_subtotal'], 2);
        $protectionFee = round((float) $fees['buyer_protection_fee'], 2);
        $cleanShippingFee = round(max(0.0, $shippingFee), 2);
        $grossBeforeDiscount = round($subtotal + $cleanShippingFee + $protectionFee, 2);

        $discountAmount = 0.0;
        if ($voucherCode === self::VOUCHER_FREESHIP) {
            $discountAmount = round(min($cleanShippingFee, $grossBeforeDiscount), 2);
        } elseif ($voucherCode === self::VOUCHER_IZI30K) {
            $discountAmount = round(min($remainingOrderVoucherBudget, $grossBeforeDiscount), 2);
            $remainingOrderVoucherBudget = round(max(0.0, $remainingOrderVoucherBudget - $discountAmount), 2);
        }

        $totalAmount = round(max(0.0, $grossBeforeDiscount - $discountAmount), 2);

        return [
            'item_subtotal' => $subtotal,
            'shipping_fee' => $cleanShippingFee,
            'protection_fee_rate' => (float) $fees['protection_fee_rate'],
            'protection_fixed_fee' => (float) $fees['protection_fixed_fee'],
            'buyer_protection_fee' => $protectionFee,
            'discount_amount' => $discountAmount,
            'total_amount' => $totalAmount,
            'seller_net_amount' => round((float) $fees['seller_net_amount'], 2),
        ];
    }

    /**
     * Preview checkout breakdown enforcing DEC-04 Buyer Protection Fee, shipping fee, and demo voucher calculation (M-OR-01).
     * Never trusts client-provided prices or fee totals (NFR-SEC-03).
     *
     * @throws ValidationException
     * @throws SelfTransactionForbiddenException
     * @throws InvalidStateTransitionException
     * @throws ProductOutOfStockException
     */
    public function previewCheckout(User $buyer, array $payload): array
    {
        $source = strtoupper($payload['source'] ?? 'CART');
        $shippingMethod = $this->resolveShippingMethod($payload['shipping_method'] ?? null);
        $shippingFeePerOrder = $this->resolveShippingFee($shippingMethod);
        $paymentMethod = $this->resolvePaymentMethod($payload['payment_method'] ?? null);
        $voucherCode = $this->resolveVoucherCode($payload['voucher_code'] ?? null);
        $note = isset($payload['note']) && trim((string) $payload['note']) !== ''
            ? trim((string) $payload['note'])
            : null;

        // 1. Resolve Address (supports both address_id and shipping_address_id)
        $addressId = $payload['address_id'] ?? $payload['shipping_address_id'] ?? null;
        $address = null;
        if (! empty($addressId)) {
            $address = UserAddress::where('id', $addressId)
                ->where('user_id', $buyer->id)
                ->first();
        }
        if (! $address) {
            $address = $buyer->addresses()->where('is_default', true)->first()
                ?? $buyer->addresses()->first();
        }

        // 2. Resolve Items
        $itemsToCheckout = [];
        if ($source === 'AUCTION') {
            $auctionId = (int) ($payload['auction_id'] ?? 0);
            $auction = Auction::with(['product.primaryImage', 'product.images', 'product.seller.profile', 'product.seller.sellerProfile'])
                ->findOrFail($auctionId);

            if ((int) $auction->seller_id === (int) $buyer->id) {
                throw new SelfTransactionForbiddenException('Bạn không thể mua sản phẩm do chính mình đăng bán');
            }
            if ((int) $auction->winner_id !== (int) $buyer->id) {
                throw new RolePermissionDeniedException('Bạn không phải người thắng của phiên đấu giá này.');
            }
            $product = $auction->product;
            if (! $product) {
                throw new ProductOutOfStockException('Sản phẩm đấu giá không còn tồn tại.');
            }

            $winningPrice = round(
                (float) ((float) $auction->current_highest_bid > 0 ? $auction->current_highest_bid : $auction->starting_price),
                2
            );

            $itemsToCheckout[] = [
                'product' => $product,
                'quantity' => 1,
                'unit_price' => $winningPrice,
                'seller_id' => $auction->seller_id,
            ];
        } elseif ($source === 'BUY_NOW') {
            $productId = (int) ($payload['product_id'] ?? 0);
            $qty = max(1, (int) ($payload['quantity'] ?? 1));

            $product = Product::with(['primaryImage', 'images', 'seller.profile', 'seller.sellerProfile'])->findOrFail($productId);

            if ($product->seller_id === $buyer->id) {
                throw new SelfTransactionForbiddenException('Bạn không thể mua sản phẩm do chính mình đăng bán');
            }

            $productStatus = $product->status instanceof ProductStatus ? $product->status->value : (string) $product->status;
            if ($product->listing_type !== 'FIXED_PRICE') {
                throw new InvalidStateTransitionException("Sản phẩm '{$product->title}' là sản phẩm đấu giá, không khả dụng để mua ngay.");
            }
            if ($product->is_sold_out) {
                throw new ProductOutOfStockException('Sản phẩm đã bán hết');
            }
            if ($productStatus !== 'APPROVED') {
                throw new InvalidStateTransitionException("Sản phẩm '{$product->title}' hiện chưa được phê duyệt để mua ngay.");
            }

            if (! $product->hasSufficientStock($qty)) {
                throw new ProductOutOfStockException("Sản phẩm '{$product->title}' không đủ tồn kho (Còn lại: {$product->available_quantity}).");
            }

            $itemsToCheckout[] = [
                'product' => $product,
                'quantity' => $qty,
                'unit_price' => (float) $product->price,
                'seller_id' => $product->seller_id,
            ];
        } else {
            // Source is CART
            $cart = Cart::firstOrCreate(['user_id' => $buyer->id]);
            $cartQuery = CartItem::where('cart_id', $cart->id)
                ->with(['product.primaryImage', 'product.images', 'product.seller.profile', 'product.seller.sellerProfile']);

            if (! empty($payload['cart_item_ids']) && is_array($payload['cart_item_ids'])) {
                $positiveIds = array_values(array_filter(array_map('intval', $payload['cart_item_ids']), static fn (int $id): bool => $id > 0));
                if (! empty($positiveIds)) {
                    $cartQuery->whereIn('id', $positiveIds);
                }
            } else {
                $cartQuery->where('is_selected', true);
            }

            if (! empty($payload['seller_id'])) {
                $cartQuery->where('seller_id', $payload['seller_id']);
            }

            $cartItems = $cartQuery->get();
            if ($cartItems->isEmpty()) {
                throw ValidationException::withMessages([
                    'items' => ['Giỏ hàng không có sản phẩm nào được chọn để thanh toán.'],
                ]);
            }

            foreach ($cartItems as $ci) {
                $p = $ci->product;
                if (! $p) {
                    throw new ProductOutOfStockException('Một sản phẩm trong giỏ hàng không còn tồn tại.');
                }
                if ($p->seller_id === $buyer->id) {
                    throw new SelfTransactionForbiddenException('Bạn không thể mua sản phẩm do chính mình đăng bán');
                }
                $pStatus = $p->status instanceof ProductStatus ? $p->status->value : (string) $p->status;
                if ($p->listing_type !== 'FIXED_PRICE') {
                    throw new InvalidStateTransitionException("Sản phẩm '{$p->title}' là sản phẩm đấu giá, không khả dụng để mua ngay.");
                }
                if ($p->is_sold_out) {
                    throw new ProductOutOfStockException('Sản phẩm đã bán hết');
                }
                if ($pStatus !== 'APPROVED') {
                    throw new InvalidStateTransitionException("Sản phẩm '{$p->title}' không còn khả dụng để thanh toán.");
                }
                if (! $p->hasSufficientStock((int) $ci->quantity)) {
                    throw new ProductOutOfStockException("Sản phẩm '{$p->title}' không đủ tồn kho (Còn lại: {$p->available_quantity}).");
                }
                $itemsToCheckout[] = [
                    'product' => $p,
                    'quantity' => $ci->quantity,
                    'unit_price' => (float) $p->price,
                    'seller_id' => $p->seller_id,
                ];
            }
        }

        // 3. Group by Seller (BR-OR-01) & Calculate Shipping + DEC-04 Fees + Voucher Discounts
        $sellerGroups = [];
        $grandSubtotal = 0.0;
        $grandShippingFee = 0.0;
        $grandProtectionFee = 0.0;
        $grandDiscountAmount = 0.0;
        $grandTotal = 0.0;
        $totalItemsCount = 0;
        $remainingVoucherBudget = $voucherCode === self::VOUCHER_IZI30K ? self::VOUCHER_IZI30K_AMOUNT : 0.0;

        $bySeller = [];
        foreach ($itemsToCheckout as $item) {
            $bySeller[$item['seller_id']][] = $item;
        }

        foreach ($bySeller as $sellerId => $sellerItems) {
            $seller = $sellerItems[0]['product']->seller;
            $itemSubtotal = 0.0;
            $formattedItems = [];

            foreach ($sellerItems as $si) {
                $p = $si['product'];
                $qty = $si['quantity'];
                $unitPrice = (float) ($si['unit_price'] ?? $p->price);
                $lineTotal = round($unitPrice * $qty, 2);
                $itemSubtotal = round($itemSubtotal + $lineTotal, 2);
                $totalItemsCount += $qty;

                $resolvedImageUrl = $p->primaryImage?->image_url
                    ?? $p->images?->sortBy('sort_order')->first()?->image_url;

                $formattedItems[] = [
                    'product_id' => $p->id,
                    'product_code' => $p->product_code,
                    'title' => $p->title,
                    'condition' => $p->condition?->value ?? (string) $p->condition,
                    'unit_price' => $unitPrice,
                    'quantity' => $qty,
                    'line_total' => $lineTotal,
                    'primary_image_url' => $resolvedImageUrl,
                    'product_image' => $resolvedImageUrl,
                    'thumbnail' => $resolvedImageUrl,
                ];
            }

            $financials = $this->calculateOrderFinancials(
                $itemSubtotal,
                $shippingFeePerOrder,
                $voucherCode,
                $remainingVoucherBudget
            );

            $sellerGroups[] = [
                'seller' => [
                    'id' => $seller->id,
                    'display_name' => $seller->display_name,
                    'shop_slug' => $seller->sellerProfile?->shop_slug,
                    'avatar_url' => $seller->profile?->avatar_url,
                    'trust_score' => (float) ($seller->sellerProfile?->trust_score ?? 100.0),
                ],
                'items' => $formattedItems,
                'subtotal' => $financials['item_subtotal'],
                'item_subtotal' => $financials['item_subtotal'],
                'shipping_method' => $shippingMethod,
                'shipping_fee' => $financials['shipping_fee'],
                'voucher_code' => $voucherCode,
                'discount_amount' => $financials['discount_amount'],
                'protection_fee_rate' => $financials['protection_fee_rate'],
                'protection_fixed_fee' => $financials['protection_fixed_fee'],
                'buyer_protection_fee' => $financials['buyer_protection_fee'],
                'total_amount' => $financials['total_amount'],
                'seller_net_amount' => $financials['seller_net_amount'],
            ];

            $grandSubtotal = round($grandSubtotal + $financials['item_subtotal'], 2);
            $grandShippingFee = round($grandShippingFee + $financials['shipping_fee'], 2);
            $grandProtectionFee = round($grandProtectionFee + $financials['buyer_protection_fee'], 2);
            $grandDiscountAmount = round($grandDiscountAmount + $financials['discount_amount'], 2);
            $grandTotal = round($grandTotal + $financials['total_amount'], 2);
        }

        return [
            'source' => $source,
            'shipping_method' => $shippingMethod,
            'payment_method' => $paymentMethod,
            'voucher_code' => $voucherCode,
            'note' => $note,
            'shipping_address' => $address ? [
                'id' => $address->id,
                'recipient_name' => $address->recipient_name,
                'recipient_phone' => $address->recipient_phone,
                'province_city' => $address->province_city,
                'district_ward' => $address->district_ward,
                'street_address' => $address->street_address,
                'full_address' => $address->full_address,
            ] : null,
            'shipping_options' => [
                [
                    'code' => self::SHIPPING_METHOD_FAST,
                    'label' => 'Nhanh',
                    'fee' => self::SHIPPING_FEE_FAST,
                ],
                [
                    'code' => self::SHIPPING_METHOD_EXPRESS,
                    'label' => 'Hỏa tốc',
                    'fee' => self::SHIPPING_FEE_EXPRESS,
                ],
            ],
            'available_vouchers' => [
                [
                    'code' => self::VOUCHER_IZI30K,
                    'title' => 'Giảm 30.000đ trực tiếp vào đơn hàng',
                    'discount_amount' => self::VOUCHER_IZI30K_AMOUNT,
                ],
                [
                    'code' => self::VOUCHER_FREESHIP,
                    'title' => 'Miễn phí vận chuyển (giảm 100% phí ship)',
                    'discount_amount' => $shippingFeePerOrder,
                ],
            ],
            'seller_groups' => $sellerGroups,
            'subtotal' => $grandSubtotal,
            'shipping_fee' => $grandShippingFee,
            'discount_amount' => $grandDiscountAmount,
            'total_amount' => $grandTotal,
            'summary' => [
                'sellers_count' => count($sellerGroups),
                'items_count' => $totalItemsCount,
                'subtotal' => $grandSubtotal,
                'item_subtotal' => $grandSubtotal,
                'shipping_fee' => $grandShippingFee,
                'buyer_protection_fee' => $grandProtectionFee,
                'discount_amount' => $grandDiscountAmount,
                'total_amount' => $grandTotal,
                'grand_total' => $grandTotal,
            ],
        ];
    }

    /**
     * Short-term idempotency cache retention window (in minutes).
     */
    protected const IDEMPOTENCY_TTL_MINUTES = 15;

    /**
     * Place order with pessimistic row-locking on products and Idempotency-Key deduplication (OF-02 / BR-OR-01 / BR-OR-02).
     *
     * @throws ValidationException
     * @throws RolePermissionDeniedException
     * @throws SelfTransactionForbiddenException
     * @throws InvalidStateTransitionException
     * @throws CheckoutOutOfStockException
     * @throws IdempotencyConflictException
     */
    public function placeOrder(User $buyer, array $payload, ?string $idempotencyKey = null): array
    {
        $cleanKey = $this->normalizeIdempotencyKey($idempotencyKey);
        if ($cleanKey === null) {
            $result = $this->executePlaceOrderTransaction($buyer, $payload);
            $result['idempotent_replay'] = false;

            return $result;
        }

        $keyHash = hash('sha256', $cleanKey);
        $resultCacheKey = "checkout:idempotency:result:{$buyer->id}:{$keyHash}";
        $lockCacheKey = "checkout:idempotency:lock:{$buyer->id}:{$keyHash}";

        // Fast-path: return already created order if this user recently succeeded with the same key
        $cachedResult = $this->resolveCachedIdempotentResult($buyer, $resultCacheKey);
        if ($cachedResult !== null) {
            return $cachedResult;
        }

        $cacheStore = Cache::getStore();
        if ($cacheStore instanceof LockProvider) {
            $lock = Cache::lock($lockCacheKey, 15);
            try {
                $lock->block(10);
            } catch (LockTimeoutException $e) {
                $afterWaitResult = $this->resolveCachedIdempotentResult($buyer, $resultCacheKey);
                if ($afterWaitResult !== null) {
                    return $afterWaitResult;
                }

                throw new IdempotencyConflictException(
                    'Yêu cầu đặt hàng với mã định danh này đang được xử lý. Vui lòng đợi trong giây lát.'
                );
            }

            try {
                // Double-check after acquiring lock in case an in-flight duplicate just committed
                $recheckedResult = $this->resolveCachedIdempotentResult($buyer, $resultCacheKey);
                if ($recheckedResult !== null) {
                    return $recheckedResult;
                }

                $result = $this->executePlaceOrderTransaction($buyer, $payload);
                $this->storeIdempotentResult($buyer, $resultCacheKey, $result);
                $result['idempotent_replay'] = false;

                return $result;
            } finally {
                $lock->release();
            }
        }

        // Fallback if cache driver does not support atomic locks
        $result = $this->executePlaceOrderTransaction($buyer, $payload);
        $this->storeIdempotentResult($buyer, $resultCacheKey, $result);
        $result['idempotent_replay'] = false;

        return $result;
    }

    /**
     * Execute the full stock verification, stock deduction, and order creation atomically inside DB::transaction.
     *
     * @throws ValidationException
     * @throws RolePermissionDeniedException
     * @throws SelfTransactionForbiddenException
     * @throws InvalidStateTransitionException
     * @throws CheckoutOutOfStockException
     */
    protected function executePlaceOrderTransaction(User $buyer, array $payload): array
    {
        return DB::transaction(function () use ($buyer, $payload) {
            $now = now(AuctionLifecycleService::AUCTION_TIMEZONE);
            $source = strtoupper((string) ($payload['source'] ?? 'CART'));
            $shippingMethod = $this->resolveShippingMethod($payload['shipping_method'] ?? null);
            $shippingFeePerOrder = $this->resolveShippingFee($shippingMethod);
            $paymentMethod = $this->resolvePaymentMethod($payload['payment_method'] ?? null);
            $voucherCode = $this->resolveVoucherCode($payload['voucher_code'] ?? null);
            $note = isset($payload['note']) && trim((string) $payload['note']) !== ''
                ? trim((string) $payload['note'])
                : null;
            $isCod = ($paymentMethod === 'COD');
            $remainingVoucherBudget = $voucherCode === self::VOUCHER_IZI30K ? self::VOUCHER_IZI30K_AMOUNT : 0.0;

            // 1. Validate & Snapshot Shipping Address (BR-OR-02, supports both address_id and shipping_address_id)
            $addressId = $payload['address_id'] ?? $payload['shipping_address_id'] ?? null;
            $address = null;
            if (! empty($addressId)) {
                $address = UserAddress::find($addressId);
                if (! $address) {
                    throw ValidationException::withMessages([
                        'address_id' => ['Địa chỉ nhận hàng đã chọn không tồn tại.'],
                    ]);
                }
                if ((int) $address->user_id !== (int) $buyer->id) {
                    throw new RolePermissionDeniedException('Bạn không có quyền sử dụng địa chỉ nhận hàng của tài khoản khác.');
                }
            } else {
                $address = $buyer->addresses()->where('is_default', true)->first()
                    ?? $buyer->addresses()->first();
                if (! $address) {
                    throw ValidationException::withMessages([
                        'address_id' => ['Vui lòng thêm ít nhất một địa chỉ nhận hàng trước khi tiến hành đặt đơn.'],
                    ]);
                }
            }

            $shippingSnapshot = [
                'recipient_name' => $address->recipient_name,
                'recipient_phone' => $address->recipient_phone,
                'province_city' => $address->province_city,
                'district_ward' => $address->district_ward,
                'street_address' => $address->street_address,
                'full_address' => $address->full_address,
            ];

            // 2. Gather Requested Items (Fixed-Price products and/or won Auctions)
            $requestedQuantities = [];
            $requestedAuctionIds = [];
            $cart = null;

            if (! empty($payload['auction_id'])) {
                $requestedAuctionIds[] = (int) $payload['auction_id'];
            }

            if ($source === 'AUCTION') {
                if (empty($requestedAuctionIds)) {
                    throw ValidationException::withMessages([
                        'auction_id' => ['Vui lòng chọn phiên đấu giá để tạo đơn hàng.'],
                    ]);
                }
            } elseif ($source === 'BUY_NOW') {
                $pid = (int) ($payload['product_id'] ?? 0);
                $qty = max(1, (int) ($payload['quantity'] ?? 1));
                $requestedQuantities[$pid] = $qty;
            } else {
                $cart = Cart::firstOrCreate(['user_id' => $buyer->id]);
                $hasExplicitIds = ! empty($payload['cart_item_ids']) && is_array($payload['cart_item_ids']);

                // Resolve active unexpired won auctions for this buyer to match virtual negative IDs or auto-selected cart items
                $activeWonAuctionsQuery = Auction::query()
                    ->where('winner_id', $buyer->id)
                    ->whereIn('status', [AuctionStatus::ENDED->value, AuctionStatus::COMPLETED->value]);
                if (! empty($payload['seller_id'])) {
                    $activeWonAuctionsQuery->where('seller_id', (int) $payload['seller_id']);
                }
                $activeWonAuctions = $activeWonAuctionsQuery->get()->filter(function (Auction $auction) use ($now): bool {
                    $deadline = $this->resolveAuctionPaymentDeadline($auction);
                    if ($deadline === null || $deadline->lte($now)) {
                        return false;
                    }

                    return ! Order::where('auction_id', $auction->id)
                        ->whereNotIn('order_status', ['CANCELLED', 'REFUNDED', 'REFUND_PENDING'])
                        ->exists();
                })->values();
                $activeWonByProductId = $activeWonAuctions->keyBy('product_id');

                if ($hasExplicitIds) {
                    $positiveCartItemIds = [];
                    foreach ($payload['cart_item_ids'] as $rawId) {
                        $intId = (int) $rawId;
                        if ($intId < 0) {
                            $requestedAuctionIds[] = abs($intId);
                        } elseif ($intId > 0) {
                            $positiveCartItemIds[] = $intId;
                        }
                    }

                    if (! empty($positiveCartItemIds)) {
                        $cartQuery = CartItem::where('cart_id', $cart->id)
                            ->whereIn('id', $positiveCartItemIds);
                        if (! empty($payload['seller_id'])) {
                            $cartQuery->where('seller_id', $payload['seller_id']);
                        }
                        foreach ($cartQuery->get() as $ci) {
                            $pid = (int) $ci->product_id;
                            if ($activeWonByProductId->has($pid)) {
                                $requestedAuctionIds[] = (int) $activeWonByProductId->get($pid)->id;
                            } else {
                                $requestedQuantities[$pid] = ($requestedQuantities[$pid] ?? 0) + max(1, (int) $ci->quantity);
                            }
                        }
                    }
                } else {
                    if (empty($requestedAuctionIds)) {
                        $cartQuery = CartItem::where('cart_id', $cart->id)
                            ->where('is_selected', true);
                        if (! empty($payload['seller_id'])) {
                            $cartQuery->where('seller_id', $payload['seller_id']);
                        }
                        foreach ($cartQuery->get() as $ci) {
                            $pid = (int) $ci->product_id;
                            if ($activeWonByProductId->has($pid)) {
                                $requestedAuctionIds[] = (int) $activeWonByProductId->get($pid)->id;
                            } else {
                                $requestedQuantities[$pid] = ($requestedQuantities[$pid] ?? 0) + max(1, (int) $ci->quantity);
                            }
                        }

                        foreach ($activeWonAuctions as $wonAuction) {
                            $requestedAuctionIds[] = (int) $wonAuction->id;
                        }
                    }
                }

                if (empty($requestedQuantities) && empty($requestedAuctionIds)) {
                    throw ValidationException::withMessages([
                        'items' => ['Giỏ hàng không có sản phẩm nào được chọn để thanh toán.'],
                    ]);
                }
            }

            $requestedAuctionIds = array_values(array_unique(array_filter(array_map('intval', $requestedAuctionIds))));
            sort($requestedAuctionIds, SORT_NUMERIC);

            $productIds = array_map('intval', array_keys($requestedQuantities));
            sort($productIds, SORT_NUMERIC);

            $createdOrders = [];
            $createdPayments = [];
            $allCheckedOutProductIds = $productIds;
            $sharedTxnRef = ! $isCod ? ('PAY-2026-' . strtoupper(Str::random(8))) : null;

            // 3. Process Regular Fixed-Price Products with Pessimistic Row Lock Ordered by Product ID ASC
            if (! empty($productIds)) {
                /** @var \Illuminate\Database\Eloquent\Collection<int, Product> $products */
                $products = Product::whereIn('id', $productIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                $products->load(['primaryImage', 'images']);

                $auctionLockedProductIds = Auction::whereIn('product_id', $productIds)
                    ->whereIn('status', [AuctionStatus::SCHEDULED, AuctionStatus::LIVE, AuctionStatus::ACTIVE])
                    ->pluck('product_id')
                    ->map(static fn ($id): int => (int) $id)
                    ->all();

                $outOfStockProductIds = [];
                $firstOutOfStockTitle = null;
                $firstOutOfStockIsAuctionLocked = false;

                foreach ($productIds as $pid) {
                    $qty = $requestedQuantities[$pid];
                    /** @var Product|null $product */
                    $product = $products->get($pid);

                    if (! $product) {
                        $outOfStockProductIds[] = $pid;
                        if ($firstOutOfStockTitle === null) {
                            $firstOutOfStockTitle = "ID #{$pid}";
                        }
                        continue;
                    }

                    if ((int) $product->seller_id === (int) $buyer->id) {
                        throw new SelfTransactionForbiddenException('Bạn không thể mua sản phẩm do chính mình đăng bán');
                    }

                    $status = $product->status instanceof ProductStatus ? $product->status->value : (string) $product->status;
                    $isLockedByAuction = ($product->listing_type !== 'FIXED_PRICE')
                        || in_array($pid, $auctionLockedProductIds, true);

                    if ($isLockedByAuction) {
                        $outOfStockProductIds[] = $pid;
                        if ($firstOutOfStockTitle === null) {
                            $firstOutOfStockTitle = $product->title;
                            $firstOutOfStockIsAuctionLocked = true;
                        }
                        continue;
                    }

                    $isSoldOut = $product->is_sold_out
                        || ! $product->hasSufficientStock($qty);

                    if ($isSoldOut) {
                        $outOfStockProductIds[] = $pid;
                        if ($firstOutOfStockTitle === null || $firstOutOfStockIsAuctionLocked) {
                            $firstOutOfStockTitle = $product->title;
                            $firstOutOfStockIsAuctionLocked = false;
                        }
                        continue;
                    }

                    if ($status !== 'APPROVED') {
                        throw new InvalidStateTransitionException("Sản phẩm '{$product->title}' không còn khả dụng để đặt mua.");
                    }
                }

                if (! empty($outOfStockProductIds)) {
                    $conflictMessage = $firstOutOfStockIsAuctionLocked
                        ? "Rất tiếc, sản phẩm {$firstOutOfStockTitle} hiện đang được khóa trong phiên đấu giá!"
                        : "Rất tiếc, sản phẩm {$firstOutOfStockTitle} không đủ tồn kho hoặc vừa có người khác mua mất!";

                    throw new CheckoutOutOfStockException($conflictMessage, $outOfStockProductIds);
                }

                foreach ($productIds as $pid) {
                    $qty = $requestedQuantities[$pid];
                    /** @var Product $product */
                    $product = $products->get($pid);

                    if (! $product->hasSufficientStock($qty)) {
                        throw new CheckoutOutOfStockException(
                            "Rất tiếc, sản phẩm {$product->title} không đủ tồn kho!",
                            [$pid]
                        );
                    }

                    $product->decrementStock($qty);
                }

                $paymentExpiresAt = $now->copy()->addMinutes($this->platformConfig->auctionWinnerPaymentDeadlineMinutes());

                $bySeller = [];
                foreach ($productIds as $pid) {
                    $qty = $requestedQuantities[$pid];
                    $p = $products->get($pid);
                    $bySeller[$p->seller_id][] = ['product' => $p, 'quantity' => $qty];
                }

                foreach ($bySeller as $sellerId => $sellerItems) {
                    $itemSubtotal = 0.0;
                    foreach ($sellerItems as $si) {
                        $itemSubtotal = round($itemSubtotal + ((float) $si['product']->price * $si['quantity']), 2);
                    }

                    $financials = $this->calculateOrderFinancials(
                        $itemSubtotal,
                        $shippingFeePerOrder,
                        $voucherCode,
                        $remainingVoucherBudget
                    );
                    $orderCode = 'ORD-2026-' . strtoupper(Str::random(8));

                    $order = Order::create([
                        'order_code' => $orderCode,
                        'buyer_id' => $buyer->id,
                        'seller_id' => $sellerId,
                        'order_source' => 'FIXED_PRICE',
                        'payment_method' => $paymentMethod,
                        'shipping_method' => $shippingMethod,
                        'item_subtotal' => $financials['item_subtotal'],
                        'shipping_fee' => $financials['shipping_fee'],
                        'voucher_code' => $financials['discount_amount'] > 0 ? $voucherCode : null,
                        'discount_amount' => $financials['discount_amount'],
                        'protection_fee_rate_applied' => $financials['protection_fee_rate'],
                        'protection_fixed_fee_applied' => $financials['protection_fixed_fee'],
                        'buyer_protection_fee' => $financials['buyer_protection_fee'],
                        'total_amount' => $financials['total_amount'],
                        'seller_net_amount' => $financials['seller_net_amount'],
                        'shipping_address_snapshot' => $shippingSnapshot,
                        'note' => $note,
                        'order_status' => $isCod ? OrderStatus::PREPARING : OrderStatus::PENDING_PAYMENT,
                        'payment_status' => PaymentStatus::UNPAID,
                        'escrow_status' => EscrowStatus::NONE,
                        'dispute_status' => DisputeStatus::NONE,
                        'payment_expires_at' => $paymentExpiresAt,
                        'preparing_at' => $isCod ? $now : null,
                    ]);

                    foreach ($sellerItems as $si) {
                        $p = $si['product'];
                        $qty = $si['quantity'];
                        $lineTotal = round((float) $p->price * $qty, 2);

                        $snapshotImageUrl = $p->primaryImage?->image_url
                            ?? $p->images->sortBy('sort_order')->first()?->image_url
                            ?? '';

                        OrderItem::create([
                            'order_id' => $order->id,
                            'product_id' => $p->id,
                            'product_code_snapshot' => $p->product_code,
                            'product_title_snapshot' => $p->title,
                            'condition_snapshot' => $p->condition?->value ?? (string) $p->condition,
                            'defect_info_snapshot' => $p->defect_info,
                            'primary_image_snapshot' => $snapshotImageUrl,
                            'unit_price_snapshot' => (float) $p->price,
                            'quantity' => $qty,
                            'line_total' => $lineTotal,
                        ]);
                    }

                    if (! $isCod && $sharedTxnRef !== null) {
                        $paymentIndex = count($createdPayments) + 1;
                        $paymentRef = $paymentIndex === 1
                            ? $sharedTxnRef
                            : "{$sharedTxnRef}-{$paymentIndex}";
                        $qrPayload = "IZITHRIFT_QR|{$order->order_code}|{$order->total_amount}|TXN:{$sharedTxnRef}";

                        $payment = Payment::create([
                            'payment_reference' => $paymentRef,
                            'order_id' => $order->id,
                            'payer_id' => $buyer->id,
                            'amount' => (float) $order->total_amount,
                            'qr_payload' => $qrPayload,
                            'status' => PaymentStatus::PENDING,
                            'expires_at' => $paymentExpiresAt,
                        ]);
                        $createdPayments[] = $payment;
                    }

                    Notification::create([
                        'user_id' => $buyer->id,
                        'type' => 'ORDER_CREATED',
                        'title' => $isCod ? 'Đặt hàng COD thành công' : 'Đặt hàng thành công',
                        'body' => $isCod
                            ? "Đơn hàng COD {$order->order_code} đã được xác nhận và chuyển sang trạng thái chuẩn bị hàng."
                            : "Đặt hàng thành công đơn {$order->order_code}.",
                        'target_type' => 'order',
                        'target_id' => $order->id,
                        'deep_link_route' => "/buyer/orders/{$order->id}",
                        'is_read' => false,
                    ]);

                    if ($isCod) {
                        Notification::create([
                            'user_id' => $sellerId,
                            'type' => 'SELLER_NEW_ORDER',
                            'title' => 'Đơn hàng COD mới cần chuẩn bị',
                            'body' => "Đơn hàng COD #{$order->order_code} đã được người mua xác nhận. Vui lòng chuẩn bị hàng để bàn giao vận chuyển.",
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

                    $createdOrders[] = $order->load([
                        'items.product.primaryImage',
                        'items.product.images',
                        'seller.profile',
                        'seller.sellerProfile',
                        'buyer.profile',
                        'payments',
                        'shipment',
                    ]);
                }
            }

            // 4. Process Won Auction Items (preserving original 12-hour payment_deadline and supporting re-checkout)
            if (! empty($requestedAuctionIds)) {
                $auctions = Auction::whereIn('id', $requestedAuctionIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                if ($auctions->count() !== count($requestedAuctionIds)) {
                    throw ValidationException::withMessages([
                        'auction_id' => ['Một hoặc nhiều phiên đấu giá không tồn tại.'],
                    ]);
                }

                foreach ($auctions as $auction) {
                    if ((int) $auction->seller_id === (int) $buyer->id) {
                        throw new SelfTransactionForbiddenException('Bạn không thể mua sản phẩm do chính mình đăng bán');
                    }

                    if ((int) $auction->winner_id !== (int) $buyer->id) {
                        throw new RolePermissionDeniedException('Bạn không phải người thắng của phiên đấu giá này.');
                    }

                    $auctionStatus = $auction->status instanceof AuctionStatus
                        ? $auction->status->value
                        : (string) $auction->status;

                    if (! in_array($auctionStatus, [AuctionStatus::ENDED->value, AuctionStatus::COMPLETED->value], true)) {
                        throw new InvalidStateTransitionException('Phiên đấu giá này không ở trạng thái chờ thanh toán.');
                    }

                    $originalDeadline = $this->resolveAuctionPaymentDeadline($auction);
                    if ($originalDeadline === null || $originalDeadline->lte($now)) {
                        throw new InvalidStateTransitionException('Phiên đấu giá đã quá hạn thanh toán 12 giờ.');
                    }

                    $activeOrderExists = Order::where('auction_id', $auction->id)
                        ->whereNotIn('order_status', ['CANCELLED', 'REFUNDED', 'REFUND_PENDING'])
                        ->exists();

                    if ($activeOrderExists) {
                        throw new InvalidStateTransitionException('Phiên đấu giá này đã có đơn hàng đang hoạt động.');
                    }

                    /** @var Product $product */
                    $product = Product::with(['primaryImage', 'images'])
                        ->where('id', $auction->product_id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    if ($product->status !== ProductStatus::SOLD || (int) $product->available_quantity !== 0) {
                        $product->update([
                            'status' => ProductStatus::SOLD,
                            'available_quantity' => 0,
                        ]);
                    }

                    $allCheckedOutProductIds[] = (int) $product->id;

                    $winningPrice = round(
                        (float) ((float) $auction->current_highest_bid > 0 ? $auction->current_highest_bid : $auction->starting_price),
                        2
                    );
                    $financials = $this->calculateOrderFinancials(
                        $winningPrice,
                        $shippingFeePerOrder,
                        $voucherCode,
                        $remainingVoucherBudget
                    );
                    $orderCode = 'ORD-AUC-' . strtoupper(Str::random(10));

                    $order = Order::create([
                        'order_code' => $orderCode,
                        'buyer_id' => $buyer->id,
                        'seller_id' => $auction->seller_id,
                        'order_source' => 'AUCTION',
                        'payment_method' => $paymentMethod,
                        'shipping_method' => $shippingMethod,
                        'auction_id' => $auction->id,
                        'item_subtotal' => $financials['item_subtotal'],
                        'shipping_fee' => $financials['shipping_fee'],
                        'voucher_code' => $financials['discount_amount'] > 0 ? $voucherCode : null,
                        'discount_amount' => $financials['discount_amount'],
                        'protection_fee_rate_applied' => $financials['protection_fee_rate'],
                        'protection_fixed_fee_applied' => $financials['protection_fixed_fee'],
                        'buyer_protection_fee' => $financials['buyer_protection_fee'],
                        'total_amount' => $financials['total_amount'],
                        'seller_net_amount' => $financials['seller_net_amount'],
                        'shipping_address_snapshot' => $shippingSnapshot,
                        'note' => $note,
                        'order_status' => $isCod ? OrderStatus::PREPARING : OrderStatus::PENDING_PAYMENT,
                        'payment_status' => PaymentStatus::UNPAID,
                        'escrow_status' => EscrowStatus::NONE,
                        'dispute_status' => DisputeStatus::NONE,
                        'payment_expires_at' => $originalDeadline,
                        'preparing_at' => $isCod ? $now : null,
                    ]);

                    $primaryImageUrl = $product->primaryImage?->image_url
                        ?? $product->images?->sortBy('sort_order')->first()?->image_url
                        ?? '';

                    OrderItem::create([
                        'order_id' => $order->id,
                        'product_id' => $product->id,
                        'product_code_snapshot' => $product->product_code,
                        'product_title_snapshot' => $product->title,
                        'condition_snapshot' => $product->condition?->value ?? (string) $product->condition,
                        'defect_info_snapshot' => $product->defect_info ?: 'Không có lỗi',
                        'primary_image_snapshot' => $primaryImageUrl,
                        'unit_price_snapshot' => $financials['item_subtotal'],
                        'quantity' => 1,
                        'line_total' => $financials['item_subtotal'],
                    ]);

                    if (! $isCod && $sharedTxnRef !== null) {
                        $paymentIndex = count($createdPayments) + 1;
                        $paymentRef = $paymentIndex === 1
                            ? $sharedTxnRef
                            : "{$sharedTxnRef}-{$paymentIndex}";
                        $qrPayload = "IZITHRIFT_QR|{$order->order_code}|{$order->total_amount}|TXN:{$sharedTxnRef}";

                        $payment = Payment::create([
                            'payment_reference' => $paymentRef,
                            'order_id' => $order->id,
                            'payer_id' => $buyer->id,
                            'amount' => (float) $order->total_amount,
                            'qr_payload' => $qrPayload,
                            'status' => PaymentStatus::PENDING,
                            'expires_at' => $originalDeadline,
                        ]);
                        $createdPayments[] = $payment;
                    }

                    Notification::create([
                        'user_id' => $buyer->id,
                        'type' => 'ORDER_CREATED',
                        'title' => $isCod ? 'Đặt hàng đấu giá COD thành công' : 'Tạo đơn hàng đấu giá thành công',
                        'body' => $isCod
                            ? "Đơn hàng đấu giá COD {$order->order_code} đã được xác nhận và chuyển sang trạng thái chuẩn bị hàng."
                            : "Đơn hàng đấu giá {$order->order_code} đã được tạo. Vui lòng hoàn tất thanh toán trước hạn.",
                        'target_type' => 'order',
                        'target_id' => $order->id,
                        'deep_link_route' => "/buyer/orders/{$order->id}",
                        'is_read' => false,
                    ]);

                    if ($isCod) {
                        Notification::create([
                            'user_id' => $auction->seller_id,
                            'type' => 'SELLER_NEW_ORDER',
                            'title' => 'Đơn hàng đấu giá COD mới cần chuẩn bị',
                            'body' => "Đơn hàng đấu giá COD #{$order->order_code} đã được người thắng xác nhận. Vui lòng chuẩn bị hàng để bàn giao vận chuyển.",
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

                    $createdOrders[] = $order->load([
                        'items.product.primaryImage',
                        'items.product.images',
                        'seller.profile',
                        'seller.sellerProfile',
                        'buyer.profile',
                        'payments',
                        'shipment',
                    ]);
                }
            }

            // 5. Remove purchased/checked-out items from cart.
            // For VNPAY, defer cart deletion until GET /api/v1/payments/vnpay/return confirms vnp_ResponseCode === '00'.
            if ($paymentMethod !== 'VNPAY') {
                $cart = $cart ?? Cart::where('user_id', $buyer->id)->first();
                $uniqueCheckedOutProductIds = array_values(array_unique($allCheckedOutProductIds));
                if ($cart && ! empty($uniqueCheckedOutProductIds)) {
                    CartItem::where('cart_id', $cart->id)
                        ->whereIn('product_id', $uniqueCheckedOutProductIds)
                        ->delete();
                }
            }

            if (! $isCod && $sharedTxnRef !== null && ! empty($createdOrders)) {
                $batchOrderIds = array_values(array_map(static fn (Order $o): int => (int) $o->id, $createdOrders));
                $batchPaymentIds = array_values(array_map(static fn (Payment $p): int => (int) $p->id, $createdPayments));
                $cacheExpiry = now(AuctionLifecycleService::AUCTION_TIMEZONE)->addHours(24);
                Cache::put("vnpay_orders:{$sharedTxnRef}", $batchOrderIds, $cacheExpiry);
                Cache::put("vnpay_payments:{$sharedTxnRef}", $batchPaymentIds, $cacheExpiry);
            }

            return [
                'order' => $createdOrders[0],
                'payment' => $createdPayments[0] ?? null,
                'payments' => $createdPayments,
                'vnp_txn_ref' => $sharedTxnRef,
                'payment_method' => $paymentMethod,
                'orders' => $createdOrders,
            ];
        });
    }

    /**
     * Resolve original payment_deadline = auction_ends_at + 12 hours in Asia/Ho_Chi_Minh timezone.
     */
    protected function resolveAuctionPaymentDeadline(Auction $auction): ?Carbon
    {
        $baseTime = $auction->auction_ends_at ?? $auction->closed_at;
        if (! $baseTime) {
            return null;
        }

        return Carbon::instance($baseTime)
            ->copy()
            ->setTimezone(AuctionLifecycleService::AUCTION_TIMEZONE)
            ->addHours(AuctionLifecycleService::PAYMENT_DEADLINE_HOURS);
    }

    /**
     * Normalize and validate the optional Idempotency-Key header value.
     */
    protected function normalizeIdempotencyKey(?string $rawKey): ?string
    {
        if ($rawKey === null) {
            return null;
        }

        $trimmed = trim($rawKey);
        if ($trimmed === '') {
            return null;
        }

        return mb_substr($trimmed, 0, 128);
    }

    /**
     * Persist compact order/payment references in short-term cache scoped to buyer_id.
     */
    protected function storeIdempotentResult(User $buyer, string $cacheKey, array $result): void
    {
        $payments = $result['payments'] ?? (! empty($result['payment']) ? [$result['payment']] : []);

        Cache::put($cacheKey, [
            'buyer_id' => (int) $buyer->id,
            'primary_order_id' => (int) $result['order']->id,
            'primary_payment_id' => ! empty($result['payment']) ? (int) $result['payment']->id : null,
            'payment_ids' => array_values(array_map(static fn (Payment $p): int => (int) $p->id, $payments)),
            'vnp_txn_ref' => $result['vnp_txn_ref'] ?? ($result['payment']?->payment_reference),
            'payment_method' => (string) ($result['payment_method'] ?? ($result['order']->payment_method ?? 'VIETQR')),
            'order_ids' => array_values(array_map(static fn (Order $order): int => (int) $order->id, $result['orders'])),
        ], now(AuctionLifecycleService::AUCTION_TIMEZONE)->addMinutes(self::IDEMPOTENCY_TTL_MINUTES));
    }

    /**
     * Reload previously created orders & payment for an idempotent replay, enforcing buyer ownership.
     */
    protected function resolveCachedIdempotentResult(User $buyer, string $cacheKey): ?array
    {
        $cached = Cache::get($cacheKey);
        if (! is_array($cached) || (int) ($cached['buyer_id'] ?? 0) !== (int) $buyer->id) {
            return null;
        }

        $orderIds = array_values(array_filter(array_map('intval', (array) ($cached['order_ids'] ?? []))));
        $primaryOrderId = (int) ($cached['primary_order_id'] ?? 0);
        $primaryPaymentId = isset($cached['primary_payment_id']) ? (int) $cached['primary_payment_id'] : null;
        $paymentIds = array_values(array_filter(array_map('intval', (array) ($cached['payment_ids'] ?? []))));

        if (empty($orderIds) || $primaryOrderId <= 0) {
            return null;
        }

        $orders = Order::whereIn('id', $orderIds)
            ->where('buyer_id', $buyer->id)
            ->with([
                'items.product.primaryImage',
                'items.product.images',
                'seller.profile',
                'seller.sellerProfile',
                'buyer.profile',
                'payments',
                'shipment',
            ])
            ->orderBy('id')
            ->get();

        $primaryOrder = $orders->firstWhere('id', $primaryOrderId);
        if (! $primaryOrder) {
            return null;
        }

        $primaryOrderStatus = $primaryOrder->order_status instanceof OrderStatus
            ? $primaryOrder->order_status->value
            : (string) $primaryOrder->order_status;
        if ($primaryOrderStatus === OrderStatus::CANCELLED->value) {
            return null;
        }

        $primaryPayment = null;
        $payments = [];
        if (! empty($paymentIds)) {
            $loadedPayments = Payment::whereIn('id', $paymentIds)
                ->where('payer_id', $buyer->id)
                ->orderBy('id')
                ->get();
            $payments = $loadedPayments->all();
            $primaryPayment = $loadedPayments->firstWhere('id', $primaryPaymentId) ?? $loadedPayments->first();
        } elseif ($primaryPaymentId !== null && $primaryPaymentId > 0) {
            $primaryPayment = Payment::where('id', $primaryPaymentId)
                ->where('payer_id', $buyer->id)
                ->first();
            if (! $primaryPayment) {
                return null;
            }
            $payments = [$primaryPayment];
        }

        return [
            'order' => $primaryOrder,
            'payment' => $primaryPayment,
            'payments' => $payments,
            'vnp_txn_ref' => isset($cached['vnp_txn_ref']) ? (string) $cached['vnp_txn_ref'] : $primaryPayment?->payment_reference,
            'payment_method' => (string) ($cached['payment_method'] ?? ($primaryOrder->payment_method ?? 'VIETQR')),
            'orders' => $orders->all(),
            'idempotent_replay' => true,
        ];
    }
}
