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
use App\Services\Governance\PlatformConfigService;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CheckoutService
{
    public function __construct(
        protected PlatformConfigService $platformConfig
    ) {}

    /**
     * Preview checkout breakdown enforcing DEC-04 Buyer Protection Fee calculation (M-OR-01).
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
        if ($source === 'BUY_NOW') {
            $productId = (int) ($payload['product_id'] ?? 0);
            $qty = max(1, (int) ($payload['quantity'] ?? 1));

            $product = Product::with(['primaryImage', 'seller.profile', 'seller.sellerProfile'])->findOrFail($productId);

            if ($product->seller_id === $buyer->id) {
                throw new SelfTransactionForbiddenException('Bạn không thể mua sản phẩm do chính mình đăng bán');
            }

            $productStatus = $product->status instanceof ProductStatus ? $product->status->value : (string) $product->status;
            if ($product->listing_type !== 'FIXED_PRICE') {
                throw new InvalidStateTransitionException("Sản phẩm '{$product->title}' là sản phẩm đấu giá, không khả dụng để mua ngay.");
            }
            if ($productStatus === 'SOLD' || (int) $product->available_quantity <= 0) {
                throw new ProductOutOfStockException('Sản phẩm đã bán hết');
            }
            if ($productStatus !== 'APPROVED') {
                throw new InvalidStateTransitionException("Sản phẩm '{$product->title}' hiện chưa được phê duyệt để mua ngay.");
            }

            if ($product->available_quantity < $qty) {
                throw new ProductOutOfStockException("Sản phẩm '{$product->title}' không đủ tồn kho (Còn lại: {$product->available_quantity}).");
            }

            $itemsToCheckout[] = [
                'product' => $product,
                'quantity' => $qty,
                'seller_id' => $product->seller_id,
            ];
        } else {
            // Source is CART
            $cart = Cart::firstOrCreate(['user_id' => $buyer->id]);
            $cartQuery = CartItem::where('cart_id', $cart->id)
                ->with(['product.primaryImage', 'product.seller.profile', 'product.seller.sellerProfile']);

            if (! empty($payload['cart_item_ids']) && is_array($payload['cart_item_ids'])) {
                $cartQuery->whereIn('id', $payload['cart_item_ids']);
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
                if ($pStatus === 'SOLD' || (int) $p->available_quantity <= 0) {
                    throw new ProductOutOfStockException('Sản phẩm đã bán hết');
                }
                if ($pStatus !== 'APPROVED') {
                    throw new InvalidStateTransitionException("Sản phẩm '{$p->title}' không còn khả dụng để thanh toán.");
                }
                if ($p->available_quantity < $ci->quantity) {
                    throw new ProductOutOfStockException("Sản phẩm '{$p->title}' không đủ tồn kho (Còn lại: {$p->available_quantity}).");
                }
                $itemsToCheckout[] = [
                    'product' => $p,
                    'quantity' => $ci->quantity,
                    'seller_id' => $p->seller_id,
                ];
            }
        }

        // 3. Group by Seller (BR-OR-01) & Calculate DEC-04 Fees
        $sellerGroups = [];
        $grandSubtotal = 0.0;
        $grandProtectionFee = 0.0;
        $grandTotal = 0.0;
        $totalItemsCount = 0;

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
                $lineTotal = round((float) $p->price * $qty, 2);
                $itemSubtotal = round($itemSubtotal + $lineTotal, 2);
                $totalItemsCount += $qty;

                $formattedItems[] = [
                    'product_id' => $p->id,
                    'product_code' => $p->product_code,
                    'title' => $p->title,
                    'condition' => $p->condition?->value ?? (string) $p->condition,
                    'unit_price' => (float) $p->price,
                    'quantity' => $qty,
                    'line_total' => $lineTotal,
                    'primary_image_url' => $p->primaryImage?->image_url,
                ];
            }

            $feeBreakdown = $this->platformConfig->calculateBuyerProtectionFee($itemSubtotal);
            $groupTotal = (float) $feeBreakdown['total_amount'];
            $groupFee = (float) $feeBreakdown['buyer_protection_fee'];

            $sellerGroups[] = [
                'seller' => [
                    'id' => $seller->id,
                    'display_name' => $seller->display_name,
                    'shop_slug' => $seller->sellerProfile?->shop_slug,
                    'avatar_url' => $seller->profile?->avatar_url,
                    'trust_score' => (float) ($seller->sellerProfile?->trust_score ?? 100.0),
                ],
                'items' => $formattedItems,
                'item_subtotal' => (float) $feeBreakdown['item_subtotal'],
                'shipping_fee' => (float) $feeBreakdown['shipping_fee'],
                'protection_fee_rate' => (float) $feeBreakdown['protection_fee_rate'],
                'protection_fixed_fee' => (float) $feeBreakdown['protection_fixed_fee'],
                'buyer_protection_fee' => $groupFee,
                'total_amount' => $groupTotal,
                'seller_net_amount' => (float) $feeBreakdown['seller_net_amount'],
            ];

            $grandSubtotal = round($grandSubtotal + $itemSubtotal, 2);
            $grandProtectionFee = round($grandProtectionFee + $groupFee, 2);
            $grandTotal = round($grandTotal + $groupTotal, 2);
        }

        return [
            'source' => $source,
            'shipping_address' => $address ? [
                'id' => $address->id,
                'recipient_name' => $address->recipient_name,
                'recipient_phone' => $address->recipient_phone,
                'province_city' => $address->province_city,
                'district_ward' => $address->district_ward,
                'street_address' => $address->street_address,
                'full_address' => trim("{$address->street_address}, {$address->district_ward}, {$address->province_city}"),
            ] : null,
            'seller_groups' => $sellerGroups,
            'summary' => [
                'sellers_count' => count($sellerGroups),
                'items_count' => $totalItemsCount,
                'item_subtotal' => $grandSubtotal,
                'shipping_fee' => 0.0,
                'buyer_protection_fee' => $grandProtectionFee,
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
            $source = strtoupper($payload['source'] ?? 'CART');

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
                'full_address' => trim("{$address->street_address}, {$address->district_ward}, {$address->province_city}"),
            ];

            // 2. Gather Requested Items
            $requestedQuantities = [];
            $cart = null;

            if ($source === 'BUY_NOW') {
                $pid = (int) ($payload['product_id'] ?? 0);
                $qty = max(1, (int) ($payload['quantity'] ?? 1));
                $requestedQuantities[$pid] = $qty;
            } else {
                $cart = Cart::firstOrCreate(['user_id' => $buyer->id]);
                $cartQuery = CartItem::where('cart_id', $cart->id);
                if (! empty($payload['cart_item_ids']) && is_array($payload['cart_item_ids'])) {
                    $cartQuery->whereIn('id', $payload['cart_item_ids']);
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
                    $pid = (int) $ci->product_id;
                    $requestedQuantities[$pid] = ($requestedQuantities[$pid] ?? 0) + max(1, (int) $ci->quantity);
                }
            }

            // 3. Pessimistic Row Lock Ordered by Product ID ASC to prevent Deadlocks (OF-02)
            $productIds = array_map('intval', array_keys($requestedQuantities));
            sort($productIds, SORT_NUMERIC);

            /** @var \Illuminate\Database\Eloquent\Collection<int, Product> $products */
            $products = Product::whereIn('id', $productIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $products->load('primaryImage');

            // Check if any requested product is currently locked by a SCHEDULED or LIVE auction
            $auctionLockedProductIds = Auction::whereIn('product_id', $productIds)
                ->whereIn('status', [AuctionStatus::SCHEDULED, AuctionStatus::LIVE])
                ->pluck('product_id')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            // 4. Verify Stock, SOLD_OUT Status, Active Auction Lock & Business Invariants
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

                // BR-AC-02: Self transaction forbidden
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

                $isSoldOut = in_array($status, ['SOLD', 'SOLD_OUT'], true)
                    || (int) $product->available_quantity <= 0
                    || (int) $product->available_quantity < $qty;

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
                    : "Rất tiếc, sản phẩm {$firstOutOfStockTitle} vừa có người khác mua mất!";

                throw new CheckoutOutOfStockException($conflictMessage, $outOfStockProductIds);
            }

            // 5. Decrement Stock & Update Status to SOLD if available_quantity reaches 0
            foreach ($productIds as $pid) {
                $qty = $requestedQuantities[$pid];
                /** @var Product $product */
                $product = $products->get($pid);
                $newAvailable = (int) $product->available_quantity - $qty;

                if ($newAvailable < 0) {
                    throw new CheckoutOutOfStockException(
                        "Rất tiếc, sản phẩm {$product->title} vừa có người khác mua mất!",
                        [$pid]
                    );
                }

                $product->available_quantity = $newAvailable;
                if ($newAvailable === 0) {
                    $product->status = ProductStatus::SOLD;
                }
                $product->save();
            }

            // 6. Group by Seller & Create Orders + OrderItems + QR Payments
            $paymentExpiresAt = now()->addMinutes($this->platformConfig->auctionWinnerPaymentDeadlineMinutes());

            $bySeller = [];
            foreach ($productIds as $pid) {
                $qty = $requestedQuantities[$pid];
                $p = $products->get($pid);
                $bySeller[$p->seller_id][] = ['product' => $p, 'quantity' => $qty];
            }

            $createdOrders = [];
            $createdPayments = [];

            foreach ($bySeller as $sellerId => $sellerItems) {
                $itemSubtotal = 0.0;
                foreach ($sellerItems as $si) {
                    $itemSubtotal = round($itemSubtotal + ((float) $si['product']->price * $si['quantity']), 2);
                }

                $fees = $this->platformConfig->calculateBuyerProtectionFee($itemSubtotal);
                $orderCode = 'ORD-2026-' . strtoupper(Str::random(8));

                $order = Order::create([
                    'order_code' => $orderCode,
                    'buyer_id' => $buyer->id,
                    'seller_id' => $sellerId,
                    'order_source' => 'FIXED_PRICE',
                    'item_subtotal' => (float) $fees['item_subtotal'],
                    'shipping_fee' => 0.00,
                    'protection_fee_rate_applied' => (float) $fees['protection_fee_rate'],
                    'protection_fixed_fee_applied' => (float) $fees['protection_fixed_fee'],
                    'buyer_protection_fee' => (float) $fees['buyer_protection_fee'],
                    'total_amount' => (float) $fees['total_amount'],
                    'seller_net_amount' => (float) $fees['seller_net_amount'],
                    'shipping_address_snapshot' => $shippingSnapshot,
                    'order_status' => OrderStatus::PENDING_PAYMENT,
                    'payment_status' => PaymentStatus::UNPAID,
                    'escrow_status' => EscrowStatus::NONE,
                    'dispute_status' => DisputeStatus::NONE,
                    'payment_expires_at' => $paymentExpiresAt,
                ]);

                foreach ($sellerItems as $si) {
                    $p = $si['product'];
                    $qty = $si['quantity'];
                    $lineTotal = round((float) $p->price * $qty, 2);

                    OrderItem::create([
                        'order_id' => $order->id,
                        'product_id' => $p->id,
                        'product_code_snapshot' => $p->product_code,
                        'product_title_snapshot' => $p->title,
                        'condition_snapshot' => $p->condition?->value ?? (string) $p->condition,
                        'defect_info_snapshot' => $p->defect_info,
                        'primary_image_snapshot' => $p->primaryImage?->image_url ?? '',
                        'unit_price_snapshot' => (float) $p->price,
                        'quantity' => $qty,
                        'line_total' => $lineTotal,
                    ]);
                }

                $paymentRef = 'PAY-2026-' . strtoupper(Str::random(8));
                $qrPayload = "IZITHRIFT_QR|{$order->order_code}|{$order->total_amount}";

                $payment = Payment::create([
                    'payment_reference' => $paymentRef,
                    'order_id' => $order->id,
                    'payer_id' => $buyer->id,
                    'amount' => (float) $order->total_amount,
                    'qr_payload' => $qrPayload,
                    'status' => PaymentStatus::PENDING,
                    'expires_at' => $paymentExpiresAt,
                ]);

                Notification::create([
                    'user_id' => $buyer->id,
                    'type' => 'ORDER_CREATED',
                    'title' => 'Đặt hàng thành công',
                    'body' => "Đặt hàng thành công đơn {$order->order_code}.",
                    'target_type' => 'order',
                    'target_id' => $order->id,
                    'deep_link_route' => "/buyer/orders/{$order->id}",
                    'is_read' => false,
                ]);

                $createdOrders[] = $order->load(['items', 'seller.profile', 'seller.sellerProfile', 'buyer.profile', 'payments', 'shipment']);
                $createdPayments[] = $payment;
            }

            // 7. Remove purchased items from cart if source was CART
            if ($source === 'CART' && $cart) {
                CartItem::where('cart_id', $cart->id)
                    ->whereIn('product_id', $productIds)
                    ->delete();
            }

            return [
                'order' => $createdOrders[0],
                'payment' => $createdPayments[0],
                'orders' => $createdOrders,
            ];
        });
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
        Cache::put($cacheKey, [
            'buyer_id' => (int) $buyer->id,
            'primary_order_id' => (int) $result['order']->id,
            'primary_payment_id' => (int) $result['payment']->id,
            'order_ids' => array_values(array_map(static fn (Order $order): int => (int) $order->id, $result['orders'])),
        ], now()->addMinutes(self::IDEMPOTENCY_TTL_MINUTES));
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
        $primaryPaymentId = (int) ($cached['primary_payment_id'] ?? 0);

        if (empty($orderIds) || $primaryOrderId <= 0 || $primaryPaymentId <= 0) {
            return null;
        }

        $orders = Order::whereIn('id', $orderIds)
            ->where('buyer_id', $buyer->id)
            ->with(['items', 'seller.profile', 'seller.sellerProfile', 'buyer.profile', 'payments', 'shipment'])
            ->orderBy('id')
            ->get();

        $primaryOrder = $orders->firstWhere('id', $primaryOrderId);
        $primaryPayment = Payment::where('id', $primaryPaymentId)
            ->where('payer_id', $buyer->id)
            ->first();

        if (! $primaryOrder || ! $primaryPayment) {
            return null;
        }

        return [
            'order' => $primaryOrder,
            'payment' => $primaryPayment,
            'orders' => $orders->all(),
            'idempotent_replay' => true,
        ];
    }
}
